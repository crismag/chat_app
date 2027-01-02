<?php

declare(strict_types=1);

namespace Chat\Http;

use Chat\Env;

/** Which pages may call the API with cookies, and where links in mail point. */
final class Origins
{
    private const NATIVE = [
        'https://localhost',
        'http://localhost',
        'capacitor://localhost',
        'ionic://localhost',
    ];
    private const DEFAULTS = ['http://localhost:5173', 'http://127.0.0.1:5173', ...self::NATIVE];

    public function __construct(private readonly Env $env)
    {
    }

    public function allows(string $origin): bool
    {
        return in_array($origin, [...self::DEFAULTS, ...$this->configured()], true);
    }

    /** The packaged phone app, whose pages are never on the API's own site. */
    public static function isNative(?string $origin): bool
    {
        return $origin !== null && in_array($origin, self::NATIVE, true);
    }

    /**
     * Never taken from a request: an Origin header is whatever the caller
     * says, and this address goes into mail sent to somebody else.
     */
    public function publicWeb(): ?string
    {
        $dedicated = $this->env->get('CHAT_PUBLIC_WEB_ORIGIN');
        if ($dedicated !== null) {
            return rtrim($dedicated, '/');
        }
        foreach ($this->configured() as $origin) {
            $host = parse_url($origin, PHP_URL_HOST);
            if (is_string($host) && !in_array($host, ['localhost', '127.0.0.1'], true)) {
                return rtrim($origin, '/');
            }
        }
        if ($this->env->isProduction()) {
            return null;
        }
        return rtrim($this->configured()[0] ?? self::DEFAULTS[0], '/');
    }

    /** @return list<string> */
    private function configured(): array
    {
        $origins = array_map(trim(...), explode(',', $this->env->get('CHAT_WEB_ORIGINS') ?? ''));
        return array_values(array_filter($origins, static fn (string $origin): bool => $origin !== ''));
    }
}
