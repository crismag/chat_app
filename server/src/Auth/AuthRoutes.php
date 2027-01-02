<?php

declare(strict_types=1);

namespace Chat\Auth;

use Chat\Http\Capabilities;
use Chat\Http\Ctx;
use Chat\Http\RateLimiter;
use Chat\Http\Router;
use Chat\Services;
use Chat\Time;
use Psr\Http\Message\ResponseInterface;
use Throwable;

final class AuthRoutes
{
    private const EMAIL_MAXIMUM = 254;
    private const TOO_MANY_SIGN_INS = 'Too many sign-in attempts. Try again shortly.';
    private const TOO_MANY_ACCOUNTS = 'Too many accounts from here. Try again shortly.';

    private function __construct(private readonly Services $services)
    {
    }

    public static function register(Router $routes, Services $services): void
    {
        $auth = new self($services);
        $routes->get('/api/auth/me', $auth->me(...));
        $routes->post('/api/auth/guest', $auth->guest(...));
        $routes->post('/api/auth/register', $auth->signUp(...));
        $routes->post('/api/auth/login', $auth->login(...));
        $routes->post('/api/auth/google', $auth->google(...));
        $routes->get('/api/auth/google/config', $auth->googleConfig(...));
        $routes->post('/api/auth/send-verification', $auth->sendVerification(...));
        $routes->post('/api/auth/verify-email', $auth->verifyEmail(...));
        $routes->post('/api/auth/forgot-password', $auth->forgotPassword(...));
        $routes->post('/api/auth/reset-password', $auth->resetPassword(...));
        $routes->get('/api/auth/sessions', $auth->sessions(...));
        $routes->post('/api/auth/sessions/revoke-others', $auth->endOtherSessions(...));
        $routes->delete('/api/auth/sessions/{id}', $auth->endSession(...));
        $routes->post('/api/auth/logout', $auth->logout(...));
        $routes->post('/api/auth/forget-installation', $auth->forgetInstallation(...));
    }

    private function me(Ctx $c): ResponseInterface
    {
        $account = $this->services->visitor()->account($c);
        return $account === null ? self::signedOut($c) : $c->respond($this->describe($account));
    }

    /** The only place a guest is made, and never a second one for the same browser. */
    private function guest(Ctx $c): ResponseInterface
    {
        $visitor = $this->services->visitor();
        $existing = $visitor->account($c);
        if ($existing !== null) {
            return $c->respond($this->describe($existing));
        }
        $wait = $this->services->limits()->take('guest', $c->address(), 10);
        if ($wait !== null) {
            return $c->tooMany($wait, self::TOO_MANY_ACCOUNTS);
        }
        $guest = $this->services->accounts()->createGuest(
            CreationContext::read($c->json(), Visitor::deviceClass($c)),
        );
        $installationId = $visitor->remember($c, $guest, Sessions::GUEST_INSTALLATION);
        $visitor->begin($c, $guest, $installationId, true);
        return $c->respond($this->describe($guest), 201);
    }

    private function signUp(Ctx $c): ResponseInterface
    {
        if (!Capabilities::Registration->enabled($this->services->env)) {
            return $c->respond(['error' => Capabilities::Registration->reason()], 503);
        }
        $wait = $this->services->limits()->take('register', $c->address(), 10);
        if ($wait !== null) {
            return $c->tooMany($wait, self::TOO_MANY_ACCOUNTS);
        }
        $email = self::email($c);
        $password = $c->text('password');
        if ($email === '' || strlen($email) > self::EMAIL_MAXIMUM || mb_strlen($password) < Passwords::MINIMUM) {
            return $c->respond(['error' => 'Email and a password of at least 8 characters are required.'], 400);
        }
        if ($this->services->domainLists()->refuses(self::domain($email))) {
            return $c->respond([
                'error' => 'That email provider cannot be used here. '
                    . 'Please use an address you will still have next month.',
            ], 400);
        }

        $visitor = $this->services->visitor();
        $known = $visitor->recognised($c);
        $guest = $known !== null && $known['account']->isGuest() ? $known['account'] : null;
        $account = $this->services->accounts()->register($email, $password, $guest);
        if ($account === null) {
            return $c->respond([
                'error' => 'An account with that email already exists.',
                'accountExists' => true,
                ...($guest === null ? [] : ['guestReflections' => $this->reflectionsOwnedBy($guest)]),
            ], 409);
        }
        /* A browser remembered as somebody else's is remembered again, as this person's. */
        $installationId = $guest !== null
            ? $known['installationId']
            : $visitor->remember($c, $account, Sessions::PERSISTENT);
        $visitor->begin($c, $account, $installationId, true);
        $this->mailVerification($account);
        return $c->respond($this->describe($account), 201);
    }

