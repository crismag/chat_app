<?php

declare(strict_types=1);

namespace Chat\Tests;

use Chat\Api;
use Chat\Services;
use Slim\Psr7\Factory\ServerRequestFactory;

/** Sends requests through the whole application and keeps its cookies. */
final class Browser
{
    private static int $made = 0;
    /** @var array<string, string> */
    public array $cookies = [];
    public string $address;

    public function __construct(private readonly Services $services)
    {
        /* Its own address, so one test's attempts are not counted against another's. */
        self::$made++;
        $this->address = sprintf('10.%d.%d.%d', random_int(1, 250), intdiv(self::$made, 250), self::$made % 250 + 1);
    }

    /**
     * @param array<string, mixed>|string|null $body
     * @param array<string, string> $headers
     */
    public function send(string $method, string $path, array|string|null $body = null, array $headers = []): Reply
    {
        $request = (new ServerRequestFactory())
            ->createServerRequest($method, "https://api.example.test{$path}", ['REMOTE_ADDR' => $this->address]);
        if ($body !== null) {
            $request->getBody()->write(is_array($body) ? json_encode($body, JSON_THROW_ON_ERROR) : $body);
            $request = $request->withHeader('Content-Type', 'application/json');
        }
        if ($this->cookies !== []) {
            $request = $request->withHeader('Cookie', implode('; ', array_map(
                static fn (string $name, string $value): string => "{$name}={$value}",
                array_keys($this->cookies),
                $this->cookies,
            )));
        }
        foreach ($headers as $name => $value) {
            $request = $request->withHeader($name, $value);
        }
        $response = Api::create($this->services)->handle($request);
        foreach ($response->getHeader('Set-Cookie') as $line) {
            [$name, $value] = explode('=', explode(';', $line)[0], 2) + ['', ''];
            if (str_contains($line, 'Max-Age=0;')) {
                unset($this->cookies[$name]);
            } else {
                $this->cookies[$name] = $value;
            }
        }
        $this->services->runLater();
        return new Reply($response);
    }

    /** @param array<string, string> $headers */
    public function get(string $path, array $headers = []): Reply
    {
        return $this->send('GET', $path, null, $headers);
    }

    /**
     * @param array<string, mixed>|string|null $body
     * @param array<string, string> $headers
     */
    public function post(string $path, array|string|null $body = null, array $headers = []): Reply
    {
        return $this->send('POST', $path, $body, $headers);
    }

    /** @param array<string, mixed>|string|null $body */
    public function patch(string $path, array|string|null $body = null): Reply
    {
        return $this->send('PATCH', $path, $body);
    }

    /** @param array<string, mixed>|string|null $body */
    public function put(string $path, array|string|null $body = null): Reply
    {
        return $this->send('PUT', $path, $body);
    }

    public function delete(string $path): Reply
    {
        return $this->send('DELETE', $path);
    }
}
