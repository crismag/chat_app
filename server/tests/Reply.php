<?php

declare(strict_types=1);

namespace Chat\Tests;

use Psr\Http\Message\ResponseInterface;

final class Reply
{
    public readonly int $status;
    /** @var array<string, mixed> */
    public readonly array $json;
    public readonly string $raw;

    public function __construct(private readonly ResponseInterface $response)
    {
        $this->status = $response->getStatusCode();
        $this->raw = (string) $response->getBody();
        $decoded = json_decode($this->raw, true);
        $this->json = is_array($decoded) ? $decoded : [];
    }

    public function header(string $name): string
    {
        return $this->response->getHeaderLine($name);
    }

    public function setCookie(string $name): ?string
    {
        foreach ($this->response->getHeader('Set-Cookie') as $line) {
            if (str_starts_with($line, "{$name}=")) {
                return $line;
            }
        }
        return null;
    }
}
