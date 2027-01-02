<?php

declare(strict_types=1);

namespace Chat\Http;

use Chat\Services;
use Chat\Time;
use Throwable;

final class HealthRoutes
{
    public static function register(Router $routes, Services $services): void
    {
        /* Is PHP answering? Nothing else is asked, so nothing else can fail it. */
        $routes->get('/api/health', static fn (Ctx $c) => $c->respond([
            'status' => 'ok',
            'service' => 'chat-api',
            'timestamp' => Time::now(),
        ]));

        /* Can it do its job? Content and accounts share one database now. */
        $routes->get('/api/health/ready', static function (Ctx $c) use ($services) {
            try {
                $services->db()->value('SELECT 1');
                $ready = true;
            } catch (Throwable $error) {
                $services->log('not ready: ' . $error::class . ': ' . $error->getMessage());
                $ready = false;
            }
            $state = $ready ? 'ok' : 'unavailable';
            return $c->respond([
                'status' => $ready ? 'ready' : 'unavailable',
                'service' => 'chat-api',
                'checks' => ['content' => $state, 'accounts' => $state],
                'timestamp' => Time::now(),
            ], $ready ? 200 : 503);
        });
    }
}