    private function login(Ctx $c): ResponseInterface
    {
        $email = self::email($c);
        $limits = $this->services->limits();
        $wait = $limits->take('login-address', $c->address(), 40);
        if ($wait === null && $email !== '') {
            $wait = $limits->take('login-email', $email, 10);
        }
        if ($wait !== null) {
            return $c->tooMany($wait, self::TOO_MANY_SIGN_INS);
        }
        $account = $this->services->accounts()->verify($email, $c->text('password'));
        if ($account === null) {
            return $c->respond(['error' => 'Invalid email or password.'], 401);
        }
        $merged = $this->bringGuestWork($c, $account);
        return $this->welcome($c, $account, $merged);
    }

    private function google(Ctx $c): ResponseInterface
    {
        $verifier = $this->services->google();
        if ($verifier === null) {
            return $c->respond(['error' => 'Signing in with Google is not configured on this server.'], 503);
        }
        $wait = $this->services->limits()->take('google', $c->address(), 10);
        if ($wait !== null) {
            return $c->tooMany($wait, self::TOO_MANY_SIGN_INS);
        }
        try {
            $identity = $verifier->verify($c->text('credential'));
        } catch (GoogleRefused $refused) {
            $this->services->log('google sign-in refused: ' . $refused->getMessage());
            return $c->respond(['error' => 'That Google sign-in could not be verified. Try again.'], 401);
        }
        try {
            [$account, $merged] = $this->accountForGoogle($c, $identity);
            if ($account === null) {
                return $c->respond(['error' => 'That Google account could not be signed in. Try again.'], 409);
            }
            return $this->welcome($c, $account, $merged);
        } catch (Throwable $error) {
            $this->services->log('google sign-in failed after verification: ' . $error::class . ': ' . $error->getMessage());
            return $c->respond(['error' => 'That Google sign-in could not be completed. Try again.'], 500);
        }
    }

    /** @return array{Account|null, int} */
    private function accountForGoogle(Ctx $c, GoogleIdentity $identity): array
    {
        $accounts = $this->services->accounts();
        $merged = 0;
        $account = $accounts->byIdentity('google', $identity->subject);
        if ($account !== null) {
            $merged = $this->bringGuestWork($c, $account);
            $accounts->touchIdentity('google', $identity->subject, $identity->email);
        } else {
            /*
             * An address opens somebody's existing account only when Google
             * says it has confirmed it. Otherwise anybody could claim one.
             */
            $holder = $identity->emailVerified && $identity->email !== null
                ? $accounts->byEmail($identity->email)
                : null;
            if ($holder?->isRegistered()) {
                $account = $accounts->linkIdentity($holder, 'google', $identity->subject, $identity->email);
                $merged = $account === null ? 0 : $this->bringGuestWork($c, $account);
            } else {
                $known = $this->services->visitor()->recognised($c);
                $account = $accounts->createForIdentity(
                    'google',
                    $identity->subject,
                    $identity->email,
                    $known['account'] ?? null,
                );
            }
            /* Two requests at once: the other one made it first. */
            $account ??= $accounts->byIdentity('google', $identity->subject);
        }
        if ($account !== null && $identity->emailVerified && !$account->emailVerified) {
            $accounts->markEmailVerified($account->key);
        }
        return [$account === null ? null : $accounts->byKey($account->key), $merged];
    }

