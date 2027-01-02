<?php

declare(strict_types=1);

namespace Chat\Reflections;

use Chat\Bible\Books;
use Chat\Http\Ctx;
use Chat\Tags\Hashtags;
use Chat\Text;
use InvalidArgumentException;

/** What somebody asked to see of their own reflections. */
final class Filters
{
    private const PAGE_SIZES = [10, 20, 50, 100];
    /** Searching Content also finds a condensed reflection's verse, and so on. */
    private const SECTIONS = [
        'content' => ['content', 'verse'],
        'heart' => ['heart', 'reflection'],
        'application' => ['application'],
        'testimony' => ['testimony'],
        'verse' => ['verse'],
        'reflection' => ['reflection'],
    ];

    private function __construct(
        private readonly string $words,
        private readonly string $status,
        private readonly string $visibility,
        public readonly bool $byTitle,
        public readonly int $page,
        public readonly int $pageSize,
        private readonly ?string $from,
        private readonly ?string $to,
        private readonly ?string $section,
        private readonly ?string $tag,
        private readonly ?Passage $book,
    ) {
    }

    /** @throws InvalidArgumentException with the sentence to show */
    public static function read(Ctx $c): self
    {
        $given = static function (string $name) use ($c): ?string {
            $value = Text::trim($c->query($name) ?? '');
            return $value === '' ? null : $value;
        };
        $days = [];
        foreach (['from', 'to'] as $name) {
            $days[$name] = $given($name);
            if ($days[$name] !== null && !preg_match('/^[0-9]{4}-[0-9]{2}-[0-9]{2}$/D', $days[$name])) {
                throw new InvalidArgumentException("{$name} must be a calendar date, for example 2026-01-31.");
            }
        }
        $section = $given('section');
        if ($section !== null && !isset(self::SECTIONS[$section])) {
            throw new InvalidArgumentException('section must be one of the C.H.A.T. or Condensed fields.');
        }
        $typedBook = $given('book');
        $book = null;
        if ($typedBook !== null) {
            $code = Passage::read($typedBook)->book ?? Books::find($typedBook)?->code;
            $book = $code === null ? null : Passage::read(Books::code($code)?->name);
            if ($book === null) {
                throw new InvalidArgumentException('book must be a book of the Bible, for example John or PSA.');
            }
        }
        $pageSize = (int) ($c->query('pageSize') ?? 0);
        return new self(
            Text::lower($given('q') ?? ''),
            in_array($c->query('status'), ['draft', 'complete'], true) ? $c->query('status') : 'all',
            in_array($c->query('visibility'), ['private', 'shared'], true) ? $c->query('visibility') : 'all',
            $c->query('sort') === 'title',
            max(1, (int) ($c->query('page') ?? 1)),
            in_array($pageSize, self::PAGE_SIZES, true) ? $pageSize : 20,
            $days['from'],
            $days['to'],
            $section,
            Hashtags::parse([$given('tag') ?? ''])[0] ?? null,
            $book,
        );
    }

    /** Whether the answer depends on what was said in the thread beside it. */
    public function needsThread(): bool
    {
        return $this->words !== '' || $this->tag !== null;
    }

    /** @param list<string> $thread */
    public function match(Reflection $reflection, array $thread): bool
    {
        $day = substr($reflection->updatedAt, 0, 10);
        return ($this->status === 'all'
                || ($this->status === 'complete') === (Format::missing($reflection->format, $reflection->draft()) === []))
            && ($this->visibility === 'all' || $this->visibility === $reflection->visibility)
            && ($this->from === null || $day >= $this->from)
            && ($this->to === null || $day <= $this->to)
            && ($this->section === null || self::hasWriting($reflection, $this->section))
            && ($this->tag === null || in_array($this->tag, self::tags($reflection, $thread), true))
            && ($this->book === null || (Passage::read($reflection->reference)?->within($this->book) ?? false))
            && ($this->words === '' || $this->mentions($reflection, $thread));
    }

    private static function hasWriting(Reflection $reflection, string $section): bool
    {
        foreach (self::SECTIONS[$section] as $type) {
            if (Text::trim($reflection->text($type)) !== '') {
                return true;
            }
        }
        return false;
    }

    /**
     * The tags put on a reflection, and the #tags written inside it.
     *
     * @param list<string> $thread
     * @return list<string>
     */
    private static function tags(Reflection $reflection, array $thread): array
    {
        $writing = implode("\n", [...array_column($reflection->written, 'content'), ...$thread]);
        preg_match_all('/#[\p{L}\p{N}][\p{L}\p{N}_-]*/u', $writing, $found);
        return [
            ...Hashtags::parse(array_column($reflection->tags, 'tag')),
            ...Hashtags::parse($found[0]),
        ];
    }

    /** @param list<string> $thread */
    private function mentions(Reflection $reflection, array $thread): bool
    {
        $everything = implode("\n", [
            $reflection->title,
            $reflection->reference ?? '',
            ...$thread,
            ...array_column($reflection->written, 'content'),
            ...array_column($reflection->tags, 'label'),
        ]);
        if (str_contains(Text::lower($everything), $this->words)) {
            return true;
        }
        $wanted = Passage::read($this->words);
        return $wanted !== null && (Passage::read($reflection->reference)?->within($wanted) ?? false);
    }
}
