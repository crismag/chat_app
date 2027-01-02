<?php

declare(strict_types=1);

namespace Chat;

use PDOException;
use RuntimeException;

/**
 * Brings the database up to the version this code expects.
 *
 * Nobody runs a command after a deployment, so the first request does it. A
 * database lock means the second request waits for the first rather than
 * running the same change beside it.
 */
final class Migrator
{
    private const LOCK = 'chat_schema_migrations';

    public function __construct(
        private readonly Database $db,
        private readonly string $directory = __DIR__ . '/../migrations',
    ) {
    }

    /** @return list<string> The versions applied, oldest first. */
    public function migrate(): array
    {
        if ($this->pending() === []) {
            return [];
        }
        $lock = self::LOCK . ':' . $this->db->value('SELECT DATABASE()');
        if ((int) $this->db->value('SELECT GET_LOCK(?, 30)', [$lock]) !== 1) {
            throw new RuntimeException('Another request is still updating the database.');
        }
        try {
            $this->db->exec(
                'CREATE TABLE IF NOT EXISTS schema_migrations (
                   version VARCHAR(64) NOT NULL,
                   applied_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                   PRIMARY KEY (version)
                 ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci',
            );
            $applied = [];
            foreach ($this->pending() as $version) {
                $sql = (string) file_get_contents("{$this->directory}/{$version}.sql");
                foreach (self::statements($sql) as $statement) {
                    $this->db->exec($statement);
                }
                $this->db->run('INSERT INTO schema_migrations (version) VALUES (?)', [$version]);
                $applied[] = $version;
            }
            return $applied;
        } finally {
            $this->db->run('SELECT RELEASE_LOCK(?)', [$lock])->fetchAll();
        }
    }

    /** @return list<string> */
    private function pending(): array
    {
        try {
            $done = array_column($this->db->all('SELECT version FROM schema_migrations'), 'version');
        } catch (PDOException $error) {
            if (($error->errorInfo[1] ?? null) !== 1146) {
                throw $error;
            }
            $done = [];
        }
        return array_values(array_diff($this->versions(), $done));
    }

    /** @return list<string> */
    private function versions(): array
    {
        $files = glob("{$this->directory}/*.sql") ?: [];
        if ($files === []) {
            throw new RuntimeException('The database migrations are missing from this installation.');
        }
        sort($files);
        return array_map(static fn (string $file): string => basename($file, '.sql'), $files);
    }

    /** @return list<string> */
    private static function statements(string $sql): array
    {
        $sql = (string) preg_replace('/^\s*--.*$/m', '', $sql);
        $parts = array_map(trim(...), preg_split('/;\s*(?:\r?\n|$)/', $sql) ?: []);
        return array_values(array_filter($parts, static fn (string $part): bool => $part !== ''));
    }
}
