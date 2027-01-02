<?php

declare(strict_types=1);

namespace Chat\Auth;

use Chat\Database;

/**
 * Moves everything a guest made into the account they signed in to.
 *
 * A table missing from these lists is work left behind under an account nobody
 * can open, so GuestMergeTest reads the schema and fails when a new column
 * points at users and is named neither here nor there.
 */
final class GuestMerge
{
    /** Owner columns where the guest's rows can simply change hands. */
    public const MOVE = [
        'conversations' => ['user_id'],
        'reflections' => ['user_id'],
        'notes' => ['user_id'],
        'publications' => ['author_user_id', 'hidden_by_user_id'],
        'communities' => ['created_by_user_id'],
        'share_events' => ['user_id'],
        'publication_reports' => ['reporter_user_id'],
        'profile_reports' => ['reporter_user_id', 'subject_user_id'],
        'studio_image_assets' => ['user_id'],
        'ai_usage_events' => ['user_id'],
        'messaging_threads' => ['created_by_user_id'],
        'messaging_messages' => ['sender_user_id'],
        'messaging_requests' => ['sender_user_id', 'recipient_user_id'],
    ];

    /**
     * Tables where both may already have the same row: [owner column, the rest
     * of the key]. The account's own row wins and the guest's is dropped.
     */
    public const MOVE_ONCE = [
        'publication_reactions' => [['user_id', 'publication_id']],
        'publication_saves' => [['user_id', 'publication_id']],
        'publication_hides' => [['user_id', 'publication_id']],
        'community_members' => [['user_id', 'community_id']],
        'messaging_thread_members' => [['user_id', 'thread_id']],
        'messaging_contacts' => [['user_id', 'contact_user_id'], ['contact_user_id', 'user_id']],
        'messaging_message_hides' => [['user_id', 'message_id']],
        'messaging_reactions' => [['user_id', 'message_id']],
        'author_mutes' => [['user_id', 'muted_user_id'], ['muted_user_id', 'user_id']],
        'profile_blocks' => [['blocker_user_id', 'blocked_user_id'], ['blocked_user_id', 'blocker_user_id']],
    ];

    /** One row for each person. The account keeps its own if it has one. */
    public const ONE_EACH = [
        'profiles', 'profile_avatars', 'profile_preferences', 'messaging_preferences', 'user_settings',
    ];

    public function __construct(private readonly Database $db, private readonly Sessions $sessions)
    {
    }

    /** @return int How many reflections moved. */
    public function merge(Account $guest, Account $into): int
    {
        if ($guest->key === $into->key || !$guest->isGuest()) {
            return 0;
        }
        return $this->db->transaction(function () use ($guest, $into): int {
            $from = $guest->key;
            $to = $into->key;
            $moved = (int) $this->db->value('SELECT COUNT(*) FROM conversations WHERE user_id = ?', [$from]);

            foreach (self::MOVE as $table => $columns) {
                foreach ($columns as $column) {
                    $this->move($table, $column, $from, $to);
                }
            }
            $this->move('community_members', 'invited_by_user_id', $from, $to);
            foreach (self::MOVE_ONCE as $table => $pairs) {
                foreach ($pairs as [$owner, $other]) {
                    $this->db->run(
                        "DELETE guest FROM {$table} guest
                           JOIN {$table} kept ON kept.{$other} = guest.{$other} AND kept.{$owner} = ?
                          WHERE guest.{$owner} = ?",
                        [$to, $from],
                    );
                    $this->move($table, $owner, $from, $to);
                }
            }
            /* Nobody ends up muting, blocking or befriending themselves. */
            $this->db->run('DELETE FROM author_mutes WHERE user_id = muted_user_id');
            $this->db->run('DELETE FROM profile_blocks WHERE blocker_user_id = blocked_user_id');
            $this->db->run('DELETE FROM messaging_contacts WHERE user_id = contact_user_id');

            foreach (self::ONE_EACH as $table) {
                if ($this->db->value("SELECT 1 FROM {$table} WHERE user_id = ?", [$to]) === null) {
                    $this->move($table, 'user_id', $from, $to);
                }
                $this->db->run("DELETE FROM {$table} WHERE user_id = ?", [$from]);
            }
            $this->addUp($from, $to);

            $this->sessions->revokeEverythingFor($from);
            $this->db->run(
                "UPDATE users SET merged_into_user_id = ?, status = 'MERGED' WHERE id = ?",
                [$to, $from],
            );
            return $moved;
        });
    }

    private function move(string $table, string $column, int $from, int $to): void
    {
        /* Changing hands is not an edit: where a table stamps updated_at itself, it is held still. */
        $keep = $this->db->value(
            "SELECT 1 FROM information_schema.columns
              WHERE table_schema = DATABASE() AND table_name = ? AND column_name = 'updated_at'",
            [$table],
        ) === null ? '' : ', updated_at = updated_at';
        $this->db->run("UPDATE {$table} SET {$column} = ?{$keep} WHERE {$column} = ?", [$to, $from]);
    }

    /** Running totals are added together rather than one replacing the other. */
    private function addUp(int $from, int $to): void
    {
        $this->db->run(
            'INSERT INTO user_tag_usage (user_id, tag_id, usage_count, last_used_at)
             SELECT ?, g.tag_id, g.usage_count, g.last_used_at FROM user_tag_usage g WHERE g.user_id = ?
             ON DUPLICATE KEY UPDATE
               usage_count = user_tag_usage.usage_count + VALUES(usage_count),
               last_used_at = GREATEST(user_tag_usage.last_used_at, VALUES(last_used_at))',
            [$to, $from],
        );
        $this->db->run('DELETE FROM user_tag_usage WHERE user_id = ?', [$from]);
        $sums = ['request_count', 'input_tokens', 'output_tokens', 'total_tokens', 'image_generation_count', 'estimated_cost'];
        $columns = implode(', ', $sums);
        $added = implode(', ', array_map(
            static fn (string $name): string => "{$name} = ai_usage_daily.{$name} + VALUES({$name})",
            $sums,
        ));
        $this->db->run(
            "INSERT INTO ai_usage_daily (user_id, usage_date, {$columns})
             SELECT ?, g.usage_date, " . implode(', ', array_map(static fn (string $n): string => "g.{$n}", $sums)) . "
               FROM ai_usage_daily g WHERE g.user_id = ?
             ON DUPLICATE KEY UPDATE {$added}",
            [$to, $from],
        );
        $this->db->run('DELETE FROM ai_usage_daily WHERE user_id = ?', [$from]);
    }
}
