<?php

declare(strict_types=1);

namespace Chat\Bible;

/** Every way a lookup can fail. The names are in packages/shared/src/bible.ts. */
enum Outcome: string
{
    case NotConfigured = 'bible_not_configured';
    case InvalidRequest = 'invalid_request';
    case InvalidReference = 'invalid_reference';
    case TranslationUnavailable = 'translation_unavailable';
    case PassageNotFound = 'passage_not_found';
    case RateLimited = 'rate_limited';
    case Timeout = 'timeout';
    case ProviderUnavailable = 'provider_unavailable';
    case InvalidProviderResponse = 'invalid_provider_response';

    public function status(): int
    {
        return match ($this) {
            self::InvalidRequest, self::InvalidReference => 400,
            self::PassageNotFound => 404,
            self::TranslationUnavailable => 409,
            self::RateLimited => 429,
            self::ProviderUnavailable, self::InvalidProviderResponse => 502,
            self::NotConfigured => 503,
            self::Timeout => 504,
        };
    }

    public function message(): string
    {
        $unchanged = ' Your reflection has not been changed.';
        return match ($this) {
            self::NotConfigured => 'Bible passage lookup is not configured.',
            self::InvalidRequest => 'That request could not be understood.',
            self::InvalidReference => 'That reference could not be understood.',
            self::TranslationUnavailable => 'That translation is not available.' . $unchanged,
            self::PassageNotFound => 'That passage is not in this translation.' . $unchanged,
            self::RateLimited => 'Too many passage lookups just now. Try again in a moment.',
            self::Timeout => 'Bible passage lookup took too long.' . $unchanged,
            self::ProviderUnavailable => 'Bible passage lookup is unavailable right now.' . $unchanged,
            self::InvalidProviderResponse => 'Bible passage lookup returned something unexpected.' . $unchanged,
        };
    }
}
