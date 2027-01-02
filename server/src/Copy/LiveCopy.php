<?php

declare(strict_types=1);

namespace Chat\Copy;

use Chat\Database;
use Chat\Migrator;
use Chat\Time;
use PDO;
use PDOException;
use Throwable;

/**
 * Fills an empty database with everything the Node API holds: the accounts in
 * its MariaDB and the content in its SQLite file.
 *
 * - Both sources are only read.
 * - The destination must be empty, so this can never write over anybody's work.
 * - Anything it does not recognise stops it, rather than being dropped quietly.
 * - It is one transaction. Every row is read back and compared with what was
 *   there before, and a copy that is not exact is not kept.
 */
final class LiveCopy
{
    /** Copied as they are. `users` first: everything else belongs to one. */
    private const ACCOUNT_TABLES = [
        'users', 'user_identities', 'local_credentials', 'user_settings', 'user_sessions',
        'account_installations', 'guest_name_sequences', 'password_resets', 'ai_usage_events', 'ai_usage_daily',
    ];

    /** The application's own bookkeeping, which is nobody's data. */
    private const BOOKKEEPING = ['schema_migrations', 'rate_limits', 'cache_entries'];

    private readonly PDO $content;
    /** @var array<string, array<string, int>> The new number of each public id, by kind. */
    private array $numbers = [];

