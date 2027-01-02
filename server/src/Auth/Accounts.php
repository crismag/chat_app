<?php

declare(strict_types=1);

namespace Chat\Auth;

use Chat\Database;
use Chat\Ids;
use PDOException;
use RuntimeException;

/** Who somebody is: their account, and the ways they can prove it. */
final class Accounts
{
    private const GUEST_NAME_ATTEMPTS = 5;
    private const RESET_TTL_SECONDS = 3600;
    private const VERIFICATION_TTL_SECONDS = 86_400;

    public function __construct(private readonly Database $db)
    {
    }

    public function byKey(int $key): ?Account
    {
        $row = $this->db->one(
            "SELECT u.id, u.public_uuid, u.account_type, u.guest_name, u.email_verified_at, u.created_at,
                    c.username,
                    (SELECT JSON_UNQUOTE(JSON_EXTRACT(i.provider_data, '$.email'))
                       FROM user_identities i WHERE i.user_id = u.id ORDER BY i.id LIMIT 1) AS provider_email
               FROM users u
               LEFT JOIN local_credentials c ON c.user_id = u.id
              WHERE u.id = ? AND u.deleted_at IS NULL",
            [$key],
        );
        if ($row === null) {
            return null;
        }
        $provider = is_string($row['provider_email']) && str_contains($row['provider_email'], '@')
            ? self::address($row['provider_email'])
            : null;
        return new Account(
            (int) $row['id'],
            (string) $row['public_uuid'],
            $row['account_type'] === Account::GUEST ? Account::GUEST : Account::REGISTERED,
            $row['username'] ?? $provider,
            $row['guest_name'],
            $row['email_verified_at'] !== null,
            (string) $row['created_at'],
        );
    }

    public function byEmail(string $email): ?Account
    {
        $key = $this->keyForPassword($email) ?? $this->keyForProviderEmail($email);
        return $key === null ? null : $this->byKey($key);
    }

    public function byIdentity(string $provider, string $subject): ?Account
    {
        $key = $this->db->value(
            'SELECT user_id FROM user_identities WHERE provider = ? AND provider_user_id = ?',
            [$provider, $subject],
        );
        return $key === null ? null : $this->byKey((int) $key);
    }

    /**
     * A new account, or the guest's own account made permanent: same row, same
     * id, so nothing they wrote has to move. Null when the address is taken.
     */
    public function register(string $email, string $password, ?Account $guest): ?Account
    {
        $email = self::address($email);
        if ($this->byEmail($email) !== null) {
            return null;
        }
        $hash = Passwords::hash($password);
        try {
            $key = $this->db->transaction(function () use ($email, $hash, $guest): int {
                $key = $guest !== null && $guest->isGuest() ? $guest->key : $this->createRow();
                $this->setPassword($key, $email, $hash);
                $this->markRegistered($key);
                return $key;
            });
        } catch (PDOException $error) {
            if (Database::isDuplicate($error)) {
                return null;
            }
            throw $error;
        }
        return $this->byKey($key);
    }

    public function verify(string $email, string $password): ?Account
    {
        $row = $this->db->one(
            'SELECT user_id, password_hash FROM local_credentials WHERE username = ?',
            [self::address($email)],
        );
        $matches = Passwords::verify($row['password_hash'] ?? null, $password);
        return $row !== null && $matches ? $this->byKey((int) $row['user_id']) : null;
    }

    /** Null when that identity already belongs to somebody. */
    public function createForIdentity(string $provider, string $subject, ?string $email, ?Account $guest): ?Account
    {
        try {
            $key = $this->db->transaction(function () use ($provider, $subject, $email, $guest): int {
                $key = $guest !== null && $guest->isGuest() ? $guest->key : $this->createRow();
                $this->addIdentity($key, $provider, $subject, $email);
                $this->markRegistered($key);
                return $key;
            });
        } catch (PDOException $error) {
            if (Database::isDuplicate($error)) {
                return null;
            }
            throw $error;
        }
        return $this->byKey($key);
    }

