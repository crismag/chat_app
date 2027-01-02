<?php

declare(strict_types=1);

namespace Chat\Tests\Reflections;

use Chat\Tests\ApiTestCase;
use Chat\Tests\Browser;
use PHPUnit\Framework\Attributes\DataProvider;

final class ReflectionTest extends ApiTestCase
{
    /** @param array<string, mixed> $with */
    private function write(Browser $author, array $with = []): string
    {
        $made = $author->post('/api/conversations', $with);
        self::assertSame(201, $made->status, $made->raw);
        return $made->json['id'];
    }

    private function complete(Browser $author, string $title = 'Beloved'): string
    {
        $id = $this->write($author, ['title' => $title, 'scriptureReference' => 'John 3:16']);
        foreach (['content', 'heart', 'application', 'testimony'] as $section) {
            $author->patch("/api/conversations/{$id}/sections", ['type' => $section, 'content' => "My {$section}"]);
        }
        return $id;
    }

    /** @return iterable<string, array{string, string, array<string, mixed>|null}> */
    public static function everyWayIn(): iterable
    {
        yield 'read' => ['GET', '', null];
        yield 'rename' => ['PATCH', '', ['title' => 'Taken']];
        yield 'delete' => ['DELETE', '', null];
        yield 'say' => ['POST', '/messages', ['content' => 'Hello']];
        yield 'write' => ['PATCH', '/sections', ['type' => 'heart', 'content' => 'Taken']];
        yield 'share' => ['POST', '/share', null];
        yield 'make private' => ['POST', '/make-private', null];
    }

    /** @param array<string, mixed>|null $body */
    #[DataProvider('everyWayIn')]
    public function testNobodyElseCanTellAReflectionExists(string $method, string $path, ?array $body): void
    {
        [$author] = $this->registered();
        $id = $this->complete($author);
        $author->post("/api/conversations/{$id}/share");
        $before = $author->get("/api/conversations/{$id}")->raw;

        foreach ([$this->registered()[0], $this->guest()[0], $this->browser()] as $stranger) {
            $theirs = $stranger->send($method, "/api/conversations/{$id}{$path}", $body);
            $nothing = $stranger->send($method, '/api/conversations/5d9f0c0e-0000-4000-8000-000000000000' . $path, $body);
            self::assertSame(404, $theirs->status);
            self::assertSame($nothing->raw, $theirs->raw);
        }
        self::assertSame($before, $author->get("/api/conversations/{$id}")->raw);
    }

    public function testAListHoldsOnlyOnesOwn(): void
    {
        [$author] = $this->registered();
        $this->complete($author);
        [$other] = $this->guest();
        self::assertSame([], $other->get('/api/conversations')->json);
        $page = $other->get('/api/reflections?q=beloved')->json;
        self::assertSame([0, [], []], [$page['total'], $page['tags'], $page['books']]);
    }

    public function testAGuestKeepsTheirWritingWhenTheyRegister(): void
    {
        [$guest] = $this->guest();
        $id = $this->complete($guest);
        $guest->post('/api/auth/register', ['email' => $this->email(), 'password' => self::PASSWORD]);
        self::assertSame('My heart', $guest->get("/api/conversations/{$id}")->json['sections']['heart']['content']);
    }

    public function testWritingOneSectionLeavesTheOthersAndSaysWhoWroteIt(): void
    {
        [$author] = $this->registered();
        $id = $this->complete($author);
        $author->patch("/api/conversations/{$id}/sections", [
            'type' => 'heart', 'content' => 'Reworded', 'authorOrigin' => 'ai_assisted',
        ]);
        $author->patch("/api/conversations/{$id}", ['format' => 'condensed']);
        $author->patch("/api/conversations/{$id}/sections", ['type' => 'verse', 'content' => 'A verse']);
        $now = $author->get("/api/conversations/{$id}")->json;
        self::assertSame('ai_assisted', $now['sections']['heart']['authorOrigin']);
        self::assertSame('My testimony', $now['sections']['testimony']['content']);
        self::assertSame('A verse', $now['condensed']['verse']['content']);
    }

    public function testTextIsKeptExactlyAndNeverCut(): void
    {
        [$author] = $this->registered();
        $id = $this->write($author);
        $text = "  Panginoón 🙏🏽\r\n\t\"quoted\" \\ <b>\u{200D}  ";
        $author->patch("/api/conversations/{$id}/sections", ['type' => 'heart', 'content' => $text]);
        self::assertSame($text, $author->get("/api/conversations/{$id}")->json['sections']['heart']['content']);

        $long = $author->patch("/api/conversations/{$id}/sections", ['type' => 'heart', 'content' => str_repeat('🙏', 501)]);
        self::assertSame([422, 1002], [$long->status, $long->json['validation']['length']]);
        self::assertSame($text, $author->get("/api/conversations/{$id}")->json['sections']['heart']['content']);

        $reference = str_repeat('John 3:16; ', 60) . 'end';
        $other = $this->write($author, ['scriptureReference' => $reference]);
        self::assertSame($reference, $author->get("/api/conversations/{$other}")->json['scriptureReference']);
    }

    public function testOnlyAFinishedReflectionCanBeShared(): void
    {
        [$author] = $this->registered();
        $id = $this->write($author, ['title' => 'Draft']);
        $refused = $author->post("/api/conversations/{$id}/share");
        self::assertSame(422, $refused->status);
        self::assertSame(
            ['scriptureReference', 'content', 'heart', 'application', 'testimony'],
            $refused->json['validation']['missing'],
        );
        self::assertSame('private', $author->get("/api/conversations/{$id}")->json['visibility']);
    }

    public function testDeletingTakesEverythingInsideItToo(): void
    {
        [$author] = $this->registered();
        $id = $this->complete($author);
        $author->post("/api/conversations/{$id}/messages", ['content' => 'A thought']);
        $key = $this->db->value('SELECT id FROM conversations WHERE public_uuid = ?', [$id]);
        self::assertSame(200, $author->delete("/api/conversations/{$id}")->status);
        foreach (['conversation_sections', 'conversation_messages'] as $table) {
            self::assertSame(0, (int) $this->db->value("SELECT COUNT(*) FROM {$table} WHERE conversation_id = ?", [$key]));
        }
    }

    public function testThreadKeepsItsOrder(): void
    {
        [$author] = $this->registered();
        $id = $this->write($author);
        foreach (['one', 'two', 'three'] as $text) {
            $author->post("/api/conversations/{$id}/messages", ['content' => $text]);
        }
        $said = $author->get("/api/conversations/{$id}")->json['messages'];
        self::assertSame(['one', 'two', 'three'], array_column($said, 'content'));
    }

    public function testThePageIsCutAndCounted(): void
    {
        [$author] = $this->registered();
        foreach (range(1, 12) as $number) {
            $this->write($author, ['title' => sprintf('Number %02d', $number)]);
        }
        $last = $author->get('/api/reflections?sort=title&pageSize=10&page=2')->json;
        self::assertSame(['Number 11', 'Number 12'], array_column($last['items'], 'title'));
        self::assertSame([12, 2, 2], [$last['total'], $last['page'], $last['pageCount']]);
    }

    public function testAReflectionSharedUnderTheOldNameIsStillShared(): void
    {
        $author = $this->browser();
        $author->post('/api/auth/guest');
        $id = $author->post('/api/conversations', ['title' => 'Old'])->json['id'];
        $this->db->run("UPDATE conversations SET visibility = 'published' WHERE public_uuid = ?", [$id]);

        self::assertSame('shared', $author->get("/api/conversations/{$id}")->json['visibility']);
    }
}
