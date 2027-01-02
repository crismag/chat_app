<?php

declare(strict_types=1);

namespace Chat\Http;

use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Slim\Psr7\Response;

/** One request and the answer being built for it. */
final class Ctx
{
    /** @var array<string, string> */
    private array $headers = [];
    /** @var array<string, string> The last word on each cookie, by name. */
    private array $cookies = [];
    /** @var array<mixed>|null */
    private ?array $body = null;

    /** @param array<string, string> $params */
    public function __construct(
        public readonly ServerRequestInterface $request,
        private readonly array $params = [],
    ) {
    }

    public function param(string $name): string
    {
        return rawurldecode($this->params[$name] ?? '');
    }

    public function query(string $name): ?string
    {
        $value = $this->request->getQueryParams()[$name] ?? null;
        return is_string($value) ? $value : null;
    }

    public function header(string $name): ?string
    {
        return $this->request->hasHeader($name) ? $this->request->getHeaderLine($name) : null;
    }

    /**
     * The JSON body. Anything that is not a JSON object or list reads as empty.
     *
     * @return array<mixed>
     */
    public function json(): array
    {
        if ($this->body === null) {
            $decoded = json_decode((string) $this->request->getBody(), true);
            $this->body = is_array($decoded) ? $decoded : [];
        }
        return $this->body;
    }

    /** A text field of the body, or an empty string when it is not text. */
    public function text(string $field): string
    {
        $value = $this->json()[$field] ?? null;
        return is_string($value) ? $value : '';
    }

    public function cookie(string $name): ?string
    {
        foreach (explode(';', $this->request->getHeaderLine('Cookie')) as $pair) {
            [$key, $value] = array_pad(explode('=', trim($pair), 2), 2, '');
            if ($key === $name) {
                return rawurldecode(trim($value, '"'));
            }
        }
        return null;
    }

    /** @param array{maxAge?: int|null, sameSite: string, secure: bool} $options */
    public function setCookie(string $name, string $value, array $options): void
    {
        $line = $name . '=' . rawurlencode($value);
        if (isset($options['maxAge'])) {
            $line .= '; Max-Age=' . $options['maxAge'];
        }
        $line .= '; Path=/; HttpOnly';
        if ($options['secure']) {
            $line .= '; Secure';
        }
        $this->cookies[$name] = $line . '; SameSite=' . $options['sameSite'];
    }

    public function setHeader(string $name, string $value): void
    {
        $this->headers[$name] = $value;
    }

    public function respond(mixed $data, int $status = 200): ResponseInterface
    {
        $response = new Response($status);
        $response->getBody()->write(json_encode(
            $data,
            JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_LINE_TERMINATORS
                | JSON_INVALID_UTF8_SUBSTITUTE,
        ));
        return $response->withHeader('Content-Type', 'application/json');
    }

    /** The refusal that offers a guest account or a sign-in, and then retries. */
    public function accountRequired(string $creationSource): ResponseInterface
    {
        return $this->respond([
            'error' => 'Saving this needs an account — continue as a guest, or sign in.',
            'needsAccount' => true,
            'creationSource' => $creationSource,
        ], 401);
    }

    /** A file to save rather than to show. */
    public function download(string $contents, string $type, string $name): ResponseInterface
    {
        $response = new Response(200);
        $response->getBody()->write($contents);
        return $response
            ->withHeader('Content-Type', "{$type}; charset=utf-8")
            ->withHeader('Content-Disposition', "attachment; filename=\"{$name}\"");
    }

    public function nothing(): ResponseInterface
    {
        return new Response(204);
    }

    public function tooMany(int $retryAfterSeconds, string $message): ResponseInterface
    {
        $this->setHeader('Retry-After', (string) $retryAfterSeconds);
        return $this->respond(['error' => $message], 429);
    }

    public function finish(ResponseInterface $response): ResponseInterface
    {
        foreach ($this->headers as $name => $value) {
            $response = $response->withHeader($name, $value);
        }
        foreach ($this->cookies as $line) {
            $response = $response->withAddedHeader('Set-Cookie', $line);
        }
        return $response;
    }

    /**
     * Who is calling, for counting attempts. The web server speaks to PHP
     * directly, so its word is taken; a forwarding header counts only when the
     * connection came from this machine, because anybody can send one.
     */
    public function address(): string
    {
        $peer = $this->request->getServerParams()['REMOTE_ADDR'] ?? null;
        $peer = is_string($peer) && $peer !== '' ? $peer : null;
        $plain = $peer === null ? null : preg_replace('/^::ffff:/i', '', $peer);
        if ($plain === null || $plain === '::1' || str_starts_with($plain, '127.')) {
            $forwarded = trim(explode(',', $this->header('X-Forwarded-For') ?? '')[0]);
            return $forwarded !== '' ? $forwarded : ($peer ?? 'unknown');
        }
        return $plain;
    }
}
