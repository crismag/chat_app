<?php

declare(strict_types=1);

namespace Chat\Tests\Bible;

use Chat\Tests\ApiTestCase;

final class SavedPassageTest extends ApiTestCase
{
    private const WORDS = [
        'translationId' => 111, 'abbreviation' => 'NIV', 'name' => 'New International Version', 'passageId' => 'JHN.3.16',
        'reference' => 'John 3:16', 'content' => 'For God so loved', 'retrievedAt' => '2026-08-16T10:00:00.123Z',
    ];

    public function testItComesBackExactlyAsItWasSaved(): void
    {
        [$owner] = $this->guest();
        $path = $this->path($owner->post('/api/conversations', [])->json['id']);
        self::assertSame(['passage' => null], $owner->get($path)->json);
        $owner->put($path, self::WORDS);
        self::assertSame(['provider' => 'youversion', ...self::WORDS], $owner->get($path)->json['passage']);
    }

    public function testNobodyElseCanReadOrChangeIt(): void
    {
        [$owner] = $this->registered();
        $path = $this->path($owner->post('/api/conversations', [])->json['id']);
        $owner->put($path, self::WORDS);
        $before = $owner->get($path)->raw;
        foreach ([$this->browser(), $this->guest()[0], $this->registered()[0]] as $stranger) {
            self::assertSame(404, $stranger->get($path)->status);
            self::assertSame(404, $stranger->put($path, ['content' => 'Changed'] + self::WORDS)->status);
            self::assertSame(404, $stranger->delete($path)->status);
        }
        self::assertSame($before, $owner->get($path)->raw);
    }

    public function testItIsDeletedWithItsReflection(): void
    {
        [$owner] = $this->registered();
        $id = $owner->post('/api/conversations', [])->json['id'];
        $owner->put($this->path($id), self::WORDS);
        $key = $this->db->value('SELECT id FROM conversations WHERE public_uuid = ?', [$id]);
        $count = fn (): int => (int) $this->db->value('SELECT COUNT(*) FROM reflection_passages WHERE reflection_id = ?', [$key]);
        self::assertSame(1, $count());
        $owner->delete("/api/conversations/{$id}");
        self::assertSame(0, $count());
    }

    private function path(string $id): string
    {
        return "/api/bible/reflections/{$id}/passage";
    }
}