    private function googleConfig(Ctx $c): ResponseInterface
    {
        $clientId = $this->services->googleClientId();
        return $c->respond(['clientId' => $clientId, 'configured' => $clientId !== null]);
    }

    private function sendVerification(Ctx $c): ResponseInterface
    {
        $account = $this->services->visitor()->account($c);
        $wait = $this->services->limits()->take('verification', $c->address(), 5, RateLimiter::HOUR);
        if ($account !== null && $wait === null) {
            $this->mailVerification($account);
        }
        /* One answer for everybody, so asking reveals nothing about an address. */
        return $c->respond(['message' => 'If that address needs confirming, a link is on its way to it.']);
    }

    private function verifyEmail(Ctx $c): ResponseInterface
    {
        $token = trim($c->text('token'));
        if ($token === '' || !$this->services->accounts()->completeVerification($token)) {
            return $c->respond(
                ['error' => 'That link is no longer valid. Ask for a new one from your account.'],
                400,
            );
        }
        return $c->respond(['verified' => true, 'message' => 'Your email address is confirmed.']);
    }

    private function forgotPassword(Ctx $c): ResponseInterface
    {
        $email = self::email($c);
        $wait = $this->services->limits()->take('reset', $c->address(), 5, RateLimiter::HOUR);
        $origin = $this->services->origins()->publicWeb();
        if ($wait === null && $origin !== null && str_contains($email, '@')) {
            $this->services->later(function () use ($email, $origin): void {
                if ($this->services->mailDomains()->undeliverable(self::domain($email))) {
                    return;
                }
                $started = $this->services->accounts()->startPasswordReset($email);
                if ($started !== null) {
                    $this->services->mailer()->send(Letters::reset($started['email'], $origin, $started['token']));
                }
            });
        }
        return $c->respond([
            'message' => 'If that address has an account, a link to set a new password is on its way. '
                . 'It works for one hour.',
        ]);
    }

    private function resetPassword(Ctx $c): ResponseInterface
    {
        $token = trim($c->text('token'));
        $password = $c->text('password');
        if (mb_strlen($password) < Passwords::MINIMUM) {
            return $c->respond([
                'error' => 'A password of at least ' . Passwords::MINIMUM . ' characters is required.',
                'field' => 'password',
            ], 400);
        }
        $account = $token === '' ? null : $this->services->accounts()->completePasswordReset($token, $password);
        if ($account === null) {
            return $c->respond([
                'error' => 'That link has expired or has already been used. '
                    . 'Ask for a new one and it will work for an hour.',
                'field' => 'token',
            ], 400);
        }
        $this->services->visitor()->begin($c, $account, null, false);
        return $c->respond($this->describe($account));
    }

    private function sessions(Ctx $c): ResponseInterface
    {
        $visitor = $this->services->visitor();
        $account = $visitor->registered($c);
        return $account === null
            ? self::signedOut($c)
            : $c->respond(['sessions' => $this->services->sessions()->list($account, $visitor->token($c))]);
    }

    private function endSession(Ctx $c): ResponseInterface
    {
        $visitor = $this->services->visitor();
        $account = $visitor->registered($c);
        if ($account === null) {
            return self::signedOut($c);
        }
        $wasThisOne = $this->services->sessions()->endById($account, $c->param('id'), $visitor->token($c));
        if ($wasThisOne === null) {
            return $c->respond(['error' => 'That session is already signed out.'], 404);
        }
        if ($wasThisOne) {
            $visitor->dropSession($c);
        }
        return $c->respond(['ok' => true]);
    }

    private function endOtherSessions(Ctx $c): ResponseInterface
    {
        $visitor = $this->services->visitor();
        $account = $visitor->registered($c);
        if ($account === null) {
            return self::signedOut($c);
        }
        $ended = $this->services->sessions()->endOthers($account, $visitor->token($c));
        return $c->respond(['ok' => true, 'revoked' => $ended]);
    }

