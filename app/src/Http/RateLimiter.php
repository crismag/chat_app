<?php

declare(strict_types=1);

namespace Chat\Http;

use Chat\Database;
use Chat\Time;

/**
 * At most so many attempts in any window of time, counted in the database so
 * every PHP process sees the same count.
 */
final class RateLimiter
{
    public const MINUTE = 60_000;
    public const HOUR = 3_600_000;
    public const DAY = 86_400_000;

    /** @param (callable(): int)|null $now Milliseconds, for tests. */
    public function __construct(private readonly Database $db, private readonly mixed $now = null)
    {
    }

    /** @return int|null Null when allowed, otherwise the seconds to wait. */
    public function take(string $name, string $who, int $limit, int $windowMs = self::MINUTE): ?int
    {
        $now = $this->now === null ? Time::nowMs() : ($this->now)();
        $bucket = hash('sha256', $name . "\n" . $who);
        $wait = $this->db->transaction(function () use ($bucket, $limit, $windowMs, $now): ?int {
            /* Writing first takes the row lock, so two requests cannot both read the old count. */
            $this->db->run(
                "INSERT INTO rate_limits (bucket, hits, expires_at) VALUES (?, '', ?)
                 ON DUPLICATE KEY UPDATE bucket = VALUES(bucket)",
                [$bucket, $now + $windowMs],
            );
            $stored = (string) $this->db->value('SELECT hits FROM rate_limits WHERE bucket = ? FOR UPDATE', [$bucket]);
            $recent = array_values(array_filter(
                array_map(intval(...), $stored === '' ? [] : explode(',', $stored)),
                static fn (int $at): bool => $at > $now - $windowMs,
            ));
            if (count($recent) >= $limit) {
                return max(1, (int) ceil(($recent[0] + $windowMs - $now) / 1000));
            }
            $recent[] = $now;
            $this->db->run(
                'UPDATE rate_limits SET hits = ?, expires_at = ? WHERE bucket = ?',
                [implode(',', $recent), $now + $windowMs, $bucket],
            );
            return null;
        });
        if (random_int(1, 200) === 1) {
            $this->db->run('DELETE FROM rate_limits WHERE expires_at < ? LIMIT 500', [$now]);
        }
        return $wait;
    }
}
