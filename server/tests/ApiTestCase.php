<?php

declare(strict_types=1);

namespace Chat\Tests;

use Chat\Auth\GoogleIdentity;
use Chat\Auth\GoogleRefused;
use Chat\Auth\GoogleVerifier;
use Chat\Database;
use Chat\Env;
use Chat\Ids;
use Chat\Services;
use PHPUnit\Framework\TestCase;

abstract class ApiTestCase extends TestCase
{
    protected const PASSWORD = 'secret12';

    protected Outbox $outbox;
    protected Services $services;
    protected Database $db;
    /** @var list<string> */
    protected array $log = [];
    /** @var array<string, GoogleIdentity> Credentials the stand-in for Google accepts. */
    protected array $google = [];
    /** @var (callable(string, int): (list<array<string, mixed>>|false)) */
    protected $dns;
    /** @var array<string, array{int, string}> What the stand-in for the Bible provider answers, by path. */
    protected array $bible = [];
    /** @var list<string> Every address it was asked for. */
    protected array $asked = [];

    protected function setUp(): void
    {
        $this->outbox = new Outbox();
        $this->dns = static fn (string $domain, int $type): array => [['type' => 'MX']];
        $this->configure([]);
        $this->db = $this->services->db();
    }

    /** @param array<string, string> $settings */
    protected function configure(array $settings): void
    {
        $identities = &$this->google;
        $this->services = new Services(
            new Env(['CHAT_PUBLIC_WEB_ORIGIN' => 'https://web.example.test', ...$settings]),
            static fn (): Database => TestDatabase::connection(),
            $this->outbox,
            new class ($identities) implements GoogleVerifier {
                /** @param array<string, GoogleIdentity> $identities */
                public function __construct(private array &$identities)
                {
                }

                public function verify(string $credential): GoogleIdentity
                {
                    return $this->identities[$credential] ?? throw new GoogleRefused('unknown');
                }
            },
            fn (string $domain, int $type): array|false => ($this->dns)($domain, $type),
            function (string $line): void {
                $this->log[] = $line;
            },
            null,
            fn (array $urls): array => array_map(function (string $url): array {
                $path = rawurldecode(str_replace('https://bible.example.test', '', $url));
                $this->asked[] = $path;
                [$status, $body] = $this->bible[$path] ?? [404, '{}'];
                return ['status' => $status, 'body' => $body, 'timedOut' => false];
            }, $urls),
        );
    }

    protected function browser(): Browser
    {
        return new Browser($this->services);
    }

    protected function email(string $name = 'person'): string
    {
        return $name . '-' . bin2hex(random_bytes(6)) . '@example.test';
    }

    /** @return array{Browser, string, string} The browser, the address and the account id. */
    protected function registered(): array
    {
        $browser = $this->browser();
        $email = $this->email();
        $reply = $browser->post('/api/auth/register', ['email' => $email, 'password' => self::PASSWORD]);
        self::assertSame(201, $reply->status, $reply->raw);
        return [$browser, $email, $reply->json['id']];
    }

    /** @return array{Browser, string} */
    protected function guest(): array
    {
        $browser = $this->browser();
        $reply = $browser->post('/api/auth/guest');
        self::assertSame(201, $reply->status, $reply->raw);
        return [$browser, $reply->json['id']];
    }

    protected function login(Browser $browser, string $email, string $password = self::PASSWORD, bool $keep = false): Reply
    {
        return $browser->post('/api/auth/login', ['email' => $email, 'password' => $password, 'keepSignedIn' => $keep]);
    }

    protected function keyOf(string $id): int
    {
        return (int) $this->db->value('SELECT id FROM users WHERE public_uuid = ?', [$id]);
    }

    protected function writeReflection(string $accountId): string
    {
        $id = Ids::uuid();
        $this->db->run(
            "INSERT INTO conversations (public_uuid, user_id, title) VALUES (?, ?, 'A reflection')",
            [$id, $this->keyOf($accountId)],
        );
        return $id;
    }
}
