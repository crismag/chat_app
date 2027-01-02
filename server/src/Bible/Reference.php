<?php

declare(strict_types=1);

namespace Chat\Bible;

use Chat\Text;

/** "John 3:16–18" read as JHN.3.16-18. */
final class Reference
{
    /** A little above Psalm 119's 176. The provider decides what really exists. */
    private const HIGHEST_VERSE = 200;

    private function __construct(
        public readonly Book $book,
        public readonly int $chapter,
        public readonly int $verse,
        public readonly int $endVerse,
    ) {
    }

    /** @throws ReferenceRefused */
    public static function parse(mixed $raw): self
    {
        if (!is_string($raw) || Text::trim($raw) === '') {
            throw new ReferenceRefused('Enter a Bible reference, for example John 3:16.');
        }
        $text = self::tidy($raw);
        if (Text::length($text) > 60) {
            throw new ReferenceRefused('That is longer than a Bible reference. Try something like John 3:16.');
        }
        $found = preg_match(
            '/^([1-3]?[A-Z]{2,3})\.([0-9]{1,3})\.([0-9]{1,3})(?:-([0-9]{1,3}))?$/D',
            str_replace(' ', '', strtoupper($text)),
            $m,
        ) || preg_match('/^(.+?)\s*([0-9]{1,3})\s*:\s*([0-9]{1,3})(?:\s*-\s*([0-9]{1,3}))?$/Du', $text, $m);
        if (!$found) {
            throw new ReferenceRefused(
                '“' . self::echoed($raw) . '” is not a reference we recognise. Use a book, chapter and verse — for example John 3:16 or Romans 8:28.',
            );
        }
        $book = Books::find($m[1]);
        if ($book === null) {
            throw new ReferenceRefused('We do not know a book of the Bible called “' . self::echoed($m[1]) . '”.');
        }
        $chapter = (int) $m[2];
        $verse = (int) $m[3];
        $end = isset($m[4]) ? (int) $m[4] : $verse;
        $problem = match (true) {
            $chapter < 1 => "Chapter numbers start at 1, so {$book->name} {$m[2]} does not exist.",
            $chapter > $book->chapters => "{$book->name} has {$book->chapters} chapter"
                . ($book->chapters === 1 ? '' : 's') . ", so {$book->name} {$chapter} does not exist.",
            $verse < 1 => 'Verse numbers start at 1.',
            max($verse, $end) > self::HIGHEST_VERSE => 'That verse number is too high to be a verse.',
            $end < $verse => "{$book->name} {$chapter}:{$verse}-{$end} runs backwards. Put the lower verse first.",
            default => null,
        };
        if ($problem !== null) {
            throw new ReferenceRefused($problem);
        }
        return new self($book, $chapter, $verse, $end);
    }

    /** The provider's name for it: JHN.3.16-18. */
    public function usfm(): string
    {
        return "{$this->book->code}.{$this->chapter}.{$this->verses()}";
    }

    /** The reader's name for it: John 3:16-18. */
    public function human(): string
    {
        return "{$this->book->name} {$this->chapter}:{$this->verses()}";
    }

    public function count(): int
    {
        return $this->endVerse - $this->verse + 1;
    }

    /** People paste references with long dashes, odd colons and hard spaces. */
    public static function tidy(string $raw): string
    {
        $plain = Text::replace('/[\x{2010}-\x{2015}\x{2212}]/u', '-', $raw);
        $plain = Text::replace('/[\x{FF1A}\x{2236}\x{02D0}]/u', ':', $plain);
        return Text::trim(Text::spaces($plain));
    }

    private function verses(): string
    {
        return $this->endVerse === $this->verse ? (string) $this->verse : "{$this->verse}-{$this->endVerse}";
    }

    /** What they typed, short enough and plain enough to quote back. */
    private static function echoed(string $raw): string
    {
        $clean = Text::trim(str_replace(['<', '>', '&', '"', "'", '`'], '', $raw));
        return Text::length($clean) > 30 ? Text::cut($clean, 30) . '…' : $clean;
    }
}
