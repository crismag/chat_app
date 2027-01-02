<?php

declare(strict_types=1);

namespace Chat;

/** Answers from other services, kept until they go stale. */
final class Cache
{
    public function __construct(private readonly Database $db)
    {
    }

    public function get(string $name): ?string
    {
        $value = $this->db->value(
            'SELECT value FROM cache_entries WHERE name = ? AND expires_at > ?',
            [$name, Time::nowMs()],
        );
        return is_string($value) ? $value : null;
    }

    public function put(string $name, string $value, int $ttlMs): void
    {
        $this->db->run(
            'INSERT INTO cache_entries (name, value, expires_at) VALUES (?, ?, ?)
             ON DUPLICATE KEY UPDATE value = VALUES(value), expires_at = VALUES(expires_at)',
            [$name, $value, Time::nowMs() + $ttlMs],
        );
        if (random_int(1, 200) === 1) {
            $this->db->run('DELETE FROM cache_entries WHERE expires_at < ? LIMIT 500', [Time::nowMs()]);
        }
    }
}
