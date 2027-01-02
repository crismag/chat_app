<?php

declare(strict_types=1);

namespace Chat\Tests\Auth;

use Chat\Auth\GoogleRefused;
use Chat\Auth\GoogleTokens;
use Chat\Cache;
use Chat\Tests\ApiTestCase;
use Firebase\JWT\JWT;
use OpenSSLAsymmetricKey;

final class GoogleTokensTest extends ApiTestCase
{
    private OpenSSLAsymmetricKey $key;
    private string $keyId;
    private int $fetched = 0;
    private GoogleTokens $tokens;

    protected function setUp(): void
    {
        parent::setUp();
        $key = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
        self::assertNotFalse($key);
        $this->key = $key;
        $this->keyId = bin2hex(random_bytes(6));
        $rsa = openssl_pkey_get_details($key)['rsa'] ?? [];
        $published = json_encode(['keys' => [[
            'kid' => $this->keyId, 'kty' => 'RSA', 'alg' => 'RS256', 'use' => 'sig',
            'n' => JWT::urlsafeB64Encode($rsa['n']), 'e' => JWT::urlsafeB64Encode($rsa['e']),
        ]]], JSON_THROW_ON_ERROR);
        $this->tokens = new GoogleTokens('client.example', new Cache($this->db), function () use ($published): string {
            $this->fetched++;
            return $published;
        });
    }

    /** @param array<string, mixed> $claims */
    private function token(array $claims = []): string
    {
        return JWT::encode([
            'iss' => 'https://accounts.google.com', 'aud' => 'client.example', 'sub' => '12345',
            'email' => 'Person@Example.test', 'email_verified' => true,
            'iat' => time(), 'exp' => time() + 600, ...$claims,
        ], $this->key, 'RS256', $this->keyId);
    }

    public function testATokenGoogleSignedForThisAppIsAccepted(): void
    {
        $identity = $this->tokens->verify($this->token());
        self::assertSame(['12345', 'person@example.test', true], [$identity->subject, $identity->email, $identity->emailVerified]);
        $this->tokens->verify($this->token());
        self::assertSame(1, $this->fetched, 'The keys are kept between sign-ins.');
        self::assertFalse($this->tokens->verify($this->token(['email_verified' => 'true']))->emailVerified);
    }

    public function testEverythingElseIsRefused(): void
    {
        $other = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
        self::assertNotFalse($other);
        $claims = ['iss' => 'accounts.google.com', 'aud' => 'client.example', 'sub' => '1', 'exp' => time() + 600];
        $bad = [
            'another app' => $this->token(['aud' => 'someone.else']),
            'another issuer' => $this->token(['iss' => 'https://evil.example.test']),
            'expired' => $this->token(['exp' => time() - 1]),
            'nobody' => $this->token(['sub' => ' ']),
            'another signer' => JWT::encode($claims, $other, 'RS256', $this->keyId),
            'an unknown key' => JWT::encode($claims, $other, 'RS256', 'unknown'),
            'a shared secret' => JWT::encode($claims, str_repeat('k', 64), 'HS256', $this->keyId),
            'unsigned' => JWT::urlsafeB64Encode('{"alg":"none","kid":"' . $this->keyId . '"}') . '.'
                . JWT::urlsafeB64Encode((string) json_encode($claims)) . '.',
            'nothing' => '',
            'noise' => 'a.b.c',
        ];
        foreach ($bad as $why => $token) {
            try {
                $this->tokens->verify($token);
                self::fail("Accepted a token from {$why}.");
            } catch (GoogleRefused) {
                $this->addToAssertionCount(1);
            }
        }
    }
}
