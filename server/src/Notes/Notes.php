<?php

declare(strict_types=1);

namespace Chat\Notes;

use Chat\Auth\Account;
use Chat\Database;
use Chat\Ids;
use Chat\Time;

/**
 * Private notes. Every query names the owner, so a note that is missing and a
 * note that is somebody else's are the same answer: null.
 */
final class Notes
{
    public const VIEWS = ['active', 'archived', 'trash'];
    private const COLUMNS = 'public_uuid, title, body, is_pinned, is_archived, created_at, updated_at, deleted_at';

    public function __construct(private readonly Database $db)
    {
    }

    /** @return array<string, mixed> */
    public function create(Account $owner, NoteInput $input): array
    {
        $id = Ids::uuid();
        $now = Time::stored(Time::now());
        $this->db->run(
            'INSERT INTO notes (public_uuid, user_id, title, body, is_pinned, is_archived, created_at, updated_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?)',
            [
                $id, $owner->key, $input->title ?? '', $input->body ?? '',
                $input->pinned ?? false, $input->archived ?? false, $now, $now,
            ],
        );
        return $this->get($owner, $id) ?? throw new \LogicException('The note was not saved.');
    }

    /** @return array<string, mixed>|null */
    public function get(Account $owner, string $id): ?array
    {
        $row = $this->db->one(
            'SELECT ' . self::COLUMNS . ' FROM notes WHERE public_uuid = ? AND user_id = ?',
            [$id, $owner->key],
        );
        return $row === null ? null : self::shown($row);
    }

    /** @return list<array<string, mixed>> */
    public function search(Account $owner, string $view, string $text): array
    {
        $sql = 'SELECT ' . self::COLUMNS . ' FROM notes WHERE user_id = ?';
        $params = [$owner->key];
        if ($view === 'trash') {
            $sql .= ' AND deleted_at IS NOT NULL';
        } else {
            $sql .= ' AND deleted_at IS NULL AND is_archived = ?';
            $params[] = $view === 'archived';
        }
        if ($text !== '') {
            $pattern = '%' . addcslashes($text, '\\%_') . '%';
            $sql .= ' AND (title LIKE ? OR body LIKE ?)';
            array_push($params, $pattern, $pattern);
        }
        $rows = $this->db->all($sql . ' ORDER BY is_pinned DESC, updated_at DESC, id DESC', $params);
        return array_map(self::shown(...), $rows);
    }

    /**
     * Everything, trash included: this is what a backup is made from.
     *
     * @return list<array<string, mixed>>
     */
    public function everything(Account $owner): array
    {
        return array_map(self::shown(...), $this->db->all(
            'SELECT ' . self::COLUMNS . ' FROM notes WHERE user_id = ? ORDER BY updated_at DESC, id DESC',
            [$owner->key],
        ));
    }

    /** @return array<string, mixed>|null */
    public function update(Account $owner, string $id, NoteInput $input): ?array
    {
        $this->db->run(
            'UPDATE notes SET title = COALESCE(?, title), body = COALESCE(?, body),
                    is_pinned = COALESCE(?, is_pinned), is_archived = COALESCE(?, is_archived), updated_at = ?
              WHERE public_uuid = ? AND user_id = ?',
            [
                $input->title, $input->body, $input->pinned, $input->archived,
                Time::stored(Time::now()), $id, $owner->key,
            ],
        );
        return $this->get($owner, $id);
    }

    /** @return array<string, mixed>|null */
    public function trash(Account $owner, string $id): ?array
    {
        $now = Time::stored(Time::now());
        $changed = $this->db->run(
            'UPDATE notes SET is_pinned = 0, deleted_at = ?, updated_at = ?
              WHERE public_uuid = ? AND user_id = ? AND deleted_at IS NULL',
            [$now, $now, $id, $owner->key],
        )->rowCount();
        return $changed === 0 ? null : $this->get($owner, $id);
    }

    /** @return array<string, mixed>|null */
    public function restore(Account $owner, string $id): ?array
    {
        $changed = $this->db->run(
            'UPDATE notes SET deleted_at = NULL, updated_at = ?
              WHERE public_uuid = ? AND user_id = ? AND deleted_at IS NOT NULL',
            [Time::stored(Time::now()), $id, $owner->key],
        )->rowCount();
        return $changed === 0 ? null : $this->get($owner, $id);
    }

    /**
     * @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    private static function shown(array $row): array
    {
        return [
            'id' => $row['public_uuid'],
            'title' => $row['title'],
            'body' => $row['body'],
            'pinned' => (bool) $row['is_pinned'],
            'archived' => (bool) $row['is_archived'],
            'createdAt' => Time::iso($row['created_at']),
            'updatedAt' => Time::iso($row['updated_at']),
            'deletedAt' => Time::iso($row['deleted_at']),
        ];
    }
}
