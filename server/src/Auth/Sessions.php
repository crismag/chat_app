<?php

declare(strict_types=1);

namespace Chat\Auth;

use Chat\Database;
use Chat\Ids;
use Chat\Time;

/**
 * Signed-in sessions, and the browsers that are remembered after one ends.
 * Both are kept as SHA-256 hashes, in the form the Node API wrote them, so
 * somebody signed in before the move is still signed in after it.
 */
final class Sessions
{
    public const TTL_SECONDS = 30 * 86_400;
    public const GUEST = 'GUEST';
    public const TEMPORARY = 'REGISTERED_TEMPORARY';
    public const PERSISTENT = 'REGISTERED_PERSISTENT';
    public const GUEST_INSTALLATION = 'GUEST_PERSISTENT';

    public function __construct(private readonly Database $db, private readonly Accounts $accounts)
    {
    }

    public function start(Account $account, ?string $installationId, string $type): string
    {
        $token = Ids::secret();
        $this->db->run(
            'INSERT INTO user_sessions
               (public_uuid, user_id, installation_id, session_type, token_hash, last_seen_at, expires_at)
             VALUES (?, ?, ?, ?, ?, UTC_TIMESTAMP(), DATE_ADD(UTC_TIMESTAMP(), INTERVAL ? SECOND))',
            [Ids::uuid(), $account->key, $installationId, $type, Ids::hash($token), self::TTL_SECONDS],
        );
        return $token;
    }

    public function accountFor(string $token): ?Account
    {
        $session = $this->live($token);
        return $session === null ? null : $this->accounts->byKey((int) $session['user_id']);
    }

    /** @return array<string, mixed>|null */
    private function live(string $token): ?array
    {
        return $token === '' ? null : $this->db->one(
            'SELECT id, public_uuid, user_id, installation_id, session_type FROM user_sessions
              WHERE token_hash = ? AND revoked_at IS NULL AND expires_at > UTC_TIMESTAMP()',
            [Ids::hash($token)],
        );
    }

    /** Signs out. True when the browser should be forgotten too. */
    public function end(string $token): bool
    {
        $session = $this->live($token);
        if ($session === null) {
            return false;
        }
        return $this->revoke($session);
    }

    /** @return list<array<string, mixed>> */
    public function list(Account $account, string $currentToken): array
    {
        $current = $this->live($currentToken)['public_uuid'] ?? null;
        $rows = $this->db->all(
            'SELECT s.public_uuid, s.session_type, s.created_at, s.last_seen_at, s.expires_at,
                    i.platform, i.device_class, i.browser_family, i.os_family
               FROM user_sessions s
               LEFT JOIN account_installations i ON i.installation_id = s.installation_id
              WHERE s.user_id = ? AND s.revoked_at IS NULL AND s.expires_at > UTC_TIMESTAMP()
              ORDER BY s.last_seen_at DESC, s.created_at DESC, s.id DESC',
            [$account->key],
        );
        return array_map(static fn (array $row): array => [
            'id' => $row['public_uuid'],
            'sessionType' => $row['session_type'],
            'createdAt' => Time::iso($row['created_at']),
            'lastSeenAt' => Time::iso($row['last_seen_at']),
            'expiresAt' => (int) strtotime($row['expires_at'] . ' UTC') * 1000,
            'platform' => $row['platform'],
            'deviceClass' => $row['device_class'],
            'browserFamily' => $row['browser_family'],
            'osFamily' => $row['os_family'],
            'current' => $row['public_uuid'] === $current,
        ], $rows);
    }

    /** @return bool|null Null when it is not theirs to end, otherwise whether it was this one. */
    public function endById(Account $account, string $id, string $currentToken): ?bool
    {
        $current = $this->live($currentToken)['public_uuid'] ?? null;
        $session = $this->db->one(
            'SELECT id, installation_id, session_type FROM user_sessions
              WHERE public_uuid = ? AND user_id = ? AND revoked_at IS NULL',
            [$id, $account->key],
        );
        if ($session === null) {
            return null;
        }
        $this->revoke($session);
        return $id === $current;
    }

    public function endOthers(Account $account, string $currentToken): int
    {
        $sessions = $this->db->all(
            'SELECT id, installation_id, session_type FROM user_sessions
              WHERE user_id = ? AND token_hash <> ? AND revoked_at IS NULL AND expires_at > UTC_TIMESTAMP()',
            [$account->key, Ids::hash($currentToken)],
        );
        $mine = $this->live($currentToken)['installation_id'] ?? null;
        foreach ($sessions as $session) {
            /* An older session on this same browser ends; the browser stays remembered. */
            if ($mine !== null && $session['installation_id'] === $mine) {
                $session['installation_id'] = null;
            }
            $this->revoke($session);
        }
        return count($sessions);
    }

    public function revokeEverythingFor(int $accountKey): void
    {
        foreach (['user_sessions', 'account_installations'] as $table) {
            $this->db->run(
                "UPDATE {$table} SET revoked_at = CURRENT_TIMESTAMP WHERE user_id = ? AND revoked_at IS NULL",
                [$accountKey],
            );
        }
    }

    /**
     * @param array{platform: string, deviceClass: string|null, browserFamily?: string|null, osFamily?: string|null} $browser
     * @return array{installationId: string, credential: string}
     */
    public function remember(Account $account, array $browser, string $type): array
    {
        $installationId = Ids::uuid();
        $secret = Ids::secret();
        $this->db->run(
            'INSERT INTO account_installations
               (user_id, installation_id, credential_hash, platform, device_class,
                browser_family, os_family, persistence_type, last_seen_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, CURRENT_TIMESTAMP)',
            [
                $account->key,
                $installationId,
                Ids::hash($secret),
                $browser['platform'],
                $browser['deviceClass'],
                $browser['browserFamily'] ?? null,
                $browser['osFamily'] ?? null,
                $type,
            ],
        );
        return ['installationId' => $installationId, 'credential' => "{$installationId}.{$secret}"];
    }

    /** @return array{account: Account, installationId: string}|null */
    public function recognise(string $credential): ?array
    {
        [$installationId, $secret] = array_pad(explode('.', $credential, 2), 2, '');
        if ($installationId === '' || $secret === '') {
            return null;
        }
        $row = $this->db->one(
            'SELECT user_id, credential_hash FROM account_installations
              WHERE installation_id = ? AND revoked_at IS NULL',
            [$installationId],
        );
        if ($row === null || !hash_equals((string) $row['credential_hash'], Ids::hash($secret))) {
            return null;
        }
        $this->db->run(
            'UPDATE account_installations SET last_seen_at = CURRENT_TIMESTAMP WHERE installation_id = ?',
            [$installationId],
        );
        $account = $this->accounts->byKey((int) $row['user_id']);
        return $account === null ? null : ['account' => $account, 'installationId' => $installationId];
    }

    /** Forgetting a browser ends the sessions it started. */
    public function forget(string $installationId): void
    {
        foreach (['account_installations', 'user_sessions'] as $table) {
            $this->db->run(
                "UPDATE {$table} SET revoked_at = CURRENT_TIMESTAMP WHERE installation_id = ? AND revoked_at IS NULL",
                [$installationId],
            );
        }
    }

    /** @param array<string, mixed> $session */
    private function revoke(array $session): bool
    {
        $this->db->run(
            'UPDATE user_sessions SET revoked_at = CURRENT_TIMESTAMP WHERE id = ? AND revoked_at IS NULL',
            [$session['id']],
        );
        if ($session['installation_id'] === null || $session['session_type'] !== self::PERSISTENT) {
            return false;
        }
        $this->forget((string) $session['installation_id']);
        return true;
    }
}
