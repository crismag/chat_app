<?php

declare(strict_types=1);

namespace Chat\Http;

use Chat\Ids;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;
use Slim\Exception\HttpMethodNotAllowedException;
use Slim\Exception\HttpNotFoundException;
use Slim\Psr7\Response;
use Throwable;

/**
 * What every answer gets, whatever happened inside: an id that ties it to the
 * log, permission for the web app to read it, and JSON rather than a stack
 * trace when something failed.
 */
final class Edge implements MiddlewareInterface
{
    /** @param callable(string): void $log */
    public function __construct(private readonly Origins $origins, private readonly mixed $log)
    {
    }

    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        $id = self::requestId($request->getHeaderLine('X-Request-Id'));
        $response = $request->getMethod() === 'OPTIONS'
            ? $this->preflight($request)
            : $this->answer($request, $handler, $id);

        $origin = $request->getHeaderLine('Origin');
        if ($origin !== '' && $this->origins->allows($origin)) {
            $response = $response
                ->withHeader('Access-Control-Allow-Origin', $origin)
                ->withHeader('Access-Control-Allow-Credentials', 'true');
        }
        if (!$response->hasHeader('Cache-Control')) {
            $response = $response->withHeader('Cache-Control', 'no-store');
        }
        return $response
            ->withAddedHeader('Vary', 'Origin')
            ->withHeader('X-Content-Type-Options', 'nosniff')
            ->withHeader('X-Request-Id', $id);
    }

    public static function requestId(string $supplied): string
    {
        $cleaned = (string) preg_replace('/[^A-Za-z0-9._-]/', '', $supplied);
        return $cleaned !== '' ? substr($cleaned, 0, 64) : Ids::uuid();
    }

    private function preflight(ServerRequestInterface $request): ResponseInterface
    {
        $response = (new Response(204))
            ->withHeader('Access-Control-Allow-Methods', 'GET,HEAD,POST,PUT,PATCH,DELETE,OPTIONS');
        $wanted = $request->getHeaderLine('Access-Control-Request-Headers');
        return $wanted === ''
            ? $response
            : $response
                ->withHeader('Access-Control-Allow-Headers', $wanted)
                ->withAddedHeader('Vary', 'Access-Control-Request-Headers');
    }

    private function answer(
        ServerRequestInterface $request,
        RequestHandlerInterface $handler,
        string $id,
    ): ResponseInterface {
        $c = new Ctx($request);
        try {
            return $handler->handle($request);
        } catch (HttpNotFoundException | HttpMethodNotAllowedException) {
            return $c->respond(['error' => 'Not found.'], 404);
        } catch (Throwable $error) {
            ($this->log)(sprintf(
                '[%s] %s %s failed: %s: %s (%s:%d)',
                $id,
                $request->getMethod(),
                $request->getUri()->getPath(),
                $error::class,
                $error->getMessage(),
                basename($error->getFile()),
                $error->getLine(),
            ));
            return $c->respond(
                ['error' => 'Something went wrong on our side. Please try again.', 'requestId' => $id],
                500,
            );
        }
    }
}
