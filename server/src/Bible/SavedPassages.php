<?php

declare(strict_types=1);

namespace Chat\Bible;

use Chat\Auth\Account;
use Chat\Database;
use Chat\Reflections\Reflection;

/**
 * At most one passage for each reflection, kept as it was first read. It is
 * never fetched again: that is how an old reflection would change its Bible.
 */
final class SavedPassages
{
    public function __construct(private readonly Database $db)
    {
    }

    public function of(Reflection $reflection): ?SavedPassage
    {
        $row = $this->db->one('SELECT * FROM reflection_passages WHERE reflection_id = ?', [$reflection->key]);
        return $row === null ? null : SavedPassage::fromRow($row);
    }

    /** @return array<int, SavedPassage> By the reflection's key */
    public function everything(Account $owner): array
    {
        $rows = $this->db->all(
            'SELECT p.* FROM reflection_passages p JOIN conversations c ON c.id = p.reflection_id WHERE c.user_id = ?',
            [$owner->key],
        );
        return array_map(SavedPassage::fromRow(...), array_column($rows, null, 'reflection_id'));
    }

    public function save(Reflection $reflection, SavedPassage $passage): void
    {
        $row = $passage->row();
        $columns = implode(', ', array_keys($row));
        $marks = implode(', ', array_fill(0, count($row), '?'));
        $this->db->run(
            "REPLACE INTO reflection_passages (reflection_id, {$columns}) VALUES (?, {$marks})",
            [$reflection->key, ...array_values($row)],
        );
    }

    public function remove(Reflection $reflection): void
    {
        $this->db->run('DELETE FROM reflection_passages WHERE reflection_id = ?', [$reflection->key]);
    }
}
