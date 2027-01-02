<?php

declare(strict_types=1);

namespace Chat\Bible;

/** The only file that knows what YouVersion's answers look like. */
final class YouVersion
{
    /** 100 is refused. */
    private const PAGE_SIZE = 99;
    private const MOST_PAGES = 20;

    /** @param callable(array<array-key, string>, list<string>, int): array<array-key, array{status: int, body: string, timedOut: bool}> $fetch */
    public function __construct(
        private readonly string $baseUrl,
        private readonly string $key,
        private readonly int $timeoutMs,
        private readonly mixed $fetch,
    ) {
    }

    /**
     * Every translation in each language, or why that language failed.
     *
     * @param list<string> $languages
     * @return array<string, list<Translation>|LookupFailed>
     */
    public function translations(array $languages): array
    {
        $found = array_fill_keys($languages, []);
        $next = array_fill_keys($languages, '');
        for ($page = 0; $page < self::MOST_PAGES && $next !== []; $page++) {
            $paths = [];
            foreach ($next as $language => $token) {
                $paths[$language] = '/bibles?' . http_build_query([
                    'language_ranges[]' => $language,
                    'page_size' => self::PAGE_SIZE,
                    ...($token === '' ? [] : ['page_token' => $token]),
                ]);
            }
            $next = [];
            foreach ($this->ask($paths) as $language => $answer) {
                if (is_array($answer) && !is_array($answer['data'] ?? null)) {
                    $answer = new LookupFailed(Outcome::InvalidProviderResponse, 'catalog had no data');
                }
                if ($answer instanceof LookupFailed) {
                    $found[$language] = $answer;
                    continue;
                }
                array_push($found[$language], ...array_filter(array_map(Translation::read(...), array_values($answer['data']))));
                $token = $answer['next_page_token'] ?? null;
                if (is_string($token) && trim($token) !== '') {
                    $next[$language] = trim($token);
                }
            }
        }
        return $found;
    }

    /**
     * The list leaves out the copyright notice; only asking for a translation
     * by itself gives it. Any that fail are left out of the answer.
     *
     * @param list<Translation> $translations
     * @return array<int, Translation> By id
     */
    public function details(array $translations): array
    {
        $paths = [];
        foreach ($translations as $translation) {
            $paths[$translation->id] = "/bibles/{$translation->id}";
        }
        return array_filter(array_map(
            static fn (array|LookupFailed $answer): ?Translation => is_array($answer) ? Translation::read($answer) : null,
            $this->ask($paths),
        ));
    }

    /**
     * @return array{passageId: string, reference: string, content: string}
     * @throws LookupFailed
     */
    public function passage(int $translation, string $usfm): array
    {
        $answer = $this->ask(["/bibles/{$translation}/passages/" . rawurlencode($usfm)])[0];
        if ($answer instanceof LookupFailed) {
            throw $answer;
        }
        $text = static fn (string $field): string => is_string($answer[$field] ?? null) ? trim($answer[$field]) : '';
        if ($text('content') === '') {
            throw new LookupFailed(Outcome::InvalidProviderResponse, 'passage had no content');
        }
        return [
            'passageId' => $text('id') ?: $usfm,
            'reference' => $text('reference') ?: $usfm,
            'content' => $text('content'),
        ];
    }

    /**
     * Asks once, and once more for whatever failed in a way that may pass.
     *
     * @template K of array-key
     * @param array<K, string> $paths
     * @return array<K, array<mixed>|LookupFailed>
     */
    private function ask(array $paths): array
    {
        $answers = $this->once($paths);
        $again = array_filter(
            $answers,
            static fn (array|LookupFailed $answer): bool => $answer instanceof LookupFailed && $answer->worthRetrying,
        );
        if ($again !== []) {
            usleep(random_int(120_000, 370_000));
            $answers = array_replace($answers, $this->once(array_intersect_key($paths, $again)));
        }
        return $answers;
    }

    /**
     * @template K of array-key
     * @param array<K, string> $paths
     * @return array<K, array<mixed>|LookupFailed>
     */
    private function once(array $paths): array
    {
        $urls = array_map(fn (string $path): string => $this->baseUrl . $path, $paths);
        $headers = ["X-YVP-App-Key: {$this->key}", 'Accept: application/json'];
        return array_map(self::read(...), ($this->fetch)($urls, $headers, $this->timeoutMs));
    }

    /**
     * @param array{status: int, body: string, timedOut: bool} $answer
     * @return array<mixed>|LookupFailed
     */
    private static function read(array $answer): array|LookupFailed
    {
        $status = $answer['status'];
        if ($answer['timedOut']) {
            return new LookupFailed(Outcome::Timeout, 'deadline reached');
        }
        if ($status >= 200 && $status < 300) {
            $body = json_decode($answer['body'], true);
            return is_array($body) ? $body : new LookupFailed(Outcome::InvalidProviderResponse, 'answer was not JSON');
        }
        $why = $status === 0 ? 'no answer' : "provider answered {$status}";
        return match (true) {
            /* A wrong key and a missing key look the same to everybody but us. */
            $status === 401, $status === 403 => new LookupFailed(Outcome::NotConfigured, $why),
            $status === 404 => new LookupFailed(Outcome::PassageNotFound, $why),
            $status === 429 => new LookupFailed(Outcome::RateLimited, $why),
            /* We wrote the request it refused, so this is not the caller's mistake. */
            $status === 400, $status === 422 => new LookupFailed(Outcome::InvalidProviderResponse, $why),
            default => new LookupFailed(
                Outcome::ProviderUnavailable,
                $why,
                worthRetrying: $status === 0 || $status >= 500,
            ),
        };
    }
}
