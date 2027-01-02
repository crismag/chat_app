<?php

declare(strict_types=1);

namespace Chat\Reflections;

use Chat\Bible\Books;
use Chat\Bible\Reference;
use Chat\Bible\ReferenceRefused;

/**
 * A reference read for searching, which is looser than looking one up: "John"
 * and "Psalm 23" are good things to search for.
 */
final class Passage
{
    private function __construct(
        public readonly string $book,
        private readonly ?int $chapter = null,
        private readonly ?int $verse = null,
        private readonly ?int $endVerse = null,
    ) {
    }

    public static function read(?string $raw): ?self
    {
        $text = Reference::tidy($raw ?? '');
        if ($text === '') {
            return null;
        }
        try {
            $exact = Reference::parse($text);
            return new self($exact->book->code, $exact->chapter, $exact->verse, $exact->endVerse);
        } catch (ReferenceRefused) {
            /* Perhaps a whole chapter, or a book. */
        }
        if (preg_match('/^(.+?)\s+([0-9]{1,3})$/Du', $text, $m)) {
            $book = Books::find($m[1]);
            if ($book !== null && (int) $m[2] >= 1 && (int) $m[2] <= $book->chapters) {
                return new self($book->code, (int) $m[2]);
            }
        }
        $book = Books::find($text);
        return $book === null ? null : new self($book->code);
    }

    /** Whether this stored reference is what the search asked for. */
    public function within(self $wanted): bool
    {
        if ($this->book !== $wanted->book || ($wanted->chapter !== null && $this->chapter !== $wanted->chapter)) {
            return false;
        }
        if ($wanted->verse === null) {
            return true;
        }
        $from = $this->verse ?? 1;
        return $wanted->verse <= ($this->endVerse ?? $from) && ($wanted->endVerse ?? $wanted->verse) >= $from;
    }
}
