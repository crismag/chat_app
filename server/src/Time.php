<?php

declare(strict_types=1);

namespace Chat;

use DateTimeImmutable;
use DateTimeZone;

/** The database keeps UTC; clients read the form JavaScript writes. */
final class Time
{
    public static function nowMs(): int
    {
        return (int) floor(microtime(true) * 1000);
    }

    public static function now(): string
    {
        return self::format(new DateTimeImmutable('now', new DateTimeZone('UTC')));
    }

    /** "2027-01-02 03:04:05.678" to "2027-01-02T03:04:05.678Z". */
    public static function iso(?string $stored): ?string
    {
        return $stored === null
            ? null
            : self::format(new DateTimeImmutable($stored, new DateTimeZone('UTC')));
    }

    private static function format(DateTimeImmutable $at): string
    {
        return $at->format('Y-m-d\TH:i:s.v\Z');
    }
}
