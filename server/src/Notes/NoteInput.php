<?php

declare(strict_types=1);

namespace Chat\Notes;

use Chat\Text;
use InvalidArgumentException;

/** What a request may change about a note. Null means "leave it alone". */
final class NoteInput
{
    public const TITLE_MAXIMUM = 200;
    public const BODY_MAXIMUM = 20_000;

    public function __construct(
        public readonly ?string $title = null,
        public readonly ?string $body = null,
        public readonly ?bool $pinned = null,
        public readonly ?bool $archived = null,
    ) {
    }

    /**
     * Too much text is refused and never shortened.
     *
     * @param array<mixed> $body
     * @throws InvalidArgumentException with the sentence to show
     */
    public static function read(array $body): self
    {
        if ($body !== [] && array_is_list($body)) {
            throw new InvalidArgumentException('A JSON object is required.');
        }
        return new self(
            self::text($body, 'title', self::TITLE_MAXIMUM),
            self::text($body, 'body', self::BODY_MAXIMUM),
            self::flag($body, 'pinned'),
            self::flag($body, 'archived'),
        );
    }

    /** @param array<mixed> $body */
    private static function text(array $body, string $field, int $maximum): ?string
    {
        if (!array_key_exists($field, $body)) {
            return null;
        }
        $name = ucfirst($field);
        $value = $body[$field];
        if (!is_string($value)) {
            throw new InvalidArgumentException("{$name} must be a string.");
        }
        $over = Text::length($value) - $maximum;
        if ($over > 0) {
            throw new InvalidArgumentException("{$name} is {$over} characters over its maximum of {$maximum}.");
        }
        return $value;
    }

    /** @param array<mixed> $body */
    private static function flag(array $body, string $field): ?bool
    {
        if (!array_key_exists($field, $body)) {
            return null;
        }
        $value = $body[$field];
        return is_bool($value)
            ? $value
            : throw new InvalidArgumentException(ucfirst($field) . ' must be true or false.');
    }
}
