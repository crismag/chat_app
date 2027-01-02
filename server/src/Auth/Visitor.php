<?php

declare(strict_types=1);

namespace Chat\Auth;

use Chat\Env;
use Chat\Http\Ctx;
use Chat\Http\Origins;

/** Who is making this request, and the cookies that say so next time. */
final class Visitor
{
    private const SESSION = 'chat_session';
    private const INSTALLATION = 'chat_install';
    private const INSTALLATION_TTL_SECONDS = 400 * 86_400;
    private const BROWSERS = ['Firefox', 'Edge', 'Opera', 'Chromium', 'Chrome', 'Safari'];

    public function __construct(private readonly Sessions $sessions, private readonly Env $env)
    {
    }

    /** Somebody with a live session. */
    public function current(Ctx $c): ?Account
    {
        return $this->sessions->accountFor($this->token($c));
    }

    public function registered(Ctx $c): ?Account
    {
        $account = $this->current($c);
        return $account?->isRegistered() ? $account : null;
    }

    /** The same, or somebody this browser remembers, who gets a fresh session. */
    public function account(Ctx $c): ?Account
    {
        $account = $this->current($c);
        if ($account !== null) {
            return $account;
        }
        $known = $this->recognised($c);
        if ($known === null) {
            return null;
        }
        $this->begin($c, $known['account'], $known['installationId'], true);
        return $known['account'];
    }

    /** @return array{account: Account, installationId: string}|null */
    public function recognised(Ctx $c): ?array
    {
        return $this->sessions->recognise($c->cookie(self::INSTALLATION) ?? '');
    }

    public function token(Ctx $c): string
    {
        return $c->cookie(self::SESSION) ?? '';
    }

    public function begin(Ctx $c, Account $account, ?string $installationId, bool $persistent): void
    {
        $token = $this->sessions->start($account, $installationId, match (true) {
            $account->isGuest() => Sessions::GUEST,
            $persistent => Sessions::PERSISTENT,
            default => Sessions::TEMPORARY,
        });
        $c->setCookie(self::SESSION, $token, [
            ...$this->cookieOptions($c),
            'maxAge' => $persistent ? Sessions::TTL_SECONDS : null,
        ]);
    }

    /** Remembers this browser, and returns its id. */
    public function remember(Ctx $c, Account $account, string $type): string
    {
        $platform = trim(str_replace('"', '', $c->header('Sec-CH-UA-Platform') ?? ''));
        $brands = $c->header('Sec-CH-UA') ?? '';
        $known = array_filter(self::BROWSERS, static fn (string $name): bool => str_contains($brands, $name));
        $made = $this->sessions->remember($account, [
            'platform' => 'WEB',
            'deviceClass' => self::deviceClass($c),
            'browserFamily' => array_values($known)[0] ?? null,
            'osFamily' => $platform === '' ? null : mb_substr(mb_scrub($platform), 0, 32),
        ], $type);
        $c->setCookie(self::INSTALLATION, $made['credential'], [
            ...$this->cookieOptions($c),
            'maxAge' => self::INSTALLATION_TTL_SECONDS,
        ]);
        return $made['installationId'];
    }

    public function dropSession(Ctx $c): void
    {
        $c->setCookie(self::SESSION, '', [...$this->cookieOptions($c), 'maxAge' => 0]);
    }

    public function dropInstallation(Ctx $c): void
    {
        $c->setCookie(self::INSTALLATION, '', [...$this->cookieOptions($c), 'maxAge' => 0]);
    }

    /** Three buckets wide on purpose: anything finer would be a fingerprint. */
    public static function deviceClass(Ctx $c): string
    {
        return match ($c->header('Sec-CH-UA-Mobile')) {
            '?1' => 'MOBILE',
            '?0' => 'DESKTOP',
            default => 'UNKNOWN',
        };
    }

    /** @return array{sameSite: string, secure: bool} */
    private function cookieOptions(Ctx $c): array
    {
        $native = Origins::isNative($c->header('Origin'));
        return ['sameSite' => $native ? 'None' : 'Lax', 'secure' => $native || $this->env->isProduction()];
    }
}
