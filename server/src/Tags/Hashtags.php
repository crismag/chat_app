<?php

declare(strict_types=1);

namespace Chat\Tags;

use Chat\Text;
use Normalizer;

/**
 * How a typed tag becomes the key it is stored and searched under.
 *
 * `#young-adults`, `#YoungAdults` and `young adults` are one tag. Accented
 * letters stay: `#alabaré` is a word somebody chose.
 */
final class Hashtags
{
    public const LONGEST = 40;
    public const PER_REFLECTION = 8;

    public static function canonical(string $raw): string
    {
        return Text::cut(Text::replace('/[^\p{L}\p{N}]+/u', '', self::folded($raw)), self::LONGEST);
    }

    /** As the author wrote it, for showing. */
    public static function label(string $raw): string
    {
        $shown = Text::replace('/^#+/', '', Text::trim($raw));
        return Text::cut(Text::spaces($shown, '-'), self::LONGEST * 2);
    }

    /**
     * The separate words, which the canonical form has run together.
     *
     * @return list<string>
     */
    public static function words(string $raw): array
    {
        return preg_split('/[^\p{L}\p{N}]+/u', self::folded($raw), -1, PREG_SPLIT_NO_EMPTY) ?: [];
    }

    /**
     * @param list<string> $raw
     * @return list<string> Canonical tags, each once, no more than one reflection may carry
     */
    public static function parse(array $raw): array
    {
        $tags = array_filter(array_map(self::canonical(...), $raw), static fn (string $tag): bool => $tag !== '');
        return array_slice(array_values(array_unique($tags)), 0, self::PER_REFLECTION);
    }

    private static function folded(string $raw): string
    {
        $composed = Normalizer::normalize($raw, Normalizer::FORM_C);
        return Text::replace('/^#+/', '', Text::lower($composed === false ? $raw : $composed));
    }
}
