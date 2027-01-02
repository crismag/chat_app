<?php

declare(strict_types=1);

namespace Chat\Tags;

use Chat\Http\Ctx;
use Chat\Http\Router;
use Chat\Services;
use Psr\Http\Message\ResponseInterface;

final class TagRoutes
{
    public static function register(Router $routes, Services $services): void
    {
        $routes->get('/api/tags/suggest', static function (Ctx $c) use ($services): ResponseInterface {
            $query = Hashtags::canonical($c->query('q') ?? '');
            if ($query === '') {
                return $c->respond(['suggestions' => []]);
            }
            $asked = $c->query('limit');
            $limit = is_numeric($asked) && $asked >= 1
                ? (int) min((float) $asked, TagRegistry::MOST_SUGGESTIONS)
                : TagRegistry::MOST_SUGGESTIONS;
            $visitor = $services->visitor()->account($c);
            return $c->respond(['suggestions' => $services->tags()->suggest($visitor, $query, $limit)]);
        });
    }
}
