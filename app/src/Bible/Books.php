<?php

declare(strict_types=1);

namespace Chat\Bible;

final class Books
{
    /** @var array<string, Book>|null */
    private static ?array $bySpelling = null;
    /** @var array<string, Book>|null */
    private static ?array $byCode = null;

    /** "1 Cor.", "First Corinthians" and "1CO" all find the same book. */
    public static function find(string $typed): ?Book
    {
        $key = strtolower($typed);
        foreach (['1' => 'first|1st', '2' => 'second|2nd', '3' => 'third|3rd'] as $digit => $words) {
            $key = (string) preg_replace("/^\\s*(?:{$words})\\s+/", (string) $digit, $key);
        }
        self::load();
        return self::$bySpelling[(string) preg_replace('/[^a-z0-9]/', '', $key)] ?? null;
    }

    public static function code(string $code): ?Book
    {
        self::load();
        return self::$byCode[$code] ?? null;
    }

    private static function load(): void
    {
        if (self::$byCode !== null) {
            return;
        }
        self::$byCode = [];
        self::$bySpelling = [];
        /** @var list<array{string, string, int, string}> $rows */
        $rows = require dirname(__DIR__, 2) . '/data/books.php';
        foreach ($rows as [$code, $name, $chapters, $spellings]) {
            $book = new Book($code, $name, $chapters);
            self::$byCode[$code] = $book;
            foreach ([strtolower($code), preg_replace('/[^a-z0-9]/', '', strtolower($name)), ...explode(' ', $spellings)] as $key) {
                self::$bySpelling[(string) $key] = $book;
            }
        }
    }
}
