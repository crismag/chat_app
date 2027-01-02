<?php

declare(strict_types=1);

namespace Chat\Auth;

/**
 * Email providers that cannot be used to register. Deny-based, so a deployment
 * without the lists, or with unreadable ones, turns nobody away.
 */
final class DomainLists
{
    public function __construct(private readonly ?string $directory)
    {
    }

    /** The local allow list wins, because the public registry makes mistakes. */
    public function refuses(string $domain): bool
    {
        $domain = self::normalise($domain);
        if ($domain === '' || $this->has('allowlist.txt', $domain)) {
            return false;
        }
        return $this->has('blocklist.txt', $domain) || $this->has('disposable-domains.txt', $domain);
    }

    private function has(string $name, string $domain): bool
    {
        $path = "{$this->directory}/{$name}";
        if ($this->directory === null || !is_readable($path)) {
            return false;
        }
        foreach (file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [] as $line) {
            if (self::normalise(explode('#', $line, 2)[0]) === $domain) {
                return true;
            }
        }
        return false;
    }

    private static function normalise(string $raw): string
    {
        $domain = rtrim(strtolower(trim($raw)), '.');
        if (preg_match('/[^\x00-\x7f]/', $domain)) {
            $ascii = idn_to_ascii($domain, IDNA_NONTRANSITIONAL_TO_ASCII, INTL_IDNA_VARIANT_UTS46);
            return $ascii === false ? '' : $ascii;
        }
        return $domain;
    }
}
