<?php

declare(strict_types=1);

namespace Chat\Library;

use Chat\Reflections\Format;
use Chat\Text;

/** One reflection or note in a Markdown file: a heading, some facts about it, then the writing. */
final class MarkdownItem
{
    private const FACT = '/^(?:\*\*)?(scripture|format|tags|written|updated)\s*(?:\*\*)?\s*:\s*(?:\*\*)?\s*(.*)$/iu';
    private const FLAGS = ['pinned' => 'pinned', 'archived' => 'archived', 'deleted' => 'deleted', 'in trash' => 'deleted'];

    public static function reflection(string $block): ImportedReflection
    {
        [$title, $lines] = self::titled($block);
        $facts = [];
        $before = [];
        $parts = [];
        $current = null;
        foreach ($lines as $line) {
            if (preg_match('/^#{4,6}\s+(.*)$/u', $line, $heading)) {
                $current = ImportedReflection::part(Text::trim($heading[1])) ?? '';
            } elseif ($current !== null) {
                $parts[$current][] = $line;
            } elseif (preg_match(self::FACT, Text::trim($line), $fact)) {
                $facts[strtolower($fact[1])] = Text::trim(str_replace('**', '', $fact[2]));
            } else {
                $before[] = $line;
            }
        }
        unset($parts['']);
        $parts = array_filter(
            array_map(static fn (array $written): string => Text::trim(implode("\n", $written)), $parts),
            static fn (string $text): bool => $text !== '',
        );
        $loose = Text::trim(implode("\n", $before));
        if ($parts === [] && $loose !== '') {
            $parts = ['reflection' => $loose];
        }
        $format = strtolower($facts['format'] ?? '');
        return new ImportedReflection(
            match (true) {
                str_contains($format, 'short'), str_contains($format, 'condensed') => Format::CONDENSED,
                str_contains($format, 'full') => Format::FULL,
                default => null,
            },
            $title,
            ($facts['scripture'] ?? '') === '' ? null : $facts['scripture'],
            explode(',', $facts['tags'] ?? ''),
            array_map(static fn (string $text): array => ['content' => $text, 'authorOrigin' => 'user'], $parts),
        );
    }

    public static function note(string $block): ImportedNote
    {
        [$title, $lines] = self::titled($block);
        $flags = [];
        $body = [];
        foreach ($lines as $line) {
            $found = self::flags($line);
            if ($found === []) {
                $body[] = $line;
            }
            $flags += $found;
        }
        return new ImportedNote(
            $title,
            Text::trim(implode("\n", $body)),
            isset($flags['pinned']),
            isset($flags['archived']),
            isset($flags['deleted']),
        );
    }

    /** @return array{string, list<string>} The heading, and the lines that are not it */
    private static function titled(string $block): array
    {
        $lines = explode("\n", $block);
        foreach ($lines as $index => $line) {
            if (preg_match('/^#{1,3}\s+(.*)$/u', $line, $heading) && Text::trim($heading[1]) !== '') {
                unset($lines[$index]);
                return [Text::trim($heading[1]), array_values($lines)];
            }
        }
        return ['', $lines];
    }

    /** @return array<string, true> What a line such as "**Pinned** · **Archived**" says; empty for any other line */
    private static function flags(string $line): array
    {
        $flags = [];
        foreach (explode(' · ', Text::trim($line)) as $word) {
            $flag = preg_match('/^(\*\*?)([^*]+)\1$/D', $word, $m) ? self::FLAGS[strtolower($m[2])] ?? null : null;
            if ($flag === null) {
                return [];
            }
            $flags[$flag] = true;
        }
        return $flags;
    }
}
