<?php

declare(strict_types=1);

namespace Chat\Tests\Notes;

use Chat\Tests\ApiTestCase;

final class NoteTest extends ApiTestCase
{
    public function testNobodyElseCanTellANoteExists(): void
    {
        [$owner] = $this->registered();
        $id = $owner->post('/api/notes', ['title' => 'Mine', 'body' => 'private words'])->json['id'];
        $before = $owner->get("/api/notes/{$id}")->raw;
        foreach ([$this->registered()[0], $this->guest()[0]] as $stranger) {
            self::assertSame(404, $stranger->get("/api/notes/{$id}")->status);
            self::assertSame(404, $stranger->patch("/api/notes/{$id}", ['title' => 'Theirs'])->status);
            self::assertSame(404, $stranger->delete("/api/notes/{$id}")->status);
            self::assertSame(404, $stranger->post("/api/notes/{$id}/restore")->status);
            self::assertSame([], $stranger->get('/api/notes?q=private')->json['items']);
        }
        self::assertSame($before, $owner->get("/api/notes/{$id}")->raw);
    }

    public function testTheTrashUnpinsAndGivesBack(): void
    {
        [$owner] = $this->guest();
        $id = $owner->post('/api/notes', ['body' => 'Later', 'pinned' => true, 'archived' => true])->json['id'];
        $owner->delete("/api/notes/{$id}");
        self::assertSame([], $owner->get('/api/notes?view=archived')->json['items']);
        self::assertSame([$id], array_column($owner->get('/api/notes?view=trash')->json['items'], 'id'));
        $back = $owner->post("/api/notes/{$id}/restore")->json;
        self::assertSame([false, true, null, 'Later'], [$back['pinned'], $back['archived'], $back['deletedAt'], $back['body']]);
    }

    public function testSearchTakesSymbolsLiterally(): void
    {
        [$owner] = $this->registered();
        foreach (['100% sure', '100 percent', 'a_b', 'aXb', 'back\\slash'] as $body) {
            $owner->post('/api/notes', ['body' => $body]);
        }
        foreach (['100%' => '100% sure', 'a_b' => 'a_b', 'k\\s' => 'back\\slash'] as $typed => $found) {
            $items = $owner->get('/api/notes?q=' . rawurlencode($typed))->json['items'];
            self::assertSame([$found], array_column($items, 'body'));
        }
    }

    public function testClearingATitleIsNotLeavingItAlone(): void
    {
        [$owner] = $this->registered();
        $id = $owner->post('/api/notes', ['title' => 'Old', 'body' => 'Kept'])->json['id'];
        $now = $owner->patch("/api/notes/{$id}", ['title' => ''])->json;
        self::assertSame(['', 'Kept'], [$now['title'], $now['body']]);
    }
}
