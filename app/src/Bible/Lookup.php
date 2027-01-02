<?php

declare(strict_types=1);

namespace Chat\Bible;

use Chat\Auth\Account;
use Chat\Cache;
use Chat\Database;
use Chat\Env;
use Chat\Http\RateLimiter;
use Chat\Time;

/**
 * Looks up translations and passages.
 *
 * The list of translations is kept for a day. The words of a passage are not
 * kept at all: they belong to a publisher, and a growing store of every verse
 * anybody looked up would be a copy we have no licence for. The one place they
 * are stored is beside the reflection written about them.
 */
final class Lookup
{
    private const DAY = 86_400_000;
    /** How soon to try again for a language that failed or came back incomplete. */
    private const SOON = 600_000;
    private const LANGUAGES = ['en', 'tl', 'ceb', 'es', 'fr', 'de', 'zh'];
    public const LANGUAGE = '/^[a-z]{2,3}(-[a-z0-9]{2,8})*$/D';

    /** @param callable(array<array-key, string>, list<string>, int): array<array-key, array{status: int, body: string, timedOut: bool}> $fetch */
    public function __construct(
        private readonly Env $env,
        private readonly Database $db,
        private readonly RateLimiter $limits,
        private readonly mixed $fetch,
    ) {
    }

    /** @return array{available: bool, reason?: string} */
    public static function status(Env $env): array
    {
        $off = $env->falsy('BIBLE_ENABLED');
        return !$off && $env->get('YVP_APP_KEY') !== null ? ['available' => true] : [
            'available' => false,
            'reason' => $off
                ? 'Bible passage lookup is switched off for this server.'
                : 'Bible passage lookup is not configured on this server.',
        ];
    }

    /**
     * @param list<string> $languages Empty for every language the server offers
     * @return list<Translation>
     * @throws LookupFailed
     */
    public function translations(?Account $who, string $address, array $languages): array
    {
        $this->allow($who, $address);
        $found = $this->catalog($languages);
        return $found === [] ? throw new LookupFailed(Outcome::ProviderUnavailable, 'empty catalog') : $found;
    }

    /**
     * @return array{passage: array<string, mixed>, verses: int}
     * @throws LookupFailed
     */
    public function passage(?Account $who, string $address, int $translationId, string $typed): array
    {
        /* Read first, so a typing mistake is explained as one and costs nothing. */
        try {
            $reference = Reference::parse($typed);
        } catch (ReferenceRefused $refused) {
            throw new LookupFailed(Outcome::InvalidReference, shown: $refused->getMessage());
        }
        $this->allow($who, $address);
        $translation = null;
        foreach ($this->catalog([]) as $one) {
            $translation = $one->id === $translationId ? $one : $translation;
        }
        /* Never another translation in its place: those would be somebody else's words under this name. */
        if ($translation === null) {
            throw new LookupFailed(Outcome::TranslationUnavailable);
        }
        $found = $this->provider()->passage($translation->id, $reference->usfm());
        return [
            'passage' => (new SavedPassage(
                $translation->id,
                $translation->abbreviation,
                $translation->name,
                $found['passageId'],
                $found['reference'],
                $found['content'],
                $translation->copyright,
                $translation->publisherUrl,
                $translation->youVersionUrl,
                Time::now(),
            ))->shown(),
            'verses' => $reference->count(),
        ];
    }

    private function allow(?Account $who, string $address): void
    {
        if (!self::status($this->env)['available']) {
            throw new LookupFailed(Outcome::NotConfigured, 'switched off or no key');
        }
        $limit = $this->env->positive('BIBLE_RATE_LIMIT_PER_MINUTE', 30);
        /* A household or a school shares one address, so an address may ask more often. */
        $wait = $this->limits->take('bible', $who->id ?? $address, $limit)
            ?? $this->limits->take('bible-address', $address, $limit * 4);
        if ($wait !== null) {
            throw new LookupFailed(Outcome::RateLimited, 'our own limit', retryAfterSeconds: $wait);
        }
    }