    /** Another way in to an account that exists. Null when the identity is taken. */
    public function linkIdentity(Account $account, string $provider, string $subject, ?string $email): ?Account
    {
        try {
            $this->addIdentity($account->key, $provider, $subject, $email);
        } catch (PDOException $error) {
            if (Database::isDuplicate($error)) {
                return null;
            }
            throw $error;
        }
        return $this->byKey($account->key);
    }

    public function touchIdentity(string $provider, string $subject, ?string $email): void
    {
        $this->db->run(
            'UPDATE user_identities SET provider_data = ?, updated_at = CURRENT_TIMESTAMP
              WHERE provider = ? AND provider_user_id = ?',
            [self::providerData($email), $provider, $subject],
        );
    }

    public function createGuest(CreationContext $context): Account
    {
        for ($attempt = 1; $attempt <= self::GUEST_NAME_ATTEMPTS; $attempt++) {
            $base = GuestNames::random();
            $name = $base . '-' . $this->nextGuestSequence($base);
            try {
                $key = $this->db->insert(
                    "INSERT INTO users
                       (public_uuid, status, account_type, guest_name, guest_created_at,
                        creation_method, creation_source, platform, device_class, last_seen_at)
                     VALUES (?, 'ACTIVE', 'ANONYMOUS', ?, CURRENT_TIMESTAMP, 'GUEST_OPT_IN', ?, ?, ?, CURRENT_TIMESTAMP)",
                    [Ids::uuid(), $name, $context->source, $context->platform, $context->deviceClass],
                );
            } catch (PDOException $error) {
                if (Database::isDuplicate($error)) {
                    continue;
                }
                throw $error;
            }
            return $this->byKey($key) ?? throw new RuntimeException('The guest account was not kept.');
        }
        throw new RuntimeException('Could not allocate a guest name.');
    }

    public function markEmailVerified(int $key): void
    {
        $this->db->run('UPDATE users SET email_verified_at = CURRENT_TIMESTAMP WHERE id = ?', [$key]);
    }

    /** A token for the link. Asking again retires the link before it. */
    public function startVerification(Account $account): string
    {
        $token = Ids::secret();
        $this->db->transaction(function () use ($account, $token): void {
            $this->db->run('DELETE FROM email_verifications WHERE user_id = ? AND used_at IS NULL', [$account->key]);
            $this->db->run(
                'INSERT INTO email_verifications (user_id, token_hash, expires_at)
                 VALUES (?, ?, DATE_ADD(UTC_TIMESTAMP(), INTERVAL ? SECOND))',
                [$account->key, Ids::hash($token), self::VERIFICATION_TTL_SECONDS],
            );
        });
        return $token;
    }

    public function completeVerification(string $token): bool
    {
        return $this->db->transaction(function () use ($token): bool {
            $found = $this->db->one(
                'SELECT id, user_id FROM email_verifications
                  WHERE token_hash = ? AND used_at IS NULL AND expires_at > UTC_TIMESTAMP() FOR UPDATE',
                [Ids::hash($token)],
            );
            if ($found === null) {
                return false;
            }
            $this->db->run('UPDATE email_verifications SET used_at = UTC_TIMESTAMP() WHERE id = ?', [$found['id']]);
            $this->markEmailVerified((int) $found['user_id']);
            return true;
        });
    }

    /**
     * The address comes back from the account, never from the request, so the
     * link can only go to the mailbox the account was made with.
     *
     * @return array{token: string, email: string}|null
     */
    public function startPasswordReset(string $email): ?array
    {
        $row = $this->db->one(
            'SELECT user_id, username FROM local_credentials WHERE username = ?',
            [self::address($email)],
        );
        if ($row === null) {
            return null;
        }
        $token = Ids::secret();
        $this->db->run(
            'INSERT INTO password_resets (user_id, token_hash, expires_at)
             VALUES (?, ?, DATE_ADD(UTC_TIMESTAMP(), INTERVAL ? SECOND))',
            [$row['user_id'], Ids::hash($token), self::RESET_TTL_SECONDS],
        );
        return ['token' => $token, 'email' => (string) $row['username']];
    }

