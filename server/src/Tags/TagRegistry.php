<?php

declare(strict_types=1);

namespace Chat\Tags;

use Chat\Auth\Account;
use Chat\Database;
use Chat\Ids;
use Chat\Time;

/**
 * Every tag, and who has used it.
 *
 * A count is a fact about people, so there are two. `public_count` counts use
 * on shared writing and is the only reason a tag is offered to a stranger.
 * `user_tag_usage` counts one person's own use, private writing included, and
 * is only ever read for that person.
 */
final class TagRegistry
{
    public const MOST_SUGGESTIONS = 5;

    public function __construct(private readonly Database $db)
    {
    }

    /** @param list<array{tag: string, label: string}> $tags Already checked */
    public function record(Account $user, array $tags, bool $shared): void
    {
        $now = Time::stored(Time::now());
        /* One order for everybody, so two saves cannot wait for each other. */
        usort($tags, static fn (array $a, array $b): int => $a['tag'] <=> $b['tag']);
        $this->db->transaction(function () use ($user, $tags, $shared, $now): void {
            foreach ($tags as ['tag' => $tag, 'label' => $label]) {
                /* The first person to use a word decides how it is written. */
                $this->db->run(
                    'INSERT INTO tags (public_uuid, normalized_name, display_name, created_at, last_used_at)
                     VALUES (?, ?, ?, ?, ?) ON DUPLICATE KEY UPDATE last_used_at = VALUES(last_used_at)',
                    [Ids::uuid(), $tag, $label, $now, $now],
                );
                $row = $this->db->one('SELECT id, status FROM tags WHERE normalized_name = ?', [$tag]);
                if ($row === null || $row['status'] === 'blocked') {
                    continue;
                }
                if ($shared) {
                    $this->db->run('UPDATE tags SET public_count = public_count + 1 WHERE id = ?', [$row['id']]);
                }
                $this->db->run(
                    'INSERT INTO user_tag_usage (user_id, tag_id, usage_count, last_used_at) VALUES (?, ?, 1, ?)
                     ON DUPLICATE KEY UPDATE usage_count = usage_count + 1, last_used_at = VALUES(last_used_at)',
                    [$user->key, $row['id'], $now],
                );
            }
        });
    }

    /**
     * Tags that begin with what was typed: the exact word first, then this
     * person's own, then what others have shared.
     *
     * @return list<array{tag: string, label: string}>
     */
    public function suggest(?Account $user, string $query, int $limit): array
    {
        if ($query === '') {
            return [];
        }
        /* A tag is letters and digits only, so the pattern needs no escaping. */
        $prefix = $query . '%';
        $mine = $user === null ? [] : $this->db->all(
            "SELECT t.normalized_name, t.display_name, t.public_count, u.usage_count, u.last_used_at
               FROM user_tag_usage u JOIN tags t ON t.id = u.tag_id
              WHERE u.user_id = ? AND t.status = 'active' AND t.normalized_name LIKE ?
              ORDER BY u.usage_count DESC LIMIT 20",
            [$user->key, $prefix],
        );
        $shared = $this->db->all(
            "SELECT normalized_name, display_name, public_count, 0 AS usage_count, last_used_at
               FROM tags
              WHERE status = 'active' AND public_count > 0 AND normalized_name LIKE ?
              ORDER BY public_count DESC LIMIT 20",
            [$prefix],
        );
        $found = array_column($mine, null, 'normalized_name') + array_column($shared, null, 'normalized_name');
        usort($found, static fn (array $a, array $b): int => [
            self::score($b, $query), $b['last_used_at'], $a['normalized_name'],
        ] <=> [
            self::score($a, $query), $a['last_used_at'], $b['normalized_name'],
        ]);
        return array_map(
            static fn (array $row): array => ['tag' => $row['normalized_name'], 'label' => $row['display_name']],
            array_slice($found, 0, $limit),
        );
    }

    /** @param array<string, mixed> $row */
    private static function score(array $row, string $query): int
    {
        $used = (int) $row['usage_count'];
        return ($row['normalized_name'] === $query ? 10_000 : 1_000)
            + ($used > 0 ? 500 + 10 * min($used, 20) : 0)
            + min((int) $row['public_count'], 200);
    }
}