    /**
     * @param list<string> $languages
     * @return list<Translation> Each once, in the order of the languages
     */
    private function catalog(array $languages): array
    {
        $wanted = array_values(array_unique($languages ?: $this->languages()));
        $known = $this->kept($wanted);
        if (count($known) < count($wanted)) {
            /* One request fetches the list; the others wait for it, then read it. */
            $lock = 'SELECT GET_LOCK(CONCAT(LEFT(DATABASE(), 50), ".bible"), 20)';
            $this->db->value($lock);
            try {
                $known = $this->kept($wanted);
                $missing = array_values(array_diff($wanted, array_keys($known)));
                $known += $missing === [] ? [] : $this->learn($missing, $known !== []);
            } finally {
                $this->db->value(str_replace(['GET_LOCK', ', 20'], ['RELEASE_LOCK', ''], $lock));
            }
        }
        $found = [];
        foreach ($wanted as $language) {
            foreach ($known[$language] ?? [] as $translation) {
                $found[$translation->id] ??= $translation;
            }
        }
        return array_values($found);
    }

    /**
     * @param list<string> $languages
     * @return array<string, list<Translation>> Only the languages still remembered
     */
    private function kept(array $languages): array
    {
        $kept = [];
        foreach ($languages as $language) {
            $rows = json_decode((new Cache($this->db))->get("bible-{$language}") ?? '', true);
            if (is_array($rows)) {
                $kept[$language] = array_values(array_filter(array_map(Translation::read(...), $rows)));
            }
        }
        return $kept;
    }

    /**
     * One language failing must not take the others away. When all of them
     * fail, that is an outage, and nothing about it is remembered.
     *
     * @param list<string> $languages
     * @return array<string, list<Translation>>
     */
    private function learn(array $languages, bool $haveOthers): array
    {
        $provider = $this->provider();
        $answers = $provider->translations($languages);
        $lists = array_filter($answers, is_array(...));
        if ($lists === [] && !$haveOthers) {
            throw self::mostUseful(array_values(array_filter(
                $answers,
                static fn (array|LookupFailed $answer): bool => $answer instanceof LookupFailed,
            )));
        }
        $details = $provider->details(array_merge(...array_values($lists)));
        $learned = [];
        foreach ($languages as $language) {
            $list = $lists[$language] ?? [];
            $learned[$language] = array_map(
                static fn (Translation $one): Translation => $details[$one->id] ?? $one,
                $list,
            );
            $complete = $list !== [] && array_diff(array_column($list, 'id'), array_keys($details)) === [];
            (new Cache($this->db))->put(
                "bible-{$language}",
                json_encode(array_column($learned[$language], 'row'), JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE),
                $complete ? $this->env->positive('BIBLE_CATALOG_TTL_MS', self::DAY) : self::SOON,
            );
        }
        return $learned;
    }

    /** @param list<LookupFailed> $failures A refused key explains all the others; a limit can be waited out */
    private static function mostUseful(array $failures): LookupFailed
    {
        foreach ([Outcome::NotConfigured, Outcome::RateLimited] as $outcome) {
            foreach ($failures as $failure) {
                if ($failure->outcome === $outcome) {
                    return $failure;
                }
            }
        }
        return $failures[0] ?? new LookupFailed(Outcome::ProviderUnavailable, 'no language could be listed');
    }

    private function provider(): YouVersion
    {
        return new YouVersion(
            rtrim($this->env->get('YVP_API_BASE_URL') ?? 'https://api.youversion.com/v1', '/'),
            $this->env->get('YVP_APP_KEY') ?? '',
            $this->env->positive('BIBLE_REQUEST_TIMEOUT_MS', 8_000),
            $this->fetch,
        );
    }

    /** @return list<string> */
    private function languages(): array
    {
        $set = array_filter(
            array_map(trim(...), explode(',', strtolower($this->env->get('BIBLE_LANGUAGES') ?? ''))),
            static fn (string $tag): bool => preg_match(self::LANGUAGE, $tag) === 1,
        );
        return array_values($set) ?: self::LANGUAGES;
    }
}
