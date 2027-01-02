<?php

declare(strict_types=1);

namespace Chat\Library;

use Chat\Bible\SavedPassage;
use Chat\Reflections\Format;
use Chat\Reflections\Reflection;
use Chat\Text;

/** A reflection read from a file. It carries no owner, id or sharing: none of those are restored. */
final class ImportedReflection
{
    /** What people call each part, in their own files. */
    private const PARTS = [
        'content' => 'content', 'c' => 'content', 'passage' => 'content',
        'heart' => 'heart', 'h' => 'heart',
        'application' => 'application', 'a' => 'application', 'apply' => 'application',
        'testimony' => 'testimony', 't' => 'testimony',
        'verse' => 'verse',
        'reflection' => 'reflection',
    ];

    public readonly string $format;

    /**
     * @param list<mixed> $tags Not yet checked
     * @param array<string, array{content: string, authorOrigin: string}> $sections
     */
    public function __construct(
        ?string $format,
        public readonly string $title,
        public readonly ?string $reference,
        public readonly array $tags,
        public readonly array $sections,
        public readonly ?SavedPassage $passage = null,
    ) {
        $this->format = Format::known($format) ? (string) $format : self::likelyFormat($sections);
    }

    public static function part(string $name): ?string
    {
        return self::PARTS[strtolower($name)] ?? null;
    }

    /** @param array<mixed> $item */
    public static function fromJson(array $item): self
    {
        $words = static fn (mixed $value): string => is_string($value) ? Text::trim($value) : '';
        $format = $item['format'] ?? null;
        $reference = $words($item['scriptureReference'] ?? $item['scripture'] ?? $item['reference'] ?? null);
        $tags = $item['tags'] ?? null;
        $sections = [];
        /* In a loosely written file the parts may stand beside the title. */
        $written = array_key_exists('sections', $item) && $item['sections'] !== null ? $item['sections'] : $item;
        foreach (is_array($written) && !array_is_list($written) ? $written : [] as $name => $value) {
            $part = self::part((string) $name);
            $text = is_array($value) ? $value['content'] ?? null : $value;
            if ($part !== null && is_string($text) && $text !== '' && (is_array($value) || Text::trim($text) !== '')) {
                $origin = is_array($value) ? $value['authorOrigin'] ?? null : null;
                $sections[$part] = [
                    'content' => $text,
                    'authorOrigin' => in_array($origin, Reflection::ORIGINS, true) ? $origin : 'user',
                ];
            }
        }
        return new self(
            is_string($format) ? $format : null,
            $words($item['title'] ?? null),
            $reference === '' ? null : $reference,
            is_array($tags) && array_is_list($tags) ? $tags : [],
            $sections,
            is_array($item['passage'] ?? null) ? SavedPassage::read($item['passage']) : null,
        );
    }

    public function isEmpty(): bool
    {
        return $this->title === '' && $this->reference === null && !self::anyWritten($this->sections, array_keys($this->sections));
    }

    /** Too long is refused, never cut. */
    public function problem(): ?string
    {
        $over = Format::overflow($this->format, 'title', $this->title);
        $name = 'The title';
        if ($over === null) {
            $over = Format::overflow($this->format, 'scriptureReference', $this->reference ?? '');
            $name = 'The Scripture reference';
        }
        if ($over !== null) {
            return "{$name} is " . ($over['length'] - $over['hard']) . ' characters over its maximum.';
        }
        foreach (Format::SECTIONS[$this->format] as $section) {
            $over = Format::overflow($this->format, $section, $this->sections[$section]['content'] ?? '');
            if ($over !== null) {
                return ucfirst($section) . ' is ' . ($over['length'] - $over['hard'])
                    . " characters over its maximum of {$over['hard']}.";
            }
        }
        return null;
    }

    /** @param array<string, array{content: string, authorOrigin: string}> $sections */
    private static function likelyFormat(array $sections): string
    {
        return self::anyWritten($sections, Format::SECTIONS[Format::CONDENSED])
            && !self::anyWritten($sections, Format::SECTIONS[Format::FULL]) ? Format::CONDENSED : Format::FULL;
    }

    /**
     * @param array<string, array{content: string, authorOrigin: string}> $sections
     * @param list<string> $names
     */
    private static function anyWritten(array $sections, array $names): bool
    {
        foreach ($names as $name) {
            if (Text::trim($sections[$name]['content'] ?? '') !== '') {
                return true;
            }
        }
        return false;
    }
}
