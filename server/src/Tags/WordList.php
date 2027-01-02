<?php

declare(strict_types=1);

namespace Chat\Tags;

/**
 * Words a tag may not be. Only whole words count: looking for listed letters
 * inside a tag would refuse "assessment", and a good deal of Scripture.
 */
final class WordList
{
    /** @var array{words: array<string, true>, folded: array<string, true>}|null */
    private static ?array $list = null;

    public static function allows(string $raw, string $tag): bool
    {
        $list = self::$list ??= self::load(dirname(__DIR__, 2) . '/data/banned-words.txt');
        if (isset($list['folded'][$tag])) {
            return false;
        }
        foreach (Hashtags::words($raw) as $word) {
            if (isset($list['words'][$word])) {
                return false;
            }
        }
        return true;
    }

    /** @return array{words: array<string, true>, folded: array<string, true>} */
    private static function load(string $file): array
    {
        $words = [];
        $folded = [];
        foreach (explode("\n", (string) file_get_contents($file)) as $line) {
            $entry = trim($line);
            if ($entry === '' || str_starts_with($entry, '#')) {
                continue;
            }
            $parts = Hashtags::words($entry);
            /* A banned phrase bans the phrase, not each ordinary word in it. */
            if (count($parts) === 1) {
                $words[$parts[0]] = true;
            }
            $key = Hashtags::canonical($entry);
            if ($key !== '') {
                $folded[$key] = true;
            }
        }
        return ['words' => $words, 'folded' => $folded];
    }
}
