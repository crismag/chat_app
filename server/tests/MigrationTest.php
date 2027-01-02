<?php

declare(strict_types=1);

namespace Chat\Tests;

use Chat\Migrator;

final class MigrationTest extends ApiTestCase
{
    private const NODE = __DIR__ . '/../../api/src/mysql/migrations';
    private const PHP = __DIR__ . '/../migrations';

    public function testTheFirstTenAreExactlyTheOnesTheNodeApiApplies(): void
    {
        $node = array_map(basename(...), glob(self::NODE . '/*.sql') ?: []);
        self::assertCount(10, $node, 'A new Node migration would collide with the PHP numbering from 011.');
        foreach ($node as $name) {
            self::assertFileEquals(self::NODE . "/{$name}", self::PHP . "/{$name}");
        }
    }

    public function testOnceUpToDateThereIsNothingLeftToDo(): void
    {
        self::assertSame([], (new Migrator($this->db))->migrate());
    }

    public function testAMigrationThatStoppedHalfWayCanRunAgain(): void
    {
        $this->db->run("DELETE FROM schema_migrations WHERE version = '011_php_api_tables'");
        $this->db->exec('DROP TABLE cache_entries');

        self::assertSame(['011_php_api_tables'], (new Migrator($this->db))->migrate());
        self::assertSame(0, (int) $this->db->value('SELECT COUNT(*) FROM cache_entries'));
    }

    public function testEveryTableTheOldContentStoreHadNowExists(): void
    {
        $tables = array_map(
            static fn (array $row): string => (string) array_values($row)[0],
            $this->db->all('SHOW TABLES'),
        );
        foreach (
            [
                'email_verifications', 'notes', 'profile_avatars', 'profile_preferences', 'profile_reports',
                'profile_blocks', 'messaging_threads', 'messaging_thread_members', 'messaging_messages',
                'messaging_contacts', 'messaging_requests', 'messaging_preferences', 'messaging_message_hides',
                'messaging_reactions',
            ] as $expected
        ) {
            self::assertContains($expected, $tables);
        }
    }
}
