<?php

declare(strict_types=1);

namespace Chat\Tests\Bible;

use Chat\Http\RateLimiter;
use Chat\Tests\ApiTestCase;

final class LookupTest extends ApiTestCase
{
    private const KEY = 'very-secret-key';

    protected function setUp(): void
    {
        parent::setUp();
        $this->configure([
            'YVP_APP_KEY' => self::KEY,
            'YVP_API_BASE_URL' => 'https://bible.example.test/',
            'BIBLE_LANGUAGES' => 'en,es',
        ]);
        $this->db->run("DELETE FROM cache_entries WHERE name LIKE 'bible-%'");
        $this->offer('en', [[110, 'NIrV', 'NIrV'], [111, 'NIV11', 'NIV']]);
        $this->offer('es', [[128, 'NVI', 'NVI']]);
        $this->bible['/bibles/111/passages/JHN.3.16'] = [200, '{"id":"JHN.3.16","reference":"John 3:16","content":"For God so loved"}'];
    }

    public function testThePassageCarriesItsNoticeAndNeedsNoAccount(): void
    {
        $passage = $this->browser()->get('/api/bible/passages?translationId=111&reference=Jn%203:16')->json['passage'];
        self::assertSame(
            ['NIV', 'For God so loved', '© 111'],
            [$passage['abbreviation'], $passage['content'], $passage['copyright']],
        );
    }

    public function testTheNivIsOfferedFirstAndNeverMistakenForTheNirv(): void
    {
        self::assertSame(111, $this->browser()->get('/api/bible/translations')->json['defaultTranslationId']);
    }

    public function testThePublishersWordsAreNotStoredByLookingThemUp(): void
    {
        $this->browser()->get('/api/bible/passages?translationId=111&reference=John%203:16');
        foreach (['cache_entries' => 'value', 'reflection_passages' => 'content'] as $table => $column) {
            self::assertSame(0, (int) $this->db->value("SELECT COUNT(*) FROM {$table} WHERE {$column} LIKE '%For God so loved%'"));
        }
    }

    public function testTheListIsFetchedOnce(): void
    {
        $this->browser()->get('/api/bible/translations');
        $asked = count($this->asked);
        self::assertCount(3, $this->browser()->get('/api/bible/translations')->json['translations']);
        self::assertCount($asked, $this->asked);
    }

    public function testOneLanguageFailingLeavesTheOthers(): void
    {
        $this->bible[$this->listPath('es')] = [503, ''];
        $found = $this->browser()->get('/api/bible/translations')->json['translations'];
        self::assertSame([110, 111], array_column($found, 'id'));
    }

    public function testAnOutageIsTriedTwiceAndThenForgotten(): void
    {
        $working = $this->bible;
        $this->bible[$this->listPath('en')] = $this->bible[$this->listPath('es')] = [500, ''];
        $reply = $this->browser()->get('/api/bible/translations');
        self::assertSame([502, 'provider_unavailable'], [$reply->status, $reply->json['outcome']]);
        self::assertCount(4, $this->asked);
        $this->bible = $working;
        self::assertSame(200, $this->browser()->get('/api/bible/translations')->status);
    }

    public function testARefusedKeyIsNotRetriedAndNotExplained(): void
    {
        $this->bible[$this->listPath('en')] = $this->bible[$this->listPath('es')] = [403, '{"message":"key very-secret-key is revoked"}'];
        $reply = $this->browser()->get('/api/bible/translations');
        self::assertSame(['Bible passage lookup is not configured.', 503], [$reply->json['error'], $reply->status]);
        self::assertCount(2, $this->asked);
        self::assertNotSame([], $this->log);
        self::assertStringNotContainsString(self::KEY, $reply->raw . implode('', $this->log));
    }

    public function testATranslationWeCannotReachIsNotSwapped(): void
    {
        $reply = $this->browser()->get('/api/bible/passages?translationId=999&reference=John%203:16');
        self::assertSame([409, 'translation_unavailable'], [$reply->status, $reply->json['outcome']]);
    }

    public function testATypingMistakeCostsNoRequest(): void
    {
        $reply = $this->browser()->get('/api/bible/passages?translationId=111&reference=Romans%2022:1');
        self::assertSame('Romans has 16 chapters, so Romans 22 does not exist.', $reply->json['error']);
        self::assertSame([], $this->asked);
    }

    public function testLookupsAreLimited(): void
    {
        $browser = $this->browser();
        for ($i = 0; $i < 30; $i++) {
            (new RateLimiter($this->db))->take('bible', $browser->address, 30);
        }
        $reply = $browser->get('/api/bible/translations');
        self::assertSame(429, $reply->status);
        self::assertGreaterThan(0, $reply->json['retryAfterSeconds']);
    }

    public function testWithoutAKeyNothingIsAsked(): void
    {
        $this->configure([]);
        self::assertFalse($this->browser()->get('/api/bible/status')->json['available']);
        self::assertSame(503, $this->browser()->get('/api/bible/translations')->status);
        self::assertSame([], $this->asked);
    }

    /** @param list<array{int, string, string}> $bibles */
    private function offer(string $language, array $bibles): void
    {
        $rows = array_map(static fn (array $one): array => [
            'id' => $one[0], 'abbreviation' => $one[1], 'localized_abbreviation' => $one[2],
            'title' => "Bible {$one[0]}", 'language_tag' => $language, 'copyright' => null,
        ], $bibles);
        $this->bible[$this->listPath($language)] = [200, (string) json_encode(['data' => $rows, 'next_page_token' => null])];
        foreach ($rows as $row) {
            $this->bible["/bibles/{$row['id']}"] = [200, (string) json_encode(['copyright' => "© {$row['id']}"] + $row)];
        }
    }

    private function listPath(string $language): string
    {
        return "/bibles?language_ranges[]={$language}&page_size=99";
    }
}
