<?php

declare(strict_types=1);

namespace Chat\Reflections;

use Chat\Text;

/**
 * The two kinds of reflection and how long each part may be. The same numbers
 * are in packages/shared/src/formats.ts, which the editor counts with.
 */
final class Format
{
    public const FULL = 'full';
    public const CONDENSED = 'condensed';

    /** For each part: the recommended length, then the most allowed. */
    private const FIELDS = [
        self::FULL => [
            'title' => [60, 100],
            'scriptureReference' => [60, 100],
            'content' => [700, 1000],
            'heart' => [700, 1000],
            'application' => [700, 1000],
            'testimony' => [700, 1000],
        ],
        self::CONDENSED => [
            'title' => [50, 80],
            'scriptureReference' => [40, 80],
            'verse' => [280, 350],
            'reflection' => [400, 550],
        ],
    ];
    public const SECTIONS = [
        self::FULL => ['content', 'heart', 'application', 'testimony'],
        self::CONDENSED => ['verse', 'reflection'],
    ];
    /** All sections together, whatever each is allowed alone. */
    private const COMBINED = [self::FULL => [2000, 3200], self::CONDENSED => [600, 800]];
    private const PAGES = [self::FULL => 2, self::CONDENSED => 1];
    private const REQUIRED = [
        self::FULL => ['title', 'scriptureReference', 'content', 'heart', 'application', 'testimony'],
        self::CONDENSED => ['scriptureReference', 'verse', 'reflection'],
    ];
    /* What a portrait page holds at the smallest type the app will draw. */
    private const CHARACTERS_PER_LINE = 81;
    private const LINES_PER_PAGE = 42;

    public static function known(mixed $format): bool
    {
        return $format === self::FULL || $format === self::CONDENSED;
    }

    /**
     * Null when the text fits, otherwise how far over it is.
     *
     * @return array{field: string, length: int, recommended: int, hard: int}|null
     */
    public static function overflow(string $format, string $field, string $text): ?array
    {
        $limit = self::FIELDS[$format][$field] ?? null;
        $length = Text::length($text);
        return $limit === null || $length <= $limit[1]
            ? null
            : ['field' => $field, 'length' => $length, 'recommended' => $limit[0], 'hard' => $limit[1]];
    }

    /**
     * Whether a draft is ready to be shared, and everything to fix if not.
     *
     * @param array<string, string> $draft
     * @return array<string, mixed>
     */
    public static function check(string $format, array $draft, bool $twoPagesAccepted = false): array
    {
        $corrections = [];
        $fields = [];
        foreach (self::FIELDS[$format] as $field => $limit) {
            $report = self::report($field, Text::length($draft[$field] ?? ''), $limit);
            $fields[] = $report;
            if ($report['status'] === 'invalid') {
                $over = $report['length'] - $limit[1];
                $corrections[] = "Shorten {$field} by {$over} characters ({$report['length']}/{$limit[1]}).";
            }
        }

        $sections = self::SECTIONS[$format];
        $texts = array_map(static fn (string $field): string => $draft[$field] ?? '', $sections);
        $combined = self::report(
            implode(' + ', $sections),
            array_sum(array_map(Text::length(...), $texts)),
            self::COMBINED[$format],
        );
        if ($combined['status'] === 'invalid') {
            $over = $combined['length'] - $combined['hard'];
            $corrections[] = "Shorten the combined content by {$over} characters ({$combined['length']}/{$combined['hard']}).";
        }

        $pages = self::pages($texts);
        $most = self::PAGES[$format];
        if ($pages > $most) {
            $corrections[] = $most === 1
                ? 'This must fit one page. Shorten the verse or the reflection, or choose another layout.'
                : "This needs {$pages} pages and may use at most {$most}.";
        }

        $missing = self::missing($format, $draft);
        $long = $combined['status'] === 'extended' || $pages > 1;
        /* One page is absolute for a condensed reflection: nobody can wave it through. */
        $mustAccept = $format === self::FULL && $long && !$twoPagesAccepted;
        if ($mustAccept) {
            $corrections[] = 'This C.H.A.T. exceeds the recommended one-page length and may be presented as two pages. '
                . 'Allow it to use two pages, or shorten it.';
        }
        $invalid = $pages > $most || in_array('invalid', [$combined['status'], ...array_column($fields, 'status')], true);

        return [
            'format' => $format,
            'status' => $invalid ? 'invalid' : ($long ? 'extended' : 'recommended'),
            'shareable' => !$invalid && $missing === [] && !$mustAccept,
            'fields' => $fields,
            'combined' => $combined,
            'pages' => $pages,
            'maxPages' => $most,
            'requiresExtensionAcknowledgement' => $mustAccept,
            'missing' => $missing,
            'corrections' => $corrections,
        ];
    }

    /**
     * @param array<string, string> $draft
     * @return list<string>
     */
    public static function missing(string $format, array $draft): array
    {
        return array_values(array_filter(
            self::REQUIRED[$format],
            static fn (string $field): bool => Text::trim($draft[$field] ?? '') === '',
        ));
    }

    /**
     * @param array{int, int} $limit
     * @return array{field: string, length: int, recommended: int, hard: int, status: string}
     */
    private static function report(string $field, int $length, array $limit): array
    {
        return [
            'field' => $field,
            'length' => $length,
            'recommended' => $limit[0],
            'hard' => $limit[1],
            'status' => match (true) {
                $length > $limit[1] => 'invalid',
                $length > $limit[0] => 'extended',
                default => 'recommended',
            },
        ];
    }

    /** @param list<string> $texts */
    private static function pages(array $texts): int
    {
        $lines = 0;
        foreach ($texts as $text) {
            if (Text::trim($text) === '') {
                continue;
            }
            foreach (explode("\n", $text) as $paragraph) {
                $lines += max(1, (int) ceil(Text::length($paragraph) / self::CHARACTERS_PER_LINE));
            }
            $lines++;
        }
        return max(1, (int) ceil($lines / self::LINES_PER_PAGE));
    }
}
