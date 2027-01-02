<?php

declare(strict_types=1);

namespace Chat\Library;

use Chat\Text;

/**
 * What a file somebody chose has in it. Our own JSON and Markdown are
 * understood, and so are looser files people write themselves. Plain text
 * becomes one note, so nobody's journal is turned away.
 */
final class ImportFile
{
    public const KIND = 'chat.library';
    public const BYTES_MAXIMUM = 1_500_000;
    private const ITEMS_MAXIMUM = 200;

    /**
     * @param list<ImportedReflection> $reflections
     * @param list<ImportedNote> $notes
     */
    private function __construct(public readonly array $reflections, public readonly array $notes)
    {
    }

    /** @throws FileRefused */
    public static function read(string $text): self
    {
        $text = Text::trim($text);
        [$reflections, $notes] = in_array($text[0] ?? '', ['{', '['], true)
            ? self::json($text)
            : self::markdown(Text::trim(str_replace("\r\n", "\n", $text)));
        $reflections = array_values(array_filter(
            $reflections,
            static fn (ImportedReflection $one): bool => !$one->isEmpty(),
        ));
        $notes = array_values(array_filter($notes, static fn (ImportedNote $one): bool => !$one->isEmpty()));
        if ($reflections === [] && $notes === []) {
            throw new FileRefused('That file did not contain any reflections or notes.');
        }
        foreach (['reflections' => $reflections, 'notes' => $notes] as $what => $items) {
            if (count($items) > self::ITEMS_MAXIMUM) {
                throw new FileRefused('A file may contain at most ' . self::ITEMS_MAXIMUM . " {$what}.");
            }
        }
        return new self($reflections, $notes);
    }

    /** @return array{list<ImportedReflection>, list<ImportedNote>} */
    private static function json(string $text): array
    {
        $file = json_decode($text, true);
        if (!is_array($file)) {
            throw new FileRefused('That JSON could not be read.');
        }
        if ($text[0] === '[') {
            $notes = array_filter($file, self::looksLikeNote(...));
            return [self::reflections(array_diff_key($file, $notes)), self::notes($notes)];
        }
        if (array_key_exists('kind', $file) && $file['kind'] !== self::KIND) {
            throw new FileRefused('That JSON is not a C.H.A.T. library file.');
        }
        $list = static fn (mixed $value): ?array => is_array($value) && array_is_list($value) ? $value : null;
        $reflections = $list($file['reflections'] ?? null);
        $notes = $list($file['notes'] ?? null);
        if ($reflections === null && $notes === null) {
            /* Not a library, but perhaps a single thing somebody wrote. */
            return self::looksLikeReflection($file)
                ? [self::reflections([$file]), []]
                : [[], self::notes([$file])];
        }
        return [self::reflections($reflections ?? []), self::notes($notes ?? [])];
    }

    /**
     * @param array<mixed> $items
     * @return list<ImportedReflection>
     */
    private static function reflections(array $items): array
    {
        return array_map(ImportedReflection::fromJson(...), array_values(array_filter($items, is_array(...))));
    }

    /**
     * @param array<mixed> $items
     * @return list<ImportedNote>
     */
    private static function notes(array $items): array
    {
        return array_map(ImportedNote::fromJson(...), array_values(array_filter($items, is_array(...))));
    }

    private static function looksLikeNote(mixed $item): bool
    {
        return is_array($item) && !self::looksLikeReflection($item) && (
            is_string($item['body'] ?? null) || is_bool($item['pinned'] ?? null) || is_bool($item['archived'] ?? null)
        );
    }

    /** @param array<mixed> $item */
    private static function looksLikeReflection(array $item): bool
    {
        return array_intersect_key($item, array_flip([
            'format', 'sections', 'scriptureReference', 'passage',
            'content', 'heart', 'application', 'testimony', 'verse', 'reflection',
        ])) !== [];
    }

    /** @return array{list<ImportedReflection>, list<ImportedNote>} */
    private static function markdown(string $text): array
    {
        $reflections = self::under('Reflections', $text, 'Notes');
        $notes = self::under('Notes', $text);
        if ($reflections !== null || $notes !== null) {
            return [
                array_map(MarkdownItem::reflection(...), self::items($reflections ?? '')),
                array_map(MarkdownItem::note(...), self::items($notes ?? '')),
            ];
        }
        $parts = 'content|heart|application|testimony|verse|reflection';
        if (preg_match('/^#{1,3}\s+/mu', $text) || preg_match("/^#{4}\\s+(?:{$parts})\\b/imu", $text)) {
            return [[MarkdownItem::reflection(Text::replace('/^#\s+C\.H\.A\.T\. library\s*/iu', '', $text))], []];
        }
        [$first, $rest] = explode("\n", $text, 2) + ['', ''];
        $first = Text::trim($first);
        $titled = Text::trim($rest) !== '' && $first !== '' && Text::length($first) <= 80;
        return [[], [$titled ? new ImportedNote($first, Text::trim($rest)) : new ImportedNote('', $text)]];
    }

    /** What stands under a heading, up to another heading or the end. Null when it is not there. */
    private static function under(string $heading, string $text, ?string $until = null): ?string
    {
        if (!preg_match("/##\\s+{$heading}\\b[^\\n]*\\n?/iu", $text, $found, PREG_OFFSET_CAPTURE)) {
            return null;
        }
        $body = substr($text, $found[0][1] + strlen($found[0][0]));
        if ($until !== null && preg_match("/##\\s+{$until}\\b/iu", $body, $end, PREG_OFFSET_CAPTURE)) {
            $body = substr($body, 0, $end[0][1]);
        }
        return $body;
    }

    /** @return list<string> */
    private static function items(string $body): array
    {
        $blocks = array_map(Text::trim(...), preg_split('/\n(?=#{1,3}\s)/u', $body) ?: []);
        $last = count($blocks) - 1;
        foreach ($blocks as $index => $block) {
            /* The line our own export draws between two items belongs to neither. */
            $blocks[$index] = $index < $last ? Text::trim(Text::replace('/(?:^|\n)---$/D', '', $block)) : $block;
        }
        return array_values(array_filter($blocks, static fn (string $block): bool => $block !== ''));
    }
}