    /** Closes every session and remembered browser along with the old password. */
    public function completePasswordReset(string $token, string $password): ?Account
    {
        $key = $this->db->transaction(function () use ($token, $password): ?int {
            $found = $this->db->one(
                'SELECT r.user_id, c.username FROM password_resets r
                   JOIN local_credentials c ON c.user_id = r.user_id
                  WHERE r.token_hash = ? AND r.used_at IS NULL AND r.expires_at > UTC_TIMESTAMP() FOR UPDATE',
                [Ids::hash($token)],
            );
            if ($found === null) {
                return null;
            }
            $key = (int) $found['user_id'];
            $this->setPassword($key, (string) $found['username'], Passwords::hash($password));
            $this->spendResets($key);
            (new Sessions($this->db, $this))->revokeEverythingFor($key);
            return $key;
        });
        return $key === null ? null : $this->byKey($key);
    }

    private static function address(string $email): string
    {
        return mb_strtolower(trim($email));
    }

    private static function providerData(?string $email): string
    {
        return $email === null ? '{}' : json_encode(['email' => $email], JSON_THROW_ON_ERROR);
    }

    private function keyForPassword(string $email): ?int
    {
        $key = $this->db->value('SELECT user_id FROM local_credentials WHERE username = ?', [self::address($email)]);
        return $key === null ? null : (int) $key;
    }

    private function keyForProviderEmail(string $email): ?int
    {
        $key = $this->db->value(
            "SELECT user_id FROM user_identities
              WHERE JSON_UNQUOTE(JSON_EXTRACT(provider_data, '$.email')) COLLATE utf8mb4_bin = ?
              ORDER BY id LIMIT 1",
            [self::address($email)],
        );
        return $key === null ? null : (int) $key;
    }

    private function createRow(): int
    {
        return $this->db->insert(
            "INSERT INTO users (public_uuid, status, creation_method) VALUES (?, 'ACTIVE', 'REGISTRATION')",
            [Ids::uuid()],
        );
    }

    private function markRegistered(int $key): void
    {
        $this->db->run(
            "UPDATE users SET account_type = 'REGISTERED', registered_at = COALESCE(registered_at, CURRENT_TIMESTAMP)
              WHERE id = ?",
            [$key],
        );
    }

    private function setPassword(int $key, string $email, string $hash): void
    {
        $changed = $this->db->run(
            'UPDATE local_credentials SET password_hash = ?, password_changed_at = CURRENT_TIMESTAMP WHERE user_id = ?',
            [$hash, $key],
        )->rowCount();
        if ($changed === 0) {
            $this->db->run(
                'INSERT INTO local_credentials (user_id, username, password_hash, password_changed_at)
                 VALUES (?, ?, ?, CURRENT_TIMESTAMP)',
                [$key, $email, $hash],
            );
        }
    }

    private function addIdentity(int $key, string $provider, string $subject, ?string $email): void
    {
        $this->db->run(
            'INSERT INTO user_identities (user_id, provider, provider_user_id, provider_data) VALUES (?, ?, ?, ?)',
            [$key, $provider, $subject, self::providerData($email)],
        );
    }

    private function spendResets(int $key): void
    {
        $this->db->run(
            'UPDATE password_resets SET used_at = UTC_TIMESTAMP() WHERE user_id = ? AND used_at IS NULL',
            [$key],
        );
    }

    private function nextGuestSequence(string $base): int
    {
        $this->db->run('INSERT IGNORE INTO guest_name_sequences (base_name, next_sequence) VALUES (?, 1)', [$base]);
        $this->db->run(
            'UPDATE guest_name_sequences SET next_sequence = LAST_INSERT_ID(next_sequence + 1) WHERE base_name = ?',
            [$base],
        );
        return max(1, (int) $this->db->value('SELECT LAST_INSERT_ID()') - 1);
    }
}
