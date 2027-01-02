<?php

declare(strict_types=1);

namespace Chat\Tests\Library;

use Chat\Tests\ApiTestCase;
use Chat\Tests\Browser;
use Chat\Text;

final class LibraryTest extends ApiTestCase
{
    public function testAnExportHoldsOnlyYourOwnWriting(): void
    {
        [$other] = $this->registered();
        $this->write($other, 'Somebody else wrote this');
        [$owner] = $this->registered();
        $this->write($owner, 'Mine');
        foreach (['json', 'markdown'] as $format) {
            $raw = $owner->get("/api/library/export?format={$format}")->raw;
            self::assertStringContainsString('Mine', $raw);
            self::assertStringNotContainsString('Somebody else', $raw);
        }
    }

    public function testAJsonFileBringsEverythingBack(): void
    {
        [$owner] = $this->registered();
        $this->write($owner, 'First');
        $this->write($owner, 'Second');
        $file = $owner->get('/api/library/export')->raw;
        [$later] = $this->registered();
        self::assertSame(['reflections' => 2, 'notes' => 2], $this->import($later, $file)['imported']);
        self::assertSame(self::withoutTimes($file), self::withoutTimes($later->get('/api/library/export')->raw));
    }

    public function testAMarkdownFileBringsTheWordsBackAndNothingElse(): void
    {
        [$owner] = $this->registered();
        $this->write($owner, 'First');
        $this->write($owner, 'Second');
        $file = $owner->get('/api/library/export?format=markdown')->raw;
        [$later] = $this->registered();
        $this->import($later, $file);
        $strip = static fn (string $text): string => (string) preg_replace('/\d{4}-\d\d-\d\dT[\d:.]+Z/', '', $text);
        self::assertSame($strip($file), $strip($later->get('/api/library/export?format=markdown')->raw));
    }

    public function testWhatIsImportedIsPrivateAndYours(): void
    {
        [$owner, , $id] = $this->registered();
        $this->import($owner, (string) json_encode(['reflections' => [
            ['id' => 'x', 'userId' => 1, 'visibility' => 'shared', 'title' => 'Mine', 'tags' => ['quietword' . substr($id, 0, 4)], 'heart' => 'x'],
        ]]));
        $made = array_values($owner->get('/api/conversations')->json)[0];
        self::assertSame(['Mine', 'private'], [$made['title'], $made['visibility']]);
        self::assertNotSame('x', $made['id']);
        self::assertStringNotContainsString('quietword', $this->guest()[0]->get('/api/tags/suggest?q=quietword')->raw);
    }

    public function testTooLongIsSkippedAndNamedNeverCut(): void
    {
        [$owner] = $this->registered();
        $result = $this->import($owner, (string) json_encode(['notes' => [
            ['title' => str_repeat('x', 201)], ['body' => 'Kept'],
        ]]));
        self::assertSame(['reflections' => 0, 'notes' => 1], $result['imported']);
        self::assertSame('Title is 1 characters over its maximum of 200.', $result['skipped'][0]['reason']);
    }

    public function testASentenceStartingLikeAFactIsStillWriting(): void
    {
        [$owner] = $this->registered();
        $this->import($owner, "### Night\n\nWritten in the dark, before morning.");
        $id = array_values($owner->get('/api/conversations')->json)[0]['id'];
        $written = $owner->get("/api/conversations/{$id}")->json['condensed']['reflection']['content'];
        self::assertSame('Written in the dark, before morning.', $written);
    }

    public function testGuestsAndVisitorsAreRefused(): void
    {
        foreach ([[$this->browser(), 401], [$this->guest()[0], 403]] as [$browser, $status]) {
            self::assertSame($status, $browser->get('/api/library/export')->status);
            self::assertSame($status, $browser->post('/api/library/import', ['text' => 'x'])->status);
        }
    }

    public function testTrimmingALongRunOfSpacesIsQuick(): void
    {
        $text = 'a' . str_repeat(' ', 300_000) . 'b';
        $started = microtime(true);
        self::assertSame($text, Text::trim(" {$text} "));
        self::assertLessThan(2, microtime(true) - $started);
    }

    private function write(Browser $owner, string $title): void
    {
        $id = $owner->post('/api/conversations', ['title' => $title, 'scriptureReference' => 'John 3:16'])->json['id'];
        $owner->patch("/api/conversations/{$id}", ['tags' => ['hope', '사랑']]);
        $owner->patch("/api/conversations/{$id}/sections", ['type' => 'heart', 'content' => "{$title} heart\n\nand more"]);
        $note = $owner->post('/api/notes', ['title' => $title, 'body' => "{$title} note", 'pinned' => true, 'archived' => true]);
        self::assertSame(201, $note->status);
    }

    /** @return array<string, mixed> */
    private function import(Browser $owner, string $file): array
    {
        $reply = $owner->post('/api/library/import', ['text' => $file]);
        self::assertSame(201, $reply->status, $reply->raw);
        return $reply->json;
    }

    private static function withoutTimes(string $file): string
    {
        return (string) preg_replace('/"(exported|created|updated)At": "[^"]*"/', '', $file);
    }
}
