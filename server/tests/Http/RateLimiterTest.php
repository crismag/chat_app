<?php

declare(strict_types=1);

namespace Chat\Tests\Http;

use Chat\Http\RateLimiter;
use Chat\Tests\ApiTestCase;

final class RateLimiterTest extends ApiTestCase
{
    public function testTheWindowSlidesRatherThanResetting(): void
    {
        $now = 1_000_000;
        $limiter = new RateLimiter($this->db, static function () use (&$now): int {
            return $now;
        });
        $who = bin2hex(random_bytes(8));

        self::assertNull($limiter->take('test', $who, 2));
        $now += 30_000;
        self::assertNull($limiter->take('test', $who, 2));
        $now += 10_000;
        self::assertSame(20, $limiter->take('test', $who, 2));
        $now += 20_000;
        self::assertNull($limiter->take('test', $who, 2), 'The first attempt has left the window.');
        self::assertSame(30, $limiter->take('test', $who, 2), 'The second has not.');
    }

    public function testPeopleAndActionsAreCountedApart(): void
    {
        $limiter = new RateLimiter($this->db);
        [$one, $two] = [bin2hex(random_bytes(8)), bin2hex(random_bytes(8))];
        self::assertNull($limiter->take('a', $one, 1));
        self::assertNotNull($limiter->take('a', $one, 1));
        self::assertNull($limiter->take('b', $one, 1));
        self::assertNull($limiter->take('a', $two, 1));
    }

    public function testNoAddressIsStored(): void
    {
        $email = $this->email();
        (new RateLimiter($this->db))->take('login-email', $email, 5);
        self::assertSame(0, (int) $this->db->value('SELECT COUNT(*) FROM rate_limits WHERE bucket LIKE ?', ["%{$email}%"]));
    }
}
