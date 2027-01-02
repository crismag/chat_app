<?php

declare(strict_types=1);

namespace Chat\Auth;

use Chat\Cache;
use Firebase\JWT\JWK;
use Firebase\JWT\JWT;
use Throwable;

/**
 * Checks a Google sign-in token against Google's published keys: signed by
 * Google, issued by Google, made for this application, and not expired.
 */
final class GoogleTokens implements GoogleVerifier
{
    private const KEYS_URL = 'https://www.googleapis.com/oauth2/v3/certs';
    private const CACHE_NAME = 'google-keys';
    private const CACHE_MS = 3_600_000;
    private const ISSUERS = ['accounts.google.com', 'https://accounts.google.com'];

    /** @param (callable(): string)|null $fetchKeys */
    public function __construct(
        private readonly string $clientId,
        private readonly Cache $cache,
        private readonly mixed $fetchKeys = null,
    ) {
    }

    public function verify(string $credential): GoogleIdentity
    {
        $parts = explode('.', $credential);
        $header = json_decode(JWT::urlsafeB64Decode($parts[0]), true);
        $keyId = is_array($header) ? ($header['kid'] ?? null) : null;
        if (count($parts) !== 3 || !is_string($keyId)) {
            throw new GoogleRefused('malformed');
        }
        /* Forgives a clock that is a little behind Google's; expiry is checked exactly below. */
        JWT::$leeway = 60;
        try {
            $claims = (array) JWT::decode($credential, JWK::parseKeySet($this->keys($keyId), 'RS256'));
        } catch (GoogleRefused $refused) {
            throw $refused;
        } catch (Throwable $error) {
            throw new GoogleRefused('not verifiable: ' . $error::class, 0, $error);
        }

        $audience = is_array($claims['aud'] ?? null) ? $claims['aud'] : [$claims['aud'] ?? null];
        if (!in_array($this->clientId, $audience, true)) {
            throw new GoogleRefused('wrong audience');
        }
        if (!in_array($claims['iss'] ?? null, self::ISSUERS, true)) {
            throw new GoogleRefused('wrong issuer');
        }
        if (!is_numeric($claims['exp'] ?? null) || (int) $claims['exp'] <= time()) {
            throw new GoogleRefused('expired');
        }
        $subject = is_string($claims['sub'] ?? null) ? trim($claims['sub']) : '';
        if ($subject === '') {
            throw new GoogleRefused('no subject');
        }
        $email = is_string($claims['email'] ?? null) ? mb_strtolower(trim($claims['email'])) : '';
        return new GoogleIdentity($subject, $email === '' ? null : $email, ($claims['email_verified'] ?? null) === true);
    }

    /**
     * Google changes its keys every so often. A token signed with one not yet
     * seen here is the sign to ask again.
     *
     * @return array<mixed>
     */
    private function keys(string $keyId): array
    {
        $cached = json_decode($this->cache->get(self::CACHE_NAME) ?? '', true);
        if (is_array($cached) && in_array($keyId, array_column($cached['keys'] ?? [], 'kid'), true)) {
            return $cached;
        }
        $body = $this->fetchKeys === null ? self::download() : ($this->fetchKeys)();
        $keys = json_decode($body, true);
        if (!is_array($keys) || !is_array($keys['keys'] ?? null)) {
            throw new GoogleRefused('keys unavailable');
        }
        $this->cache->put(self::CACHE_NAME, $body, self::CACHE_MS);
        return $keys;
    }

    private static function download(): string
    {
        $curl = curl_init(self::KEYS_URL);
        if ($curl === false) {
            return '';
        }
        curl_setopt_array($curl, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_TIMEOUT => 10,
            CURLOPT_FAILONERROR => true,
        ]);
        $body = curl_exec($curl);
        return is_string($body) ? $body : '';
    }
}
