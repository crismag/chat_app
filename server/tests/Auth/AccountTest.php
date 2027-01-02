<?php

declare(strict_types=1);

namespace Chat\Tests\Auth;

use Chat\Auth\Passwords;
use Chat\Tests\ApiTestCase;

final class AccountTest extends ApiTestCase
{
    /** Written by the Node API's own library (argon2 0.45) for "correct horse". */
    private const NODE_HASH = '$argon2id$v=19$m=65536,p=4,t=3$Bg1UOubYEu6XD4Ynxnz0HA$5Xr5572SG4Gm+s0xrSNVZ7J5Fft7STl9G+yvkizUFas';

    public function testAVisitorIsNobody(): void
    {
        $reply = $this->browser()->get('/api/auth/me');
        self::assertSame(401, $reply->status);
        self::assertSame(['error' => 'Unauthenticated.'], $reply->json);
        self::assertNull($reply->setCookie('chat_session'));
    }

    public function testAPasswordSetBeforeTheMoveStillWorks(): void
    {
        [$browser, $email, $id] = $this->registered();
        $this->db->run('UPDATE local_credentials SET password_hash = ? WHERE user_id = ?', [self::NODE_HASH, $this->keyOf($id)]);

        self::assertSame(401, $this->login($this->browser(), $email, 'wrong horse')->status);
        self::assertSame(200, $this->login($this->browser(), $email, 'correct horse')->status);
        self::assertTrue(Passwords::verify(self::NODE_HASH, 'correct horse'));
    }

    public function testASessionAndAGuestBrowserFromBeforeTheMoveAreStillSignedIn(): void
    {
        [, , $id] = $this->registered();
        $this->db->run(
            "INSERT INTO user_sessions (public_uuid, user_id, session_type, token_hash, expires_at)
             VALUES (UUID(), ?, 'REGISTERED_PERSISTENT', ?, DATE_ADD(UTC_TIMESTAMP(), INTERVAL 1 DAY))",
            [$this->keyOf($id), hash('sha256', $token = bin2hex(random_bytes(32)))],
        );
        $signedIn = $this->browser();
        $signedIn->cookies = ['chat_session' => $token];
        self::assertSame($id, $signedIn->get('/api/auth/me')->json['id']);

        [, $guestId] = $this->guest();
        $installation = '11111111-2222-4333-8444-' . bin2hex(random_bytes(6));
        $this->db->run(
            "INSERT INTO account_installations (user_id, installation_id, credential_hash, persistence_type)
             VALUES (?, ?, ?, 'GUEST_PERSISTENT')",
            [$this->keyOf($guestId), $installation, hash('sha256', $token)],
        );
        $remembered = $this->browser();
        $remembered->cookies = ['chat_install' => "{$installation}.{$token}"];
        self::assertSame($guestId, $remembered->get('/api/auth/me')->json['id']);
        self::assertArrayHasKey('chat_session', $remembered->cookies);

        $forged = $this->browser();
        $forged->cookies = ['chat_install' => "{$installation}.wrong"];
        self::assertSame(401, $forged->get('/api/auth/me')->status);
    }

    public function testRegisteringDescribesTheAccountAndSignsIn(): void
    {
        $browser = $this->browser();
        $email = $this->email();
        $reply = $browser->post('/api/auth/register', ['email' => '  ' . strtoupper($email) . ' ', 'password' => self::PASSWORD]);

        self::assertSame(201, $reply->status);
        self::assertSame([
            'id' => $reply->json['id'],
            'accountType' => 'REGISTERED',
            'email' => $email,
            'guestName' => null,
            'emailVerified' => false,
            'displayName' => null,
            'handle' => null,
            'avatarUrl' => null,
        ], $reply->json);
        self::assertSame($reply->json, $browser->get('/api/auth/me')->json);
        self::assertStringStartsWith('$argon2id$', (string) $this->db->value(
            'SELECT password_hash FROM local_credentials WHERE username = ?',
            [$email],
        ));
    }

    public function testTheProfileIsPartOfTheAccount(): void
    {
        [$browser, , $id] = $this->registered();
        $handle = 'maria' . bin2hex(random_bytes(4));
        $this->db->run(
            "INSERT INTO profiles (user_id, username, display_name) VALUES (?, ?, 'María')",
            [$this->keyOf($id), $handle],
        );
        $this->db->run(
            "INSERT INTO profile_avatars (user_id, bytes, content_type, updated_at)
             VALUES (?, 'x', 'image/png', '2027-01-02 03:04:05.678')",
            [$this->keyOf($id)],
        );
        $reply = $browser->get('/api/auth/me');
        self::assertSame('María', $reply->json['displayName']);
        self::assertSame("/api/profiles/{$handle}/avatar?v=2027-01-02T03%3A04%3A05.678Z", $reply->json['avatarUrl']);
        self::assertStringContainsString('"María"', $reply->raw);
    }

    public function testBadRegistrationsAreRefused(): void
    {
        $browser = $this->browser();
        $tooLong = str_repeat('a', 250) . '@example.test';
        foreach (
            [
                null, 'not json', [], ['email' => 'a@example.test', 'password' => 'short'],
                ['email' => ['a'], 'password' => self::PASSWORD], ['email' => $tooLong, 'password' => self::PASSWORD],
            ] as $body
        ) {
            self::assertSame(400, $browser->post('/api/auth/register', $body)->status);
        }
    }

