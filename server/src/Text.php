<?php

declare(strict_types=1);

namespace Chat;

/**
 * Text measured and trimmed the way JavaScript does it. The limits people see
 * while typing are counted by the browser, so the server has to count alike.
 */
final class Text
{
    private const SPACE = '[\x{09}-\x{0D}\x{20}\x{A0}\x{1680}\x{2000}-\x{200A}\x{2028}\x{2029}\x{202F}\x{205F}\x{3000}\x{FEFF}]';

    /** UTF-16 units: an emoji counts as two, as it does in a text field. */
    public static function length(string $text): int
    {
        return intdiv(strlen(mb_convert_encoding($text, 'UTF-16LE', 'UTF-8')), 2);
    }

    /** The first so many units, never half a character. */
    public static function cut(string $text, int $units): string
    {
        if (self::length($text) <= $units) {
            return $text;
        }
        $kept = mb_substr($text, 0, $units);
        while (self::length($kept) > $units) {
            $kept = mb_substr($kept, 0, -1);
        }
        return $kept;
    }

    public static function trim(string $text): string
    {
        /* Looking back first keeps a long run of spaces inside a text from being read over and over. */
        return self::replace('/^' . self::SPACE . '+|(?<!' . self::SPACE . ')' . self::SPACE . '+$/Du', '', $text);
    }

    /** Every run of white space becomes $with. */
    public static function spaces(string $text, string $with = ' '): string
    {
        return self::replace('/' . self::SPACE . '+/u', $with, $text);
    }

    /** @return list<string> */
    public static function words(string $text): array
    {
        return array_values(array_filter(
            preg_split('/(?:' . self::SPACE . '|,)+/u', $text) ?: [],
            static fn (string $word): bool => $word !== '',
        ));
    }

    public static function lower(string $text): string
    {
        return mb_strtolower($text, 'UTF-8');
    }

    public static function replace(string $pattern, string $with, string $text): string
    {
        return preg_replace($pattern, $with, $text) ?? $text;
    }

    /** Alphabetical order as a reader expects it, accents and case included. */
    public static function compare(string $a, string $b): int
    {
        static $collator = null;
        $collator ??= new \Collator('en_US');
        return (int) $collator->compare($a, $b);
    }
}
