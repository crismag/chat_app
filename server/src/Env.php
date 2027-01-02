<?php

declare(strict_types=1);

namespace Chat;

/**
 * Settings, read once. A value set on the process wins over the file, and a
 * blank value counts as absent.
 */
final class Env
{
    /** The names the host's own .env uses, and the ones this application reads. */
    private const ALIASES = [
        'MYSQL_HOST' => 'DB_HOST',
        'MYSQL_USER' => 'DB_USER',
        'MYSQL_PASSWORD' => 'DB_PASSWORD',
        'MYSQL_DATABASE' => 'DB_NAME',
        'MYSQL_PORT' => 'DB_PORT',
        'YVP_APP_KEY' => 'YOUVERSION_API_KEY',
    ];

    /** @param array<string, string> $values */
    public function __construct(private readonly array $values)
    {
    }

    /** @param array<string, string> $defaults */
    public static function load(?string $file, array $defaults = []): self
    {
        $values = $file !== null && is_file($file) ? self::parse((string) file_get_contents($file)) : [];
        foreach (getenv() as $name => $value) {
            $values[$name] = $value;
        }
        return new self(array_filter($values, static fn (string $value): bool => trim($value) !== '') + $defaults);
    }

    /** @return array<string, string> */
    public static function parse(string $contents): array
    {
        $values = [];
        foreach (preg_split('/\r?\n/', $contents) ?: [] as $line) {
            if (!preg_match('/^\s*(?:export\s+)?([A-Za-z_][A-Za-z0-9_]*)\s*=\s*(.*?)\s*$/', $line, $m)) {
                continue;
            }
            $value = $m[2];
            if (preg_match('/^"(.*)"$/', $value, $quoted) || preg_match("/^'(.*)'$/", $value, $quoted)) {
                $value = $quoted[1];
            }
            $values[$m[1]] = $value;
        }
        return $values;
    }

    public function get(string $name): ?string
    {
        $value = $this->secret($name);
        return $value === null ? null : trim($value);
    }

    /** Exactly as written: a space at the end of a password is part of it. */
    public function secret(string $name): ?string
    {
        foreach ([$name, self::ALIASES[$name] ?? null] as $key) {
            if ($key === null) {
                continue;
            }
            $value = $this->values[$key] ?? '';
            if (trim($value) !== '') {
                return $value;
            }
        }
        return null;
    }

    public function truthy(string $name): bool
    {
        return in_array(strtolower($this->get($name) ?? ''), ['1', 'true', 'yes', 'on'], true);
    }

    public function falsy(string $name): bool
    {
        return in_array(strtolower($this->get($name) ?? ''), ['0', 'false', 'no', 'off'], true);
    }

    /** A whole number above zero, or the default. */
    public function positive(string $name, int $default): int
    {
        $value = (int) ($this->get($name) ?? '');
        return $value > 0 ? $value : $default;
    }

    public function isProduction(): bool
    {
        return $this->get('NODE_ENV') === 'production' || $this->get('APP_ENV') === 'production';
    }
}
