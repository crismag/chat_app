<?php

declare(strict_types=1);

namespace Chat\Auth;

use Chat\Cache;

/**
 * Whether a domain takes mail at all. Only a definite "no" counts: when DNS
 * cannot answer, the message is sent as usual.
 */
final class MailDomains
{
    private const CACHE_MS = 6 * 3_600_000;

    /** @param (callable(string, int): (list<array<string, mixed>>|false))|null $lookup */
    public function __construct(private readonly Cache $cache, private readonly mixed $lookup = null)
    {
    }

    public function undeliverable(string $domain): bool
    {
        $name = 'mail-domain:' . substr($domain, 0, 170);
        $known = $this->cache->get($name);
        if ($known !== null) {
            return $known === 'no';
        }
        $mx = $this->records($domain, DNS_MX);
        $address = $mx === [] ? $this->records($domain, DNS_A | DNS_AAAA) : null;
        if ($mx === false || $address === false) {
            return false;
        }
        $undeliverable = $mx === [] && $address === [];
        $this->cache->put($name, $undeliverable ? 'no' : 'yes', self::CACHE_MS);
        return $undeliverable;
    }

    /** @return list<array<string, mixed>>|false */
    private function records(string $domain, int $type): array|false
    {
        return $this->lookup === null ? @dns_get_record($domain, $type) : ($this->lookup)($domain, $type);
    }
}
