<?php

declare(strict_types=1);

namespace Chat\Tests\Auth;

use Chat\Auth\GoogleIdentity;
use Chat\Services;
use Chat\Tests\ApiTestCase;
use Chat\Tests\Browser;
use Chat\Tests\Reply;
use Chat\Tests\TestDatabase;
use Chat\Env;

final class GoogleTest extends ApiTestCase
{
    private function signIn(Browser $browser, string $subject, ?string $email, bool $verified = true): Reply
    {
        $this->google[$subject] = new GoogleIdentity($subject, $email, $verified);
        return $browser->post('/api/auth/google', ['credential' => $subject]);
    }

    private static function subject(): string
    {
        return bin2hex(random_bytes(10));
    }

    public function testAGoogleSignInMakesOneVerifiedAccount(): void
    {
        $subject = self::subject();
        $email = $this->email();
        $browser = $this->browser();
        $reply = $this->signIn($browser, $subject, $email);
        self::assertSame(200, $reply->status);
        self::assertSame(['REGISTERED', $email, true], [$reply->json['accountType'], $reply->json['email'], $reply->json['emailVerified']]);
        self::assertStringNotContainsString($subject, $reply->raw);
        self::assertSame($reply->json, $this->signIn($this->browser(), $subject, $email)->json);
        self::assertNotSame($reply->json['id'], $this->signIn($this->browser(), self::subject(), $this->email())->json['id']);

        $browser->post('/api/auth/logout');
        self::assertSame(401, $browser->get('/api/auth/me')->status);
    }

    public function testAGuestKeepsTheirAccount(): void
    {
        [$browser, $id] = $this->guest();
        $reply = $this->signIn($browser, self::subject(), $this->email());
        self::assertSame($id, $reply->json['id']);
        self::assertNotNull($reply->json['guestName']);
    }

    public function testAGuestsWorkFollowsThemIntoAnAccountGoogleAlreadyOpens(): void
    {
        $subject = self::subject();
        $email = $this->email();
        $id = $this->signIn($this->browser(), $subject, $email)->json['id'];
        [$browser, $guestId] = $this->guest();
        $this->writeReflection($guestId);
        $reply = $this->signIn($browser, $subject, $email);
        self::assertSame([$id, 1], [$reply->json['id'], $reply->json['merged']]);
    }

    public function testAConfirmedAddressOpensTheAccountItAlreadyHas(): void
    {
        [, $email, $id] = $this->registered();
        [$browser, $guestId] = $this->guest();
        $this->writeReflection($guestId);
        $reply = $this->signIn($browser, self::subject(), $email);
        self::assertSame([$id, 1, true], [$reply->json['id'], $reply->json['merged'], $reply->json['emailVerified']]);
        self::assertSame(200, $this->login($this->browser(), $email)->status, 'The password still works.');
    }

    public function testAnUnconfirmedAddressOpensNobodysAccount(): void
    {
        [, $email, $id] = $this->registered();
        $reply = $this->signIn($this->browser(), self::subject(), $email, false);
        self::assertSame(200, $reply->status);
        self::assertNotSame($id, $reply->json['id']);
        self::assertFalse($reply->json['emailVerified']);
    }

    public function testACredentialThatDoesNotVerifyMakesNobody(): void
    {
        $before = $this->db->value('SELECT COUNT(*) FROM users');
        foreach ([['credential' => 'forged'], ['credential' => 5], [], 'nonsense'] as $body) {
            $reply = $this->browser()->post('/api/auth/google', $body);
            self::assertSame(401, $reply->status);
            self::assertSame(['error' => 'That Google sign-in could not be verified. Try again.'], $reply->json);
        }
        self::assertSame($before, $this->db->value('SELECT COUNT(*) FROM users'));
    }

    public function testThePageLearnsWhetherGoogleIsSetUp(): void
    {
        $services = new Services(new Env([]), static fn () => TestDatabase::connection());
        $off = new Browser($services);
        self::assertSame(['clientId' => null, 'configured' => false], $off->get('/api/auth/google/config')->json);
        self::assertSame(503, $off->post('/api/auth/google', ['credential' => 'x'])->status);

        $this->configure(['GOOGLE_CLIENT_ID' => 'client.example', 'GOOGLE_CLIENT_SECRET' => 'hush']);
        $on = $this->browser()->get('/api/auth/google/config');
        self::assertSame(['clientId' => 'client.example', 'configured' => true], $on->json);
        self::assertStringNotContainsString('hush', $on->raw);
    }
}