    public function __construct(
        string $contentFile,
        private readonly Database $accounts,
        private readonly Database $into,
    ) {
        if (!is_file($contentFile)) {
            throw new CannotCopy("There is no file at {$contentFile}.");
        }
        $this->content = new PDO("sqlite:{$contentFile}", null, null, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::SQLITE_ATTR_OPEN_FLAGS => PDO::SQLITE_OPEN_READONLY,
        ]);
    }

    /**
     * @param bool $leaveOut Keep the copy even when some rows had to be left out.
     * @return list<CopiedTable>
     */
    public function run(bool $leaveOut = false): array
    {
        $this->refuseUnlessEmpty();
        (new Migrator($this->into))->migrate();

        /* One moment of each source, whatever is written there meanwhile. */
        $this->accounts->exec('START TRANSACTION WITH CONSISTENT SNAPSHOT, READ ONLY');
        $this->content->beginTransaction();
        try {
            $this->refuseTheUnknown();
            return $this->into->transaction(function () use ($leaveOut): array {
                /* Somebody may have arrived since. Anybody later still is not in the way: the copy does not see them. */
                $this->refuseUnlessEmpty();
                $report = [];
                foreach (self::ACCOUNT_TABLES as $table) {
                    $report[] = $this->copyAccounts($table);
                }
                foreach ($this->into->all('SELECT id, public_uuid FROM users') as $user) {
                    $this->numbers['user'][(string) $user['public_uuid']] = (int) $user['id'];
                }
                foreach (ContentTables::ALL as [$from, $to, $columns]) {
                    $report[] = $this->copyContent($from, $to, $columns);
                }
                $left = array_merge(...array_map(static fn (CopiedTable $table): array => $table->leftOut, $report));
                if ($left !== [] && !$leaveOut) {
                    throw new CannotCopy(
                        "These rows belong to something that no longer exists:\n  " . implode("\n  ", $left)
                        . "\nNothing was copied. Use --leave-out to copy everything else.",
                    );
                }
                return $report;
            });
        } finally {
            $this->accounts->exec('ROLLBACK');
            $this->content->rollBack();
        }
    }

    private function refuseUnlessEmpty(): void
    {
        foreach (self::tables($this->into) as $table) {
            if (!in_array($table, self::BOOKKEEPING, true)
                && $this->into->value("SELECT 1 FROM `{$table}` LIMIT 1") !== null) {
                throw new CannotCopy("The destination is not empty: {$table} has rows. Nothing was changed.");
            }
        }
    }

    /** Data in a place this does not know about would otherwise be lost without a word. */
    private function refuseTheUnknown(): void
    {
        $unknown = [];
        foreach (self::tables($this->accounts) as $table) {
            if (!in_array($table, [...self::ACCOUNT_TABLES, ...self::BOOKKEEPING], true)
                && $this->accounts->value("SELECT 1 FROM `{$table}` LIMIT 1") !== null) {
                $unknown[] = "{$table} in MariaDB has rows";
            }
        }
        foreach (self::ACCOUNT_TABLES as $table) {
            foreach (array_diff(self::columns($this->into, $table), self::columns($this->accounts, $table)) as $column) {
                $unknown[] = "{$table}.{$column} is missing from MariaDB";
            }
        }
        $known = array_column(ContentTables::ALL, 2, 0);
        foreach ($this->column("SELECT name FROM sqlite_master WHERE type = 'table'") as $table) {
            if (in_array($table, ContentTables::LEFT_BEHIND, true) || str_starts_with($table, 'sqlite_')) {
                continue;
            }
            if (!isset($known[$table])) {
                $unknown[] = "{$table} in the SQLite file is a new table";
                continue;
            }
            $expected = array_map(static fn (string $rule): string => explode(' ', $rule)[1], $known[$table]);
            $present = $this->column("SELECT name FROM pragma_table_info('{$table}')");
            foreach (array_diff($present, $expected) as $column) {
                $unknown[] = "{$table}.{$column} in the SQLite file is a new column";
            }
            foreach (array_diff($expected, $present) as $column) {
                $unknown[] = "{$table}.{$column} is missing from the SQLite file";
            }
            unset($known[$table]);
        }
        foreach (array_keys($known) as $table) {
            $unknown[] = "{$table} is missing from the SQLite file";
        }
        if ($unknown !== []) {
            throw new CannotCopy("This is not the database this tool was written for:\n  " . implode("\n  ", $unknown));
        }
    }

    private function copyAccounts(string $table): CopiedTable
    {
        $columns = self::columns($this->accounts, $table);
        $rows = $this->accounts->all('SELECT ' . self::names($columns) . " FROM `{$table}` ORDER BY 1");
        $result = new CopiedTable($table, count($rows));
        $expected = [];
        $merged = [];
        foreach ($rows as $row) {
            $expected[] = self::fingerprint($row);
            if ($table === 'users' && $row['merged_into_user_id'] !== null) {
                /* It may have been merged into somebody further down. */
                $merged[] = [$row['merged_into_user_id'], $row['id']];
                $row['merged_into_user_id'] = null;
            }
            $this->insert($table, $row, "{$table} " . array_values($row)[0]);
            $result->copied++;
        }
        foreach ($merged as $pair) {
            $this->into->run('UPDATE users SET merged_into_user_id = ?, updated_at = updated_at WHERE id = ?', $pair);
        }
        $this->compare($table, $columns, $expected);
        return $result;
    }

    /** @param array<string, string> $columns */
    private function copyContent(string $from, string $to, array $columns): CopiedTable
    {
        $result = new CopiedTable($from, (int) $this->column("SELECT COUNT(*) FROM \"{$from}\"")[0]);
        $kind = ContentTables::KINDS[$from] ?? null;
        $expected = [];
        $rows = $this->content->query("SELECT * FROM \"{$from}\" ORDER BY rowid");
        foreach ($rows ?: [] as $row) {
            $name = $from . ' ' . ($row['id'] ?? $row['userId'] ?? $row['conversationId'] ?? implode(' ', array_slice($row, 0, 2)));
            $values = [];
            foreach ($columns as $column => $rule) {
                [$how, $source] = explode(' ', $rule);
                $value = $row[$source];
                if ($how === 'time') {
                    $value = $this->time($value, "{$name}, {$source}");
                } elseif ($how !== 'as') {
                    $number = $value === null ? null : ($this->numbers[rtrim($how, '?~')][$value] ?? null);
                    if ($number === null && ($value !== null || !preg_match('/[?~]$/', $how))) {
                        $gone = "{$name}: {$source} " . ($value ?? 'is empty');
                        if (!str_ends_with($how, '~')) {
                            $result->leftOut[] = $gone;
                            continue 2;
                        }
                        $result->emptied[] = $gone;
                    }
                    $value = $number;
                }
                $values[$column] = $value;
            }
            $number = $this->insert($to, $values, $name);
            if ($kind !== null) {
                $this->numbers[$kind][(string) $row['id']] = $number;
            }
            $expected[] = self::fingerprint($values);
            $result->copied++;
        }
        $this->compare($to, array_keys($columns), $expected);
        return $result;
    }

    private function time(mixed $value, string $where): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }
        try {
            return Time::stored((string) $value);
        } catch (Throwable) {
            throw new CannotCopy("Not a time: {$where}.");
        }
    }

    /** @param array<string, mixed> $row */
    private function insert(string $table, array $row, string $name): int
    {
        $marks = implode(', ', array_fill(0, count($row), '?'));
        try {
            return $this->into->insert(
                "INSERT INTO `{$table}` (" . self::names(array_keys($row)) . ") VALUES ({$marks})",
                array_values($row),
            );
        } catch (PDOException $error) {
            throw new CannotCopy("{$name} does not fit: {$error->getMessage()}. Nothing was copied.", 0, $error);
        }
    }

    /**
     * Reads the table back. The database may have shortened a time or changed a
     * letter without complaining, and this is where that shows.
     *
     * @param list<string> $columns
     * @param list<string> $expected
     */
    private function compare(string $table, array $columns, array $expected): void
    {
        $found = array_map(
            self::fingerprint(...),
            $this->into->all('SELECT ' . self::names($columns) . " FROM `{$table}`"),
        );
        sort($found);
        sort($expected);
        if ($found !== $expected) {
            throw new CannotCopy("{$table} did not arrive exactly as it was. Nothing was copied.");
        }
    }

    /** @param array<string, mixed> $row */
    private static function fingerprint(array $row): string
    {
        return hash('sha256', serialize(array_map(
            static fn (mixed $value): ?string => $value === null ? null : (string) $value,
            array_values($row),
        )));
    }

    /** @param list<string> $columns */
    private static function names(array $columns): string
    {
        return '`' . implode('`, `', $columns) . '`';
    }

    /** @return list<string> None for a table that is not there. */
    private static function columns(Database $db, string $table): array
    {
        return array_map(strval(...), array_column($db->all(
            "SELECT COLUMN_NAME AS name FROM information_schema.COLUMNS
              WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND EXTRA NOT LIKE '%GENERATED%'
              ORDER BY ORDINAL_POSITION",
            [$table],
        ), 'name'));
    }

    /** @return list<string> */
    private static function tables(Database $db): array
    {
        return array_map(
            static fn (array $row): string => (string) array_values($row)[0],
            $db->all('SHOW TABLES'),
        );
    }

    /** @return list<string> */
    private function column(string $sql): array
    {
        $result = $this->content->query($sql);
        return $result === false ? [] : array_map(strval(...), array_values($result->fetchAll(PDO::FETCH_COLUMN)));
    }
}
