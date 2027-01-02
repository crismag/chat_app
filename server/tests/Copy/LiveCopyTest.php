<?php

declare(strict_types=1);

namespace Chat\Tests\Copy;

use Chat\Copy\CannotCopy;
use Chat\Copy\CopiedTable;
use Chat\Copy\LiveCopy;
use Chat\Database;
use Chat\Env;
use Chat\Migrator;
use Chat\Tests\TestDatabase;
use PDO;
use PHPUnit\Framework\TestCase;

/** Its own databases: one as the Node API leaves it, one empty. */
final class LiveCopyTest extends TestCase
{
    private const OLD = 'chat_copy_old_ci';
    private const NEW = 'chat_copy_new_ci';
    private const AT = '2026-08-19T01:02:03.456Z';

    private Database $old;
    private Database $new;
    private PDO $content;
    private string $file;

    protected function setUp(): void
    {
        $this->old = self::emptyDatabase(self::OLD);
        $this->new = self::emptyDatabase(self::NEW);

        /* The Node API stops at 010. */
        $node = sys_get_temp_dir() . '/chat-node-migrations';
        @mkdir($node);
        foreach (glob(__DIR__ . '/../../../api/src/mysql/migrations/*.sql') ?: [] as $migration) {
            copy($migration, $node . '/' . basename($migration));
        }
        (new Migrator($this->old, $node))->migrate();

        $this->file = (string) tempnam(sys_get_temp_dir(), 'chat');
        $this->content = new PDO("sqlite:{$this->file}", null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        $this->content->exec('PRAGMA journal_mode = WAL');
        $this->content->exec((string) file_get_contents(__DIR__ . '/node-content.sql'));

        foreach (['ana', 'ben'] as $name) {
            $this->old->run('INSERT INTO users (public_uuid) VALUES (?)', [$name]);
        }
        $this->reflection('first', 'ana');
    }

    protected function tearDown(): void
    {
        array_map(unlink(...), glob("{$this->file}*") ?: []);
        foreach ([self::OLD, self::NEW] as $name) {
            TestDatabase::connection()->exec("DROP DATABASE IF EXISTS `{$name}`");
        }
    }

    public function testEverythingArrivesWithItsOwnerAndItsExactTime(): void
    {
        $bytes = "\x00\xff\x89PNG\r\n'\\";
        $this->put('profiles', ['userId' => 'ana', 'handle' => 'ana', 'displayName' => 'Ána 🙏', 'createdAt' => self::AT, 'updatedAt' => self::AT]);
        $this->put('profile_avatars', ['userId' => 'ana', 'bytes' => $bytes, 'contentType' => 'image/png', 'updatedAt' => self::AT]);
        $this->put('sections', ['conversationId' => 'first', 'type' => 'heart', 'content' => "Línea\u{2028}🙏 ", 'authorOrigin' => 'user']);
        $this->put('studio_image_assets', [
            'id' => 'image', 'userId' => 'ana', 'conversationId' => 'first', 'bytes' => $bytes, 'contentType' => 'image/png',
            'width' => 1, 'height' => 2, 'provenanceJson' => '{}', 'createdAt' => self::AT,
        ]);

        $report = $this->copy();

        $row = $this->new->one('SELECT c.*, u.public_uuid AS owner FROM conversations c JOIN users u ON u.id = c.user_id');
        self::assertSame(['first', 'ana', '2026-08-19 01:02:03.456'], [$row['public_uuid'] ?? null, $row['owner'] ?? null, $row['created_at'] ?? null]);
        self::assertSame("Línea\u{2028}🙏 ", $this->new->value('SELECT content FROM conversation_sections'));
        self::assertSame($bytes, $this->new->value('SELECT bytes FROM profile_avatars'));
        self::assertSame($bytes, $this->new->value('SELECT bytes FROM studio_image_assets'));
        foreach ($report as $table) {
            self::assertSame($table->found, $table->copied, $table->name);
        }
    }

    public function testAccountsKeepTheirNumbersEvenWhenMergedIntoALaterOne(): void
    {
        $this->old->exec("UPDATE users SET merged_into_user_id = 2, updated_at = '2026-01-01 00:00:00' WHERE id = 1");

        $this->copy();

        self::assertSame(
            $this->old->all('SELECT id, public_uuid, merged_into_user_id, updated_at FROM users ORDER BY id'),
            $this->new->all('SELECT id, public_uuid, merged_into_user_id, updated_at FROM users ORDER BY id'),
        );
    }

    public function testAReflectionNobodyOwnsStopsTheCopyUnlessToldToLeaveItOut(): void
    {
        $this->reflection('stray', 'nobody');
        $this->put('sections', ['conversationId' => 'stray', 'type' => 'heart', 'content' => 'x', 'authorOrigin' => 'user']);

        $this->assertRefused('conversations stray: userId nobody');
        self::assertSame(0, (int) $this->new->value('SELECT COUNT(*) FROM users'));

        $left = array_merge(...array_map(static fn (CopiedTable $table): array => $table->leftOut, $this->copy(true)));
        self::assertCount(2, $left, 'The reflection and its section are both named.');
        self::assertSame(['first'], array_column($this->new->all('SELECT public_uuid FROM conversations'), 'public_uuid'));
    }

    public function testADetailThatIsGoneDoesNotCostTheRow(): void
    {
        $this->put('share_events', ['id' => 'event', 'userId' => 'ana', 'conversationId' => 'deleted', 'audience' => 'public', 'createdAt' => 1787101323456]);

        $report = array_column($this->copy(), null, 'name');

        self::assertSame(['share_events event: conversationId deleted'], $report['share_events']->emptied);
        self::assertSame(
            ['reflection_id' => null, 'created_at' => 1787101323456],
            $this->new->one('SELECT reflection_id, created_at FROM share_events'),
        );
    }

    public function testAPlaceThatHoldsSomethingIsNeverWrittenTo(): void
    {
        $this->copy();
        $this->assertRefused('not empty');
        self::assertSame(1, (int) $this->new->value('SELECT COUNT(*) FROM conversations'));
    }

    public function testDataItDoesNotKnowAboutStopsIt(): void
    {
        $this->content->exec('ALTER TABLE notes ADD COLUMN colour TEXT');
        $this->content->exec('CREATE TABLE prayers (id TEXT)');
        $this->old->run("INSERT INTO conversations (public_uuid, user_id, title) VALUES ('other', 1, 'x')");

        $this->assertRefused('notes.colour');
        $this->assertRefused('prayers');
        $this->assertRefused('conversations in MariaDB has rows');
    }

    public function testAnOlderLayoutIsNotFilledInWithBlanks(): void
    {
        $this->content->exec('ALTER TABLE messages DROP COLUMN draftText');
        $this->old->exec('ALTER TABLE users DROP COLUMN email_verified_at');

        $this->assertRefused('messages.draftText is missing from the SQLite file');
        $this->assertRefused('users.email_verified_at is missing from MariaDB');
    }

    public function testWhatDoesNotFitStopsIt(): void
    {
        $this->put('profiles', ['userId' => 'ana', 'handle' => 'ana', 'displayName' => str_repeat('x', 151), 'createdAt' => self::AT, 'updatedAt' => self::AT]);
        $this->assertRefused('profiles ana does not fit');
    }

    public function testWhatTheDatabaseChangesQuietlyStopsIt(): void
    {
        /* A fixed-width column drops the space and says nothing. */
        $this->reflection('spaced ', 'ana');
        $this->assertRefused('conversations did not arrive exactly');
        self::assertSame(0, (int) $this->new->value('SELECT COUNT(*) FROM conversations'));
    }

    public function testATimeThatIsNotOneIsNamed(): void
    {
        $this->content->exec("UPDATE conversations SET updatedAt = 'soon?'");
        $this->assertRefused('Not a time: conversations first, updatedAt');
    }

    public function testAMissingFileIsNotMadeUp(): void
    {
        $this->expectException(CannotCopy::class);
        new LiveCopy($this->file . '-nowhere', $this->old, $this->new);
    }

    /** @return list<CopiedTable> */
    private function copy(bool $leaveOut = false): array
    {
        return (new LiveCopy($this->file, $this->old, $this->new))->run($leaveOut);
    }

    private function assertRefused(string $reason): void
    {
        try {
            $this->copy();
        } catch (CannotCopy $refusal) {
            self::assertStringContainsString($reason, $refusal->getMessage());
            return;
        }
        self::fail("It copied in spite of: {$reason}");
    }

    private function reflection(string $id, string $owner): void
    {
        $this->put('conversations', [
            'id' => $id, 'userId' => $owner, 'title' => 'x', 'visibility' => 'private', 'createdAt' => self::AT, 'updatedAt' => self::AT,
        ]);
    }

    /** @param array<string, mixed> $row */
    private function put(string $table, array $row): void
    {
        $statement = $this->content->prepare(
            "INSERT INTO {$table} (" . implode(', ', array_keys($row)) . ') VALUES (' . implode(', ', array_fill(0, count($row), '?')) . ')',
        );
        $statement->execute(array_values($row));
    }

    private static function emptyDatabase(string $name): Database
    {
        TestDatabase::connection()->exec("DROP DATABASE IF EXISTS `{$name}`");
        TestDatabase::connection()->exec("CREATE DATABASE `{$name}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
        $settings = ['MYSQL_DATABASE' => $name];
        foreach (['MYSQL_HOST', 'MYSQL_PORT', 'MYSQL_USER', 'MYSQL_PASSWORD'] as $key) {
            $settings[$key] = (string) TestDatabase::env()->secret($key);
        }
        return Database::connect(new Env($settings));
    }
}
