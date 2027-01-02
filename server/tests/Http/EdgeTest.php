<?php

declare(strict_types=1);

namespace Chat\Tests\Http;

use Chat\Database;
use Chat\Env;
use Chat\Services;
use Chat\Tests\ApiTestCase;
use Chat\Tests\Browser;
use RuntimeException;

final class EdgeTest extends ApiTestCase
{
    private function withoutDatabase(): Browser
    {
        return new Browser(new Services(
            new Env([]),
            static fn (): Database => throw new RuntimeException('secret database detail'),
            log: function (string $line): void {
                $this->log[] = $line;
            },
        ));
    }

    public function testLivenessNeedsNothingButPhp(): void
    {
        $reply = $this->withoutDatabase()->get('/api/health');
        self::assertSame(200, $reply->status);
        self::assertSame(['status', 'service', 'timestamp'], array_keys($reply->json));
        self::assertSame('ok', $reply->json['status']);
        self::assertMatchesRegularExpression('/^\d{4}-\d\d-\d\dT\d\d:\d\d:\d\d\.\d{3}Z$/', $reply->json['timestamp']);
    }

    public function testReadinessFollowsTheDatabase(): void
    {
        $up = $this->browser()->get('/api/health/ready');
        self::assertSame(200, $up->status);
        self::assertSame(['content' => 'ok', 'accounts' => 'ok'], $up->json['checks']);

        $down = $this->withoutDatabase()->get('/api/health/ready');
        self::assertSame(503, $down->status);
        self::assertSame('unavailable', $down->json['status']);
        self::assertStringNotContainsString('secret', $down->raw);
    }

    public function testAFailureAnswersJsonAndTellsTheReaderNothingAboutTheDatabase(): void
    {
        $reply = $this->withoutDatabase()->get('/api/auth/me?private=1', ['X-Request-Id' => 'abc-1']);
        self::assertSame(500, $reply->status);
        self::assertSame([
            'error' => 'Something went wrong on our side. Please try again.',
            'requestId' => 'abc-1',
        ], $reply->json);
        self::assertStringContainsString('[abc-1] GET /api/auth/me failed', $this->log[0]);
        self::assertStringNotContainsString('private=1', $this->log[0]);
    }

    public function testEveryAnswerCarriesASafeRequestId(): void
    {
        self::assertMatchesRegularExpression('/^[0-9a-f-]{36}$/', $this->browser()->get('/api/health')->header('X-Request-Id'));
        $given = $this->browser()->get('/api/nowhere', ['X-Request-Id' => 'a b<script>' . str_repeat('x', 100)]);
        self::assertSame(404, $given->status);
        self::assertSame(substr('abscript' . str_repeat('x', 100), 0, 64), $given->header('X-Request-Id'));
    }

    public function testOnlyKnownPagesMayReadAnswersWithCookies(): void
    {
        $this->configure(['CHAT_WEB_ORIGINS' => 'https://web.example.test, https://other.example.test']);
        $known = $this->browser()->get('/api/auth/me', ['Origin' => 'https://other.example.test']);
        self::assertSame(401, $known->status);
        self::assertSame('https://other.example.test', $known->header('Access-Control-Allow-Origin'));
        self::assertSame('true', $known->header('Access-Control-Allow-Credentials'));

        $stranger = $this->browser()->get('/api/auth/me', ['Origin' => 'https://evil.example.test']);
        self::assertSame('', $stranger->header('Access-Control-Allow-Origin'));
        self::assertSame('Origin', $stranger->header('Vary'));
    }

    public function testThePreflightIsAnsweredForAnyRoute(): void
    {
        $reply = $this->browser()->send('OPTIONS', '/api/auth/sessions/1', null, [
            'Origin' => 'http://localhost:5173',
            'Access-Control-Request-Method' => 'DELETE',
            'Access-Control-Request-Headers' => 'content-type',
        ]);
        self::assertSame(204, $reply->status);
        self::assertSame('http://localhost:5173', $reply->header('Access-Control-Allow-Origin'));
        self::assertStringContainsString('DELETE', $reply->header('Access-Control-Allow-Methods'));
        self::assertSame('content-type', $reply->header('Access-Control-Allow-Headers'));
    }

    public function testAForwardingHeaderOnlyCountsFromThisMachine(): void
    {
        $claims = ['X-Forwarded-For' => '203.0.113.9'];
        $direct = $this->browser();
        $local = $this->browser();
        $local->address = '127.0.0.1';
        for ($i = 0; $i < 10; $i++) {
            $direct->cookies = [];
            self::assertSame(201, $direct->post('/api/auth/guest', null, ['X-Forwarded-For' => "203.0.113.{$i}"])->status);
        }
        $direct->cookies = [];
        self::assertSame(429, $direct->post('/api/auth/guest', null, $claims)->status);
        self::assertSame(201, $local->post('/api/auth/guest', null, $claims)->status);
    }
}
