<?php

declare(strict_types=1);

namespace Chat\Tests\Auth;

use Chat\Tests\ApiTestCase;

final class MailLinksTest extends ApiTestCase
{
    private const SENT = 'If that address has an account, a link to set a new password is on its way. It works for one hour.';

    public function testTheVerificationLinkConfirmsTheAddressAndSignsNobodyIn(): void
    {
        [$browser, $email] = $this->registered();
        $token = (string) $this->outbox->tokenFor($email);
        self::assertStringContainsString('https://web.example.test/verify-email?token=', $this->outbox->sent[0]->text);
        self::assertSame(0, (int) $this->db->value('SELECT COUNT(*) FROM email_verifications WHERE token_hash = ?', [$token]));

        $elsewhere = $this->browser();
        $reply = $elsewhere->post('/api/auth/verify-email', ['token' => $token]);
        self::assertSame(['verified' => true, 'message' => 'Your email address is confirmed.'], $reply->json);
        self::assertSame([], $elsewhere->cookies);
        self::assertTrue($browser->get('/api/auth/me')->json['emailVerified']);
        self::assertSame(400, $elsewhere->post('/api/auth/verify-email', ['token' => $token])->status);

        $this->outbox->sent = [];
        $browser->post('/api/auth/send-verification');
        self::assertSame([], $this->outbox->sent, 'A confirmed address is not written to again.');
    }

    public function testAskingAgainRetiresTheLinkBeforeIt(): void
    {
        [$browser, $email] = $this->registered();
        $first = $this->outbox->tokenFor($email);
        $browser->post('/api/auth/send-verification');
        $second = $this->outbox->tokenFor($email);
        self::assertNotSame($first, $second);
        $refused = $browser->post('/api/auth/verify-email', ['token' => $first]);
        self::assertSame(400, $refused->status);
        foreach (['', 'made-up', ['x']] as $token) {
            self::assertSame($refused->json, $browser->post('/api/auth/verify-email', ['token' => $token])->json);
        }
        $this->db->run('UPDATE email_verifications SET expires_at = DATE_SUB(UTC_TIMESTAMP(), INTERVAL 1 SECOND) WHERE token_hash = ?', [hash('sha256', (string) $second)]);
        self::assertSame(400, $browser->post('/api/auth/verify-email', ['token' => $second])->status);
    }

    public function testAskingForALinkSaysTheSameToEverybody(): void
    {
        [$registered, $email] = $this->registered();
        [$guest] = $this->guest();
        $this->outbox->sent = [];
        $answers = [];
        foreach ([$registered, $guest, $this->browser()] as $browser) {
            $answers[] = $browser->post('/api/auth/send-verification')->raw;
        }
        self::assertCount(1, array_unique($answers));
        self::assertSame([$email], array_column($this->outbox->sent, 'to'));
    }

    public function testAResetSetsThePasswordAndClosesEverySession(): void
    {
        [$old, $email, $id] = $this->registered();
        $somewhere = $this->browser();
        self::assertSame(['message' => self::SENT], $somewhere->post('/api/auth/forgot-password', ['email' => strtoupper($email)])->json);
        $token = $this->outbox->tokenFor($email);

        $short = $somewhere->post('/api/auth/reset-password', ['token' => $token, 'password' => 'short']);
        self::assertSame([400, 'password'], [$short->status, $short->json['field']]);

        $reply = $somewhere->post('/api/auth/reset-password', ['token' => $token, 'password' => 'a new password']);
        self::assertSame(200, $reply->status);
        self::assertSame($id, $somewhere->get('/api/auth/me')->json['id']);
        self::assertStringNotContainsString('Max-Age', (string) $reply->setCookie('chat_session'));
        self::assertSame(401, $old->get('/api/auth/me')->status);
        self::assertSame(401, $this->login($this->browser(), $email)->status);
        self::assertSame(200, $this->login($this->browser(), $email, 'a new password')->status);

        $again = $somewhere->post('/api/auth/reset-password', ['token' => $token, 'password' => 'another password']);
        self::assertSame([400, 'token'], [$again->status, $again->json['field']]);
    }