    private function logout(Ctx $c): ResponseInterface
    {
        $visitor = $this->services->visitor();
        if ($this->services->sessions()->end($visitor->token($c))) {
            $visitor->dropInstallation($c);
        }
        $visitor->dropSession($c);
        return $c->respond(['ok' => true]);
    }

    private function forgetInstallation(Ctx $c): ResponseInterface
    {
        $visitor = $this->services->visitor();
        $sessions = $this->services->sessions();
        $known = $visitor->recognised($c);
        if ($known !== null) {
            $sessions->forget($known['installationId']);
        }
        $sessions->end($visitor->token($c));
        $visitor->dropInstallation($c);
        $visitor->dropSession($c);
        return $c->respond(['ok' => true]);
    }

    /** Somebody who wrote as a guest and then signed in keeps what they wrote. */
    private function bringGuestWork(Ctx $c, Account $account): int
    {
        $visitor = $this->services->visitor();
        $known = $visitor->recognised($c);
        if ($known === null || !$known['account']->isGuest() || $known['account']->key === $account->key) {
            return 0;
        }
        $merged = $this->services->guestMerge()->merge($known['account'], $account);
        $visitor->dropInstallation($c);
        return $merged;
    }

    private function welcome(Ctx $c, Account $account, int $merged): ResponseInterface
    {
        $visitor = $this->services->visitor();
        $keep = ($c->json()['keepSignedIn'] ?? null) === true;
        $installationId = $keep ? $visitor->remember($c, $account, Sessions::PERSISTENT) : null;
        $visitor->begin($c, $account, $installationId, $keep);
        return $c->respond([...$this->describe($account), ...($merged > 0 ? ['merged' => $merged] : [])]);
    }

    private function mailVerification(Account $account): void
    {
        $origin = $this->services->origins()->publicWeb();
        if ($origin === null || !$account->isRegistered() || $account->email === null || $account->emailVerified) {
            return;
        }
        $email = $account->email;
        $this->services->later(function () use ($account, $email, $origin): void {
            $token = $this->services->accounts()->startVerification($account);
            $this->services->mailer()->send(Letters::verification($email, $origin, $token));
        });
    }

    /** @return array<string, mixed> */
    private function describe(Account $account): array
    {
        $profile = $this->services->db()->one(
            'SELECT p.username, p.display_name, a.updated_at AS avatar_updated_at
               FROM profiles p LEFT JOIN profile_avatars a ON a.user_id = p.user_id
              WHERE p.user_id = ?',
            [$account->key],
        );
        $handle = $profile['username'] ?? null;
        $avatarAt = Time::iso($profile['avatar_updated_at'] ?? null);
        return [
            'id' => $account->id,
            'accountType' => $account->type,
            'email' => $account->email,
            'guestName' => $account->guestName,
            'emailVerified' => $account->emailVerified,
            'displayName' => $profile['display_name'] ?? null,
            'handle' => $handle,
            'avatarUrl' => $handle !== null && $avatarAt !== null
                ? '/api/profiles/' . rawurlencode($handle) . '/avatar?v=' . rawurlencode($avatarAt)
                : null,
        ];
    }

    private function reflectionsOwnedBy(Account $account): int
    {
        return (int) $this->services->db()->value(
            'SELECT COUNT(*) FROM conversations WHERE user_id = ?',
            [$account->key],
        );
    }

    private static function signedOut(Ctx $c): ResponseInterface
    {
        return $c->respond(['error' => 'Unauthenticated.'], 401);
    }

    private static function email(Ctx $c): string
    {
        return mb_strtolower(trim(mb_scrub($c->text('email'))));
    }

    private static function domain(string $email): string
    {
        $at = strrpos($email, '@');
        return $at === false ? $email : substr($email, $at + 1);
    }
}
