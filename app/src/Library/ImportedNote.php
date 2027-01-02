<?php

declare(strict_types=1);

namespace Chat\Library;

use Chat\Notes\NoteInput;
use Chat\Text;
use Chat\Time;

/** A note read from a file. */
final class ImportedNote
{
    public function __construct(
        public readonly string $title,
        public readonly string $body,
        public readonly bool $pinned = false,
        public readonly bool $archived = false,
        public readonly bool $deleted = false,
    ) {
    }

    /** @param array<mixed> $item */
    public static function fromJson(array $item): self
    {
        $title = $item['title'] ?? null;
        $body = $item['body'] ?? $item['text'] ?? $item['content'] ?? null;
        $deletedAt = $item['deletedAt'] ?? null;
        return new self(
            is_string($title) ? $title : '',
            is_string($body) ? $body : '',
            ($item['pinned'] ?? null) === true,
            ($item['archived'] ?? null) === true,
            ($item['deleted'] ?? null) === true || (is_string($deletedAt) && Time::read($deletedAt) !== null),
        );
    }

    public function isEmpty(): bool
    {
        return Text::trim($this->title . $this->body) === '';
    }

    public function problem(): ?string
    {
        foreach (
            [['Title', $this->title, NoteInput::TITLE_MAXIMUM], ['Body', $this->body, NoteInput::BODY_MAXIMUM]] as [$name, $text, $maximum]
        ) {
            $over = Text::length($text) - $maximum;
            if ($over > 0) {
                return "{$name} is {$over} characters over its maximum of {$maximum}.";
            }
        }
        return null;
    }
}