    public function testUsingOneResetLinkSpendsTheOthers(): void
    {
        [, $email] = $this->registered();
        $browser = $this->browser();
        $browser->post('/api/auth/forgot-password', ['email' => $email]);
        $first = $this->outbox->tokenFor($email);
        $browser->post('/api/auth/forgot-password', ['email' => $email]);
        $second = $this->outbox->tokenFor($email);
        self::assertSame(200, $browser->post('/api/auth/reset-password', ['token' => $second, 'password' => 'a new password'])->status);
        self::assertSame(400, $browser->post('/api/auth/reset-password', ['token' => $first, 'password' => 'a new password'])->status);
    }

    public function testAnExpiredResetLinkIsRefused(): void
    {
        [, $email, $id] = $this->registered();
        $browser = $this->browser();
        $browser->post('/api/auth/forgot-password', ['email' => $email]);
        $this->db->run('UPDATE password_resets SET expires_at = DATE_SUB(UTC_TIMESTAMP(), INTERVAL 1 SECOND) WHERE user_id = ?', [$this->keyOf($id)]);
        self::assertSame(400, $browser->post('/api/auth/reset-password', ['token' => $this->outbox->tokenFor($email), 'password' => 'a new password'])->status);
    }

    public function testForgettingAPasswordRevealsNothing(): void
    {
        $unknown = $this->email();
        foreach ([['email' => $unknown], ['email' => 'nonsense'], [], 'not json'] as $body) {
            $reply = $this->browser()->post('/api/auth/forgot-password', $body);
            self::assertSame([200, ['message' => self::SENT]], [$reply->status, $reply->json]);
        }
        self::assertSame([], $this->outbox->sent);
    }

    /** An accent makes a different address, so it must find a different account. */
    public function testALookalikeAddressIsSomebodyElse(): void
    {
        $name = bin2hex(random_bytes(6));
        $real = "{$name}@example.test";
        $lookalike = "{$name}@éxample.test";
        $this->browser()->post('/api/auth/register', ['email' => $real, 'password' => self::PASSWORD]);
        $this->outbox->sent = [];

        $this->browser()->post('/api/auth/forgot-password', ['email' => $lookalike]);
        self::assertSame([], $this->outbox->sent);
        self::assertSame(401, $this->login($this->browser(), $lookalike)->status);
        self::assertSame(201, $this->browser()->post('/api/auth/register', ['email' => $lookalike, 'password' => self::PASSWORD])->status);
    }

    public function testNothingIsSentToADomainThatTakesNoMail(): void
    {
        $asked = 0;
        $this->dns = static function (string $domain, int $type) use (&$asked): array {
            $asked++;
            return [];
        };
        $email = bin2hex(random_bytes(5)) . '@' . bin2hex(random_bytes(5)) . '.test';
        $this->browser()->post('/api/auth/register', ['email' => $email, 'password' => self::PASSWORD]);
        $this->outbox->sent = [];
        for ($i = 0; $i < 2; $i++) {
            self::assertSame(['message' => self::SENT], $this->browser()->post('/api/auth/forgot-password', ['email' => $email])->json);
        }
        self::assertSame([], $this->outbox->sent);
        self::assertSame(2, $asked, 'The answer is remembered.');
    }

    public function testADnsServerThatCannotAnswerStopsNobody(): void
    {
        $this->dns = static fn (string $domain, int $type): bool => false;
        [, $email] = $this->registered();
        $this->outbox->sent = [];
        $this->browser()->post('/api/auth/forgot-password', ['email' => $email]);
        self::assertNotNull($this->outbox->tokenFor($email));
    }

    public function testAForgedOriginDoesNotChooseTheLinkAndNoSiteMeansNoLink(): void
    {
        [, $email] = $this->registered();
        $this->browser()->post('/api/auth/forgot-password', ['email' => $email], ['Origin' => 'https://evil.example.test']);
        $last = end($this->outbox->sent);
        self::assertNotFalse($last);
        self::assertStringContainsString('https://web.example.test/reset-password?token=', $last->text);
        self::assertStringNotContainsString('evil', $last->text . $last->html);

        $this->configure(['CHAT_PUBLIC_WEB_ORIGIN' => '', 'NODE_ENV' => 'production']);
        $this->outbox->sent = [];
        $this->browser()->post('/api/auth/forgot-password', ['email' => $email]);
        self::assertSame([], $this->outbox->sent);
    }
}
