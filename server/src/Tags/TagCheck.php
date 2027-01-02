<?php

declare(strict_types=1);

namespace Chat\Tags;

use Chat\Text;

/**
 * The gate every tag passes before it is written down anywhere. One refused
 * word never costs somebody the rest of what they were saving.
 */
final class TagCheck
{
    /** The same sentence for every reason, so it cannot be used to map the word list. */
    public const MESSAGE = "This tag isn't allowed. Please choose another.";

    /**
     * @param list<array{tag: string, label: string}> $accepted
     * @param list<array{input: string, refusal: string}> $refused
     */
    private function __construct(public readonly array $accepted, public readonly array $refused)
    {
    }

    /** @param mixed $given A list of words, a list of {tag, label}, or one typed line */
    public static function of(mixed $given): self
    {
        $accepted = [];
        $refused = [];
        foreach (self::strings($given) as $raw) {
            $text = Text::trim($raw);
            if ($text === '') {
                continue;
            }
            $tag = Hashtags::canonical($text);
            $refusal = match (true) {
                $tag === '' => 'tag_empty',
                Text::length($tag) < 2 => 'tag_too_short',
                !WordList::allows($text, $tag) => 'tag_not_allowed',
                default => null,
            };
            if ($refusal !== null) {
                $refused[] = ['input' => $text, 'refusal' => $refusal];
                continue;
            }
            $accepted[$tag] ??= ['tag' => $tag, 'label' => Hashtags::label($text) ?: $tag];
            if (count($accepted) >= Hashtags::PER_REFLECTION) {
                break;
            }
        }
        return new self(array_values($accepted), $refused);
    }

    /** @return list<string> */
    private static function strings(mixed $given): array
    {
        if (is_string($given)) {
            $parsed = json_decode($given, true);
            return is_array($parsed) && array_is_list($parsed) ? self::strings($parsed) : Text::words($given);
        }
        if (!is_array($given) || !array_is_list($given)) {
            return [];
        }
        return array_map(static function (mixed $item): string {
            if (is_array($item)) {
                $item = $item['label'] ?? $item['tag'] ?? '';
            }
            return is_scalar($item) ? (string) $item : '';
        }, $given);
    }
}