    public function testATakenAddressIsSaidToBeTaken(): void
    {
        [, $email] = $this->registered();
        $stranger = $this->browser()->post('/api/auth/register', ['email' => $email, 'password' => self::PASSWORD]);
        self::assertSame(409, $stranger->status);
        self::assertSame(['error', 'accountExists'], array_keys($stranger->json));

        [$guest, $guestId] = $this->guest();
        $this->writeReflection($guestId);
        $reply = $guest->post('/api/auth/register', ['email' => $email, 'password' => self::PASSWORD]);
        self::assertSame(1, $reply->json['guestReflections']);
        self::assertSame($guestId, $guest->get('/api/auth/me')->json['id'], 'Refusing must not sign the guest out.');
    }

    public function testRegistrationCanBePaused(): void
    {
        $this->configure(['CHAT_DISABLE_REGISTRATION' => '1']);
        $reply = $this->browser()->post('/api/auth/register', ['email' => $this->email(), 'password' => self::PASSWORD]);
        self::assertSame(503, $reply->status);
        self::assertStringContainsString('paused', $reply->json['error']);
        self::assertSame(201, $this->browser()->post('/api/auth/guest')->status);
    }

    public function testThrowawayProvidersAreRefusedUnlessAllowedHere(): void
    {
        $lists = sys_get_temp_dir() . '/chat-lists-' . bin2hex(random_bytes(4));
        mkdir($lists);
        file_put_contents("{$lists}/disposable-domains.txt", "throwaway.test\nchurch.test\nmünchen.test\n");
        file_put_contents("{$lists}/allowlist.txt", "# ours\nChurch.test. # a real parish\n");
        file_put_contents("{$lists}/blocklist.txt", "blocked.test\n");
        $status = function (string $domain): int {
            $email = bin2hex(random_bytes(5)) . "@{$domain}";
            return $this->browser()->post('/api/auth/register', ['email' => $email, 'password' => self::PASSWORD])->status;
        };

        $this->configure(['EMAIL_DOMAIN_LIST_DIR' => $lists]);
        self::assertSame(400, $status('throwaway.test'));
        self::assertSame(400, $status('blocked.test'));
        self::assertSame(400, $status('xn--mnchen-3ya.test'));
        self::assertSame(201, $status('church.test'));
        self::assertSame(201, $status('ordinary.test'));

        $this->configure(['EMAIL_DOMAIN_LIST_DIR' => "{$lists}/missing"]);
        self::assertSame(201, $status('throwaway.test'));
    }

    public function testSigningInSaysOneThingWhateverWasWrong(): void
    {
        [, $email] = $this->registered();
        $wrong = $this->login($this->browser(), $email, 'not the password');
        $unknown = $this->login($this->browser(), $this->email());
        self::assertSame([401, 401], [$wrong->status, $unknown->status]);
        self::assertSame(['error' => 'Invalid email or password.'], $wrong->json);
        self::assertSame($wrong->json, $unknown->json);
        self::assertSame(401, $this->browser()->post('/api/auth/login', 'nonsense')->status);
    }

    public function testStayingSignedInIsAChoice(): void
    {
        [, $email] = $this->registered();
        $once = $this->login($this->browser(), $email);
        self::assertStringNotContainsString('Max-Age', (string) $once->setCookie('chat_session'));
        self::assertNull($once->setCookie('chat_install'));

        $kept = $this->login($this->browser(), $email, keep: true);
        self::assertStringContainsString('; Max-Age=2592000; Path=/; HttpOnly; SameSite=Lax', (string) $kept->setCookie('chat_session'));
        self::assertStringContainsString('; Max-Age=34560000;', (string) $kept->setCookie('chat_install'));
    }

    public function testCookiesAreSecureInProductionAndCrossSiteOnlyForThePhoneApp(): void
    {
        $this->configure(['NODE_ENV' => 'production']);
        $web = (string) $this->browser()->post('/api/auth/guest')->setCookie('chat_session');
        self::assertStringEndsWith('; HttpOnly; Secure; SameSite=Lax', $web);

        $this->configure([]);
        $phone = $this->browser()->post('/api/auth/guest', null, ['Origin' => 'capacitor://localhost']);
        self::assertStringEndsWith('; HttpOnly; Secure; SameSite=None', (string) $phone->setCookie('chat_session'));
    }

    public function testGuessingOnePasswordIsSlowedDown(): void
    {
        [, $email] = $this->registered();
        for ($i = 0; $i < 10; $i++) {
            self::assertSame(401, $this->login($this->browser(), $email, 'wrong password')->status);
        }
        $refused = $this->login($this->browser(), $email);
        self::assertSame(429, $refused->status);
        self::assertSame(['error' => 'Too many sign-in attempts. Try again shortly.'], $refused->json);
        self::assertGreaterThan(0, (int) $refused->header('Retry-After'));
    }

    public function testTryingManyAddressesFromOnePlaceIsSlowedDown(): void
    {
        $browser = $this->browser();
        for ($i = 0; $i < 40; $i++) {
            self::assertSame(401, $browser->post('/api/auth/login', ['email' => '', 'password' => ''])->status);
        }
        self::assertSame(429, $browser->post('/api/auth/login', ['email' => '', 'password' => ''])->status);
    }
}
