<?php

declare(strict_types=1);

namespace Chat\Reflections;

use Chat\Text;
use Chat\Time;

/** One reflection and what is written in it. */
final class Reflection
{
    public const PRIVATE = 'private';
    public const SHARED = 'shared';
    public const ORIGINS = ['user', 'ai_assisted', 'ai_generated'];

    /**
     * @param list<array{tag: string, label: string}> $tags
     * @param array<string, array{content: string, authorOrigin: string}> $written Sections by name
     */
    public function __construct(
        /** The database's own key. Never leaves the server. */
        public readonly int $key,
        public readonly string $id,
        public readonly string $format,
        public readonly string $title,
        public readonly ?string $reference,
        public readonly string $visibility,
        public readonly array $tags,
        public readonly string $createdAt,
        public readonly string $updatedAt,
        public readonly array $written = [],
    ) {
    }

    /**
     * @param array<string, mixed> $row
     * @param array<string, array{content: string, authorOrigin: string}> $written
     */
    public static function fromRow(array $row, array $written = []): self
    {
        $tags = json_decode((string) $row['tags'], true);
        return new self(
            (int) $row['id'],
            $row['public_uuid'],
            $row['format'] === Format::CONDENSED ? Format::CONDENSED : Format::FULL,
            $row['title'],
            $row['scripture_reference'],
            /* Rows written before sharing was called sharing say "published". */
            in_array($row['visibility'], [self::SHARED, 'published'], true) ? self::SHARED : self::PRIVATE,
            is_array($tags) ? array_values($tags) : [],
            (string) Time::iso($row['created_at']),
            (string) Time::iso($row['updated_at']),
            $written,
        );
    }

    public function isShared(): bool
    {
        return $this->visibility === self::SHARED;
    }

    public function text(string $section): string
    {
        return $this->written[$section]['content'] ?? '';
    }

    /** @return array<string, mixed> */
    public function summary(): array
    {
        return [
            'id' => $this->id,
            'format' => $this->format,
            'title' => $this->title,
            'scriptureReference' => $this->reference,
            'visibility' => $this->visibility,
            'tags' => $this->tags,
            'updatedAt' => $this->updatedAt,
        ];
    }

    /**
     * Both drafts travel together: changing the format keeps the other one.
     *
     * @return array{sections: array<string, mixed>, condensed: array<string, mixed>}
     */
    public function drafts(): array
    {
        $read = function (string $format): array {
            $sections = [];
            foreach (Format::SECTIONS[$format] as $type) {
                $sections[$type] = [
                    'type' => $type,
                    'content' => $this->text($type),
                    'authorOrigin' => $this->written[$type]['authorOrigin'] ?? 'user',
                ];
            }
            return $sections;
        };
        return ['sections' => $read(Format::FULL), 'condensed' => $read(Format::CONDENSED)];
    }

    /** @return array<string, string> The parts its format is checked on */
    public function draft(): array
    {
        $draft = ['title' => $this->title, 'scriptureReference' => $this->reference ?? ''];
        foreach (Format::SECTIONS[$this->format] as $type) {
            $draft[$type] = $this->text($type);
        }
        return $draft;
    }

    /**
     * What a card in the list shows.
     *
     * @return array<string, mixed>
     */
    public function card(string $firstMessage): array
    {
        $written = array_values(array_filter(
            Format::SECTIONS[$this->format],
            fn (string $type): bool => Text::trim($this->text($type)) !== '',
        ));
        return [
            ...$this->summary(),
            'excerpt' => $written === [] ? $firstMessage : Text::trim($this->text($written[0])),
            'preview' => $this->preview(),
            'written' => $written,
        ];
    }

    /** The author's own thoughts first; the passage only when there is nothing else. */
    private function preview(): string
    {
        $order = $this->format === Format::CONDENSED
            ? ['reflection', 'verse']
            : ['heart', 'application', 'testimony', 'content'];
        foreach ($order as $type) {
            $text = Text::trim($this->text($type));
            if ($text !== '') {
                return $type === 'content' || $type === 'verse' ? $this->withoutReference($text) : $text;
            }
        }
        return '';
    }

    /** "John 3:16 (NIV) — For God so loved" without the part the card already shows. */
    private function withoutReference(string $text): string
    {
        if ($this->reference === null || $this->reference === '') {
            return $text;
        }
        $pattern = '/^' . preg_quote(Text::trim($this->reference), '/')
            . '\s*(?:\([A-Za-z0-9 ]{2,20}\)|[A-Z]{2,10})?\s*[—–\-:]\s*/iu';
        $rest = Text::trim(Text::replace($pattern, '', $text));
        return $rest === '' ? $text : $rest;
    }
}
