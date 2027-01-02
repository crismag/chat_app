<?php

declare(strict_types=1);

namespace Chat\Bible;

use Locale;

/** One Bible translation, as the provider lists it. */
final class Translation
{
    /** What people type for a language when it is not the name on the list. */
    private const ALSO_CALLED = [
        'tl' => ['Tagalog', 'Pilipino'],
        'fil' => ['Tagalog', 'Pilipino'],
        'ceb' => ['Bisaya', 'Binisaya', 'Visayan'],
        'zh' => ['Mandarin', 'Putonghua'],
        'es' => ['Castilian', 'Espanol', 'Español'],
        'pt' => ['Portugues', 'Português', 'Brazilian'],
        'de' => ['Deutsch'],
        'fr' => ['Francais', 'Français'],
        'nl' => ['Flemish', 'Nederlands'],
        'ar' => ['Arabic'],
        'he' => ['Hebrew', 'Ivrit'],
        'el' => ['Greek'],
        'id' => ['Bahasa', 'Bahasa Indonesia'],
        'ms' => ['Bahasa Melayu', 'Malay'],
        'sw' => ['Kiswahili'],
        'hi' => ['Hindustani'],
        'ko' => ['Hangul'],
        'ja' => ['Nihongo'],
        'vi' => ['Tieng Viet', 'Tiếng Việt'],
        'fa' => ['Farsi'],
    ];
    /** Offered first when nobody has chosen. */
    private const PREFERRED = ['NIV', 'NIRV', 'AMP', 'BSB'];

    /** @param array<string, mixed> $row The provider's own fields */
    private function __construct(
        public readonly int $id,
        /** The provider's name: NIV11. */
        private readonly string $code,
        /** The reader's name: NIV. */
        public readonly string $abbreviation,
        public readonly string $name,
        private readonly string $language,
        public readonly ?string $copyright,
        public readonly ?string $publisherUrl,
        public readonly ?string $youVersionUrl,
        public readonly array $row,
    ) {
    }

    /** Null when the entry is not a usable translation. */
    public static function read(mixed $row): ?self
    {
        if (!is_array($row) || !is_int($row['id'] ?? null) || $row['id'] <= 0) {
            return null;
        }
        $text = static function (string $field) use ($row): ?string {
            $value = is_string($row[$field] ?? null) ? trim($row[$field]) : '';
            return $value === '' ? null : $value;
        };
        $code = $text('abbreviation');
        $name = $text('localized_title') ?? $text('title');
        $language = $text('language_tag');
        if ($code === null || $name === null || $language === null) {
            return null;
        }
        return new self(
            $row['id'],
            $code,
            $text('localized_abbreviation') ?? $code,
            $name,
            $language,
            $text('copyright'),
            $text('publisher_url'),
            $text('youversion_deep_link'),
            array_intersect_key($row, array_flip([
                'id', 'abbreviation', 'localized_abbreviation', 'localized_title', 'title', 'language_tag',
                'copyright', 'publisher_url', 'youversion_deep_link',
            ])),
        );
    }

    /** @return array<string, mixed> */
    public function shown(): array
    {
        $primary = strtolower(preg_split('/[-_]/', $this->language)[0] ?? '');
        /* ICU calls `tl` Tagalog and `fil` Filipino; readers see one name for the language. */
        $tag = (string) preg_replace('/^tl\b/i', 'fil', $this->language);
        return array_filter([
            'id' => $this->id,
            'abbreviation' => $this->abbreviation,
            'name' => $this->name,
            'language' => $this->language,
            'languageName' => Locale::getDisplayName($tag, 'en') ?: $this->language,
            'languageAliases' => self::ALSO_CALLED[$primary] ?? null,
            'copyright' => $this->copyright,
            'publisherUrl' => $this->publisherUrl,
            'youVersionUrl' => $this->youVersionUrl,
        ], static fn (mixed $value): bool => $value !== null);
    }

    /**
     * The one to offer first. The provider calls the NIV "NIV11", so names are
     * compared loosely, but a closer match always wins: "NIV" must never turn
     * into the NIrV.
     *
     * @param list<self> $translations
     */
    public static function preferred(array $translations): ?self
    {
        foreach (self::PREFERRED as $wanted) {
            foreach ([0, 1, 2] as $closeness) {
                $found = array_values(array_filter(
                    $translations,
                    static fn (self $one): bool => in_array($wanted, $one->names()[$closeness], true),
                ));
                usort($found, static fn (self $a, self $b): int
                    => [strlen(self::plain($a->code)), $a->id] <=> [strlen(self::plain($b->code)), $b->id]);
                if ($found !== []) {
                    return $found[0];
                }
            }
        }
        return $translations[0] ?? null;
    }

    /** @return array{list<string>, list<string>, list<string>} What it answers to, closest first */
    private function names(): array
    {
        $exact = [self::plain($this->code), self::plain($this->abbreviation)];
        $noEdition = array_map(static fn (string $name): string => (string) preg_replace('/\d+$/', '', $name), $exact);
        $noLanguage = [(string) preg_replace('/^(ENG|SPA|FRA|DEU|POR)(?=[A-Z])/', '', $noEdition[0]), $noEdition[1]];
        $noRegion = array_map(
            static fn (string $name): string => (string) preg_replace('/^([A-Z]{3,})(US|UK|GB|AU|CA)$/', '$1', $name),
            $noLanguage,
        );
        return [$exact, $noEdition, $noRegion];
    }

    private static function plain(string $name): string
    {
        return (string) preg_replace('/[^A-Z0-9]/', '', strtoupper($name));
    }
}
