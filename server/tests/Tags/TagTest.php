<?php

declare(strict_types=1);

namespace Chat\Tests\Tags;

use Chat\Tags\Hashtags;
use Chat\Tags\TagCheck;
use Chat\Tests\ApiTestCase;
use Chat\Tests\Browser;

final class TagTest extends ApiTestCase
{
    /** @param list<string> $tags */
    private function tagged(Browser $author, array $tags): string
    {
        $id = $author->post('/api/conversations', ['title' => 'T', 'scriptureReference' => 'John 3:16'])->json['id'];
        foreach (['content', 'heart', 'application', 'testimony'] as $section) {
            $author->patch("/api/conversations/{$id}/sections", ['type' => $section, 'content' => 'x']);
        }
        self::assertSame(200, $author->patch("/api/conversations/{$id}", ['tags' => $tags])->status);
        return $id;
    }

    /** @return list<string> */
    private function suggested(Browser $to, string $typed): array
    {
        return array_column($to->get('/api/tags/suggest?q=' . rawurlencode($typed))->json['suggestions'], 'tag');
    }

    public function testAPrivateTagIsOfferedOnlyToItsAuthorUntilItIsShared(): void
    {
        $word = 'secret' . bin2hex(random_bytes(5));
        [$author] = $this->registered();
        [$other] = $this->registered();
        $id = $this->tagged($author, [$word]);
        self::assertSame([$word], $this->suggested($author, 'secret'));
        self::assertSame([], $this->suggested($other, $word));
        self::assertSame([], $this->suggested($this->browser(), $word));

        self::assertSame(200, $author->post("/api/conversations/{$id}/share")->status);
        self::assertSame([$word], $this->suggested($other, $word));
    }

    public function testASuggestionNeverCarriesACount(): void
    {
        [$author] = $this->registered();
        $this->tagged($author, ['countless']);
        $suggestion = $author->get('/api/tags/suggest?q=countless')->json['suggestions'][0];
        self::assertSame(['tag', 'label'], array_keys($suggestion));
    }

    public function testAccentsMakeADifferentWord(): void
    {
        $end = bin2hex(random_bytes(5));
        [$author] = $this->registered();
        $this->tagged($author, ["si{$end}", "sí{$end}"]);
        self::assertSame(["sí{$end}"], $this->suggested($author, "sí{$end}"));
        self::assertSame(["si{$end}"], $this->suggested($author, "si{$end}"));
    }

    public function testARefusedWordCostsNothingElse(): void
    {
        $check = TagCheck::of(['hope', 'shit', 'prayer-shit', 'assessment', 'god', 'x', '##']);
        self::assertSame(['hope', 'assessment', 'god'], array_column($check->accepted, 'tag'));
        self::assertSame(
            ['tag_not_allowed', 'tag_not_allowed', 'tag_too_short', 'tag_empty'],
            array_column($check->refused, 'refusal'),
        );
    }

    public function testFolding(): void
    {
        foreach (['#young-adults', 'YoungAdults', ' young adults '] as $typed) {
            self::assertSame('youngadults', Hashtags::canonical(trim($typed)));
        }
        self::assertSame(40, strlen(Hashtags::canonical(str_repeat('a', 90))));
    }

    /** Until the Node API goes, both must refuse the same words. */
    public function testTheWordListIsTheSameAsTheNodeApis(): void
    {
        $node = dirname(__DIR__, 3) . '/api/moderation-lists/banned-words.txt';
        self::assertFileEquals($node, dirname(__DIR__, 2) . '/data/banned-words.txt');
    }
}
