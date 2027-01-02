<?php

declare(strict_types=1);

namespace Chat\Tests\Auth;

use Chat\Tests\ApiTestCase;

final class SessionsTest extends ApiTestCase
{
    public function testEachSignedInBrowserIsListedAndThisOneIsMarked(): void
    {
        [$first, $email] = $this->registered();
        $second = $this->browser();
        $second->post('/api/auth/login', ['email' => $email, 'password' => self::PASSWORD, 'keepSignedIn' => true], [
            'Sec-CH-UA' => '"Chromium";v="140", "Microsoft Edge";v="140"',
            'Sec-CH-UA-Platform' => '"Windows"',
            'Sec-CH-UA-Mobile' => '?0',
        ]);
        $reply = $second->get('/api/auth/sessions');
        self::assertCount(2, $reply->json['sessions']);
        $mine = array_values(array_filter($reply->json['sessions'], static fn (array $one): bool => $one['current']));
        self::assertCount(1, $mine);
        self::assertSame(
            ['REGISTERED_PERSISTENT', 'WEB', 'DESKTOP', 'Edge', 'Windows'],
            [$mine[0]['sessionType'], $mine[0]['platform'], $mine[0]['deviceClass'], $mine[0]['browserFamily'], $mine[0]['osFamily']],
        );
        self::assertEqualsWithDelta((time() + 30 * 86_400) * 1000, $mine[0]['expiresAt'], 60_000);

        foreach ([...array_values($first->cookies), ...array_values($second->cookies)] as $secret) {
            self::assertStringNotContainsString($secret, $reply->raw);
            self::assertStringNotContainsString(hash('sha256', $secret), $reply->raw);
        }
    }

    public function testEndingOneLeavesTheOthersAlone(): void
    {
        [$first, $email] = $this->registered();
        $second = $this->browser();
        $this->login($second, $email);
        $target = current(array_filter($second->get('/api/auth/sessions')->json['sessions'], static fn (array $one): bool => !$one['current']));
        self::assertIsArray($target);

        self::assertSame(['ok' => true], $second->send('DELETE', "/api/auth/sessions/{$target['id']}")->json);
        self::assertSame(401, $first->get('/api/auth/me')->status, 'Its remembered browser is forgotten too.');
        self::assertSame(200, $second->get('/api/auth/me')->status);
        self::assertSame(404, $second->send('DELETE', "/api/auth/sessions/{$target['id']}")->status);
    }

    public function testNobodyCanEndSomebodyElsesSession(): void
    {
        [$victim] = $this->registered();
        [$other] = $this->registered();
        $id = $victim->get('/api/auth/sessions')->json['sessions'][0]['id'];
        self::assertSame(404, $other->send('DELETE', "/api/auth/sessions/{$id}")->status);
        self::assertSame(200, $victim->get('/api/auth/me')->status);
    }

    public function testSigningOutEverywhereElseKeepsThisBrowserRemembered(): void
    {
        [$here, $email] = $this->registered();
        /* The same browser came back after its session lapsed, so it has two. */
        unset($here->cookies['chat_session']);
        $here->get('/api/auth/me');
        $away = $this->browser();
        $this->login($away, $email, keep: true);

        self::assertSame(['ok' => true, 'revoked' => 2], $here->post('/api/auth/sessions/revoke-others')->json);
        self::assertSame(401, $away->get('/api/auth/me')->status);
        unset($here->cookies['chat_session']);
        self::assertSame(200, $here->get('/api/auth/me')->status);
    }

    public function testGuestsAndVisitorsHaveNothingToManage(): void
    {
        [$guest] = $this->guest();
        foreach ([$guest, $this->browser()] as $browser) {
            self::assertSame(401, $browser->get('/api/auth/sessions')->status);
            self::assertSame(401, $browser->post('/api/auth/sessions/revoke-others')->status);
            self::assertSame(401, $browser->send('DELETE', '/api/auth/sessions/anything')->status);
        }
    }

    public function testSigningOutForgetsARegisteredBrowserButNotAGuest(): void
    {
        [$registered] = $this->registered();
        $cookies = $registered->cookies;
        self::assertSame(['ok' => true], $registered->post('/api/auth/logout')->json);
        self::assertSame([], $registered->cookies);
        $registered->cookies = $cookies;
        self::assertSame(401, $registered->get('/api/auth/me')->status);

        [$guest, $id] = $this->guest();
        $guest->post('/api/auth/logout');
        self::assertSame(['chat_install'], array_keys($guest->cookies));
        self::assertSame($id, $guest->get('/api/auth/me')->json['id']);

        $guest->post('/api/auth/forget-installation');
        self::assertSame([], $guest->cookies);
        self::assertSame(200, $this->browser()->post('/api/auth/logout')->status);
    }

    public function testAnExpiredSessionIsNotASession(): void
    {
        [$browser, , $id] = $this->registered();
        unset($browser->cookies['chat_install']);
        $this->db->run('UPDATE user_sessions SET expires_at = DATE_SUB(UTC_TIMESTAMP(), INTERVAL 1 SECOND) WHERE user_id = ?', [$this->keyOf($id)]);
        self::assertSame(401, $browser->get('/api/auth/me')->status);
    }

    public function testRegisteringInABrowserSomebodyElseIsRememberedInDoesNotShareIt(): void
    {
        [$browser, , $firstId] = $this->registered();
        $second = $browser->post('/api/auth/register', ['email' => $this->email(), 'password' => self::PASSWORD]);
        self::assertNotSame($firstId, $second->json['id']);
        unset($browser->cookies['chat_session']);
        self::assertSame($second->json['id'], $browser->get('/api/auth/me')->json['id']);
    }
}
