<?php

declare(strict_types=1);

namespace Chat\Http;

use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Slim\App;

/** Routes whose handlers take a Ctx and return its answer. */
final class Router
{
    /** @param App<\Psr\Container\ContainerInterface|null> $app */
    public function __construct(private readonly App $app)
    {
    }

    /** @param callable(Ctx): ResponseInterface $handler */
    public function on(string $method, string $pattern, callable $handler): void
    {
        $this->app->map(
            [$method],
            $pattern,
            /** @param array<string, string> $args */
            static function (ServerRequestInterface $request, ResponseInterface $_, array $args) use ($handler) {
                $c = new Ctx($request, $args);
                return $c->finish($handler($c));
            },
        );
    }

    /** @param callable(Ctx): ResponseInterface $handler */
    public function get(string $pattern, callable $handler): void
    {
        $this->on('GET', $pattern, $handler);
    }

    /** @param callable(Ctx): ResponseInterface $handler */
    public function post(string $pattern, callable $handler): void
    {
        $this->on('POST', $pattern, $handler);
    }

    /** @param callable(Ctx): ResponseInterface $handler */
    public function delete(string $pattern, callable $handler): void
    {
        $this->on('DELETE', $pattern, $handler);
    }

    /** @param callable(Ctx): ResponseInterface $handler */
    public function put(string $pattern, callable $handler): void
    {
        $this->on('PUT', $pattern, $handler);
    }

    /** @param callable(Ctx): ResponseInterface $handler */
    public function patch(string $pattern, callable $handler): void
    {
        $this->on('PATCH', $pattern, $handler);
    }
}
