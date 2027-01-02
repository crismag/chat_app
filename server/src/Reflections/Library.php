<?php

declare(strict_types=1);

namespace Chat\Reflections;

use Chat\Auth\Account;
use Chat\Bible\Books;
use Chat\Text;

/** Somebody's own reflections, filtered, sorted and cut into pages. */
final class Library
{
    public function __construct(private readonly Reflections $reflections)
    {
    }

    /** @return array<string, mixed> */
    public function page(?Account $owner, Filters $filters): array
    {
        $mine = $owner === null ? [] : $this->reflections->of($owner);
        $threads = $filters->needsThread() ? $this->reflections->thread($mine) : [];
        $found = array_values(array_filter($mine, static fn (Reflection $one): bool => $filters->match(
            $one,
            array_column($threads[$one->key] ?? [], 'content'),
        )));
        if ($filters->byTitle) {
            usort($found, static fn (Reflection $a, Reflection $b): int => Text::compare($a->title, $b->title));
        }

        /* A page past the end is the last page: an empty one reads as "you have nothing". */
        $pages = max(1, (int) ceil(count($found) / $filters->pageSize));
        $page = min($filters->page, $pages);
        $shown = array_slice($found, ($page - 1) * $filters->pageSize, $filters->pageSize);
        $threads = $this->reflections->thread($shown);

        return [
            'items' => array_map(
                static fn (Reflection $one): array => $one->card(self::firstWords($threads[$one->key] ?? [])),
                $shown,
            ),
            'total' => count($found),
            'page' => $page,
            'pageSize' => $filters->pageSize,
            'pageCount' => $pages,
            'tags' => self::tagCounts($mine),
            'books' => self::bookCounts($mine),
        ];
    }

    /** @param list<array{role: string, content: string}> $thread */
    private static function firstWords(array $thread): string
    {
        foreach ($thread as $message) {
            $text = Text::trim($message['content']);
            if ($message['role'] === 'user' && $text !== '') {
                return $text;
            }
        }
        return '';
    }

    /**
     * @param list<Reflection> $reflections
     * @return list<array{tag: string, label: string, count: int}>
     */
    private static function tagCounts(array $reflections): array
    {
        $counts = [];
        foreach ($reflections as $reflection) {
            foreach ($reflection->tags as $tag) {
                $counts[$tag['tag']] ??= ['tag' => $tag['tag'], 'label' => $tag['label'], 'count' => 0];
                $counts[$tag['tag']]['count']++;
            }
        }
        usort($counts, static fn (array $a, array $b): int => Text::compare($a['label'], $b['label']));
        return $counts;
    }

    /**
     * @param list<Reflection> $reflections
     * @return list<array{usfm: string, name: string, count: int}>
     */
    private static function bookCounts(array $reflections): array
    {
        $counts = [];
        foreach ($reflections as $reflection) {
            $code = Passage::read($reflection->reference)?->book;
            if ($code !== null) {
                $counts[$code] ??= ['usfm' => $code, 'name' => Books::code($code)->name ?? $code, 'count' => 0];
                $counts[$code]['count']++;
            }
        }
        usort($counts, static fn (array $a, array $b): int => Text::compare($a['name'], $b['name']));
        return $counts;
    }
}
