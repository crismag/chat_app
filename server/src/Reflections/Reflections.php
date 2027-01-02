<?php

declare(strict_types=1);

namespace Chat\Reflections;

use Chat\Auth\Account;
use Chat\Database;
use Chat\Ids;
use Chat\Time;

/**
 * Where reflections live. Reading one always names its owner, so somebody
 * else's reflection is as absent as one that never existed.
 */
final class Reflections
{
    public function __construct(private readonly Database $db)
    {
    }

    public function create(
        Account $owner,
        string $format,
        string $title,
        ?string $reference,
    ): Reflection {
        $id = Ids::uuid();
        $now = Time::stored(Time::now());
        $this->db->run(
            'INSERT INTO conversations (public_uuid, user_id, format, title, scripture_reference, created_at, updated_at)
             VALUES (?, ?, ?, ?, ?, ?, ?)',
            [$id, $owner->key, $format, $title, $reference, $now, $now],
        );
        return $this->find($owner, $id) ?? throw new \LogicException('The reflection was not saved.');
    }

    /** @param bool $toChange Inside a transaction: nobody else may change it until that ends */
    public function find(Account $owner, string $id, bool $toChange = false): ?Reflection
    {
        $row = $this->db->one(
            'SELECT * FROM conversations WHERE public_uuid = ? AND user_id = ?' . ($toChange ? ' FOR UPDATE' : ''),
            [$id, $owner->key],
        );
        if ($row === null) {
            return null;
        }
        $sections = $this->db->all(
            'SELECT conversation_id, type, content, author_origin FROM conversation_sections WHERE conversation_id = ?',
            [$row['id']],
        );
        return Reflection::fromRow($row, self::byReflection($sections)[$row['id']] ?? []);
    }

    /** @return list<Reflection> Everything one person wrote, newest first */
    public function of(Account $owner): array
    {
        $sections = self::byReflection($this->db->all(
            'SELECT s.conversation_id, s.type, s.content, s.author_origin
               FROM conversation_sections s JOIN conversations c ON c.id = s.conversation_id
              WHERE c.user_id = ?',
            [$owner->key],
        ));
        return array_map(
            static fn (array $row): Reflection => Reflection::fromRow($row, $sections[$row['id']] ?? []),
            $this->db->all(
                'SELECT * FROM conversations WHERE user_id = ? ORDER BY updated_at DESC, id DESC',
                [$owner->key],
            ),
        );
    }

    /** @param list<array{tag: string, label: string}> $tags */
    public function describe(
        Reflection $reflection,
        string $format,
        string $title,
        ?string $reference,
        array $tags,
    ): void {
        $this->db->run(
            'UPDATE conversations SET format = ?, title = ?, scripture_reference = ?, tags = ?, updated_at = ? WHERE id = ?',
            [
                $format, $title, $reference,
                json_encode($tags, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
                Time::stored(Time::now()), $reflection->key,
            ],
        );
    }

    public function setVisibility(Reflection $reflection, string $visibility): void
    {
        $this->db->run(
            'UPDATE conversations SET visibility = ?, updated_at = ? WHERE id = ?',
            [$visibility, Time::stored(Time::now()), $reflection->key],
        );
    }

    /** Writes one section and leaves the others alone. */
    public function write(Reflection $reflection, string $section, string $text, string $origin): void
    {
        $this->db->transaction(function () use ($reflection, $section, $text, $origin): void {
            $this->touch($reflection);
            $this->db->run(
                'INSERT INTO conversation_sections (conversation_id, type, content, author_origin) VALUES (?, ?, ?, ?)
                 ON DUPLICATE KEY UPDATE content = VALUES(content), author_origin = VALUES(author_origin)',
                [$reflection->key, $section, $text, $origin],
            );
        });
    }

    /** Its messages and sections are part of it and go with it. */
    public function delete(Reflection $reflection): void
    {
        $this->db->run('DELETE FROM conversations WHERE id = ?', [$reflection->key]);
    }

    /** @return list<array<string, mixed>> */
    public function messages(Reflection $reflection): array
    {
        return array_map(static fn (array $row): array => [
            'id' => $row['public_uuid'],
            'conversationId' => $reflection->id,
            'role' => $row['role'],
            'content' => $row['content'],
            'originalContent' => $row['original_content'],
            'authorOrigin' => $row['author_origin'],
            'createdAt' => Time::iso($row['created_at']),
            'draftText' => $row['draft_text'],
            'draftSection' => $row['draft_section'],
        ], $this->db->all(
            'SELECT * FROM conversation_messages WHERE conversation_id = ? ORDER BY position, id',
            [$reflection->key],
        ));
    }

    /** @return array<string, mixed> */
    public function say(Reflection $reflection, string $role, string $text, string $origin): array
    {
        $message = [
            'id' => Ids::uuid(),
            'conversationId' => $reflection->id,
            'role' => $role,
            'content' => $text,
            'originalContent' => $text,
            'authorOrigin' => $origin,
            'createdAt' => Time::now(),
        ];
        $this->db->transaction(function () use ($reflection, $message): void {
            /* Takes the row, so two messages at once cannot claim one position. */
            $this->touch($reflection);
            $last = $this->db->value(
                'SELECT COALESCE(MAX(position) + 1, 0) FROM conversation_messages WHERE conversation_id = ?',
                [$reflection->key],
            );
            $this->db->run(
                'INSERT INTO conversation_messages
                   (public_uuid, conversation_id, position, role, content, original_content, author_origin, created_at)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?)',
                [
                    $message['id'], $reflection->key, (int) $last, $message['role'], $message['content'],
                    $message['originalContent'], $message['authorOrigin'], Time::stored($message['createdAt']),
                ],
            );
        });
        return $message;
    }

    /**
     * What was said beside each reflection, in order.
     *
     * @param list<Reflection> $reflections
     * @return array<int, list<array{role: string, content: string}>> By the reflection's key
     */
    public function thread(array $reflections): array
    {
        $said = [];
        foreach (array_chunk($reflections, 500) as $some) {
            $keys = array_map(static fn (Reflection $reflection): int => $reflection->key, $some);
            $marks = implode(', ', array_fill(0, count($keys), '?'));
            $rows = $this->db->all(
                "SELECT conversation_id, role, content FROM conversation_messages
                  WHERE conversation_id IN ({$marks}) ORDER BY conversation_id, position, id",
                $keys,
            );
            foreach ($rows as $row) {
                $said[(int) $row['conversation_id']][] = ['role' => $row['role'], 'content' => $row['content']];
            }
        }
        return $said;
    }

    private function touch(Reflection $reflection): void
    {
        $this->db->run(
            'UPDATE conversations SET updated_at = ? WHERE id = ?',
            [Time::stored(Time::now()), $reflection->key],
        );
    }

    /**
     * @param list<array<string, mixed>> $rows
     * @return array<int, array<string, array{content: string, authorOrigin: string}>>
     */
    private static function byReflection(array $rows): array
    {
        $sections = [];
        foreach ($rows as $row) {
            $sections[(int) $row['conversation_id']][(string) $row['type']] = [
                'content' => (string) $row['content'],
                'authorOrigin' => (string) $row['author_origin'],
            ];
        }
        return $sections;
    }
}
