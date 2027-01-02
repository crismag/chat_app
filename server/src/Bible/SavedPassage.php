<?php

declare(strict_types=1);

namespace Chat\Bible;

use Chat\Text;
use Chat\Time;

/** The exact words a reflection was written about, and whose they are. */
final class SavedPassage
{
    private const PROVIDER = 'youversion';

    public function __construct(
        private readonly int $translationId,
        private readonly string $abbreviation,
        private readonly string $name,
        private readonly string $passageId,
        private readonly string $reference,
        private readonly string $content,
        private readonly ?string $copyright,
        private readonly ?string $publisherUrl,
        private readonly ?string $youVersionUrl,
        private readonly string $retrievedAt,
    ) {
    }

    /**
     * What a browser or an imported file says it is. Null when anything that
     * must be there is missing or too long.
     *
     * @param array<mixed> $body
     */
    public static function read(array $body): ?self
    {
        $text = static function (mixed $value, int $maximum): ?string {
            $trimmed = is_string($value) ? Text::trim($value) : '';
            return $trimmed === '' || Text::length($trimmed) > $maximum ? null : $trimmed;
        };
        $id = $body['translationId'] ?? null;
        $abbreviation = $text($body['abbreviation'] ?? null, 40);
        $name = $text($body['name'] ?? null, 200);
        $passageId = $text($body['passageId'] ?? null, 60);
        $reference = $text($body['reference'] ?? null, 120);
        $content = $text($body['content'] ?? null, 20_000);
        $retrievedAt = Time::read($text($body['retrievedAt'] ?? null, 40) ?? '');
        if (
            !is_int($id) || $id <= 0 || $id > 2_147_483_647 || $abbreviation === null || $name === null
            || $passageId === null || $reference === null || $content === null || $retrievedAt === null
        ) {
            return null;
        }
        $links = is_array($body['links'] ?? null) ? $body['links'] : [];
        return new self(
            $id,
            $abbreviation,
            $name,
            $passageId,
            $reference,
            $content,
            $text($body['copyright'] ?? null, 4_000),
            $text($links['publisher'] ?? null, 500),
            $text($links['youVersion'] ?? null, 500),
            $retrievedAt,
        );
    }

    /** @param array<string, mixed> $row */
    public static function fromRow(array $row): self
    {
        return new self(
            (int) $row['translation_id'],
            $row['abbreviation'],
            $row['name'],
            $row['passage_id'],
            $row['reference'],
            $row['content'],
            $row['copyright'],
            $row['publisher_url'],
            $row['you_version_url'],
            (string) Time::iso($row['retrieved_at']),
        );
    }

    /** @return array<string, mixed> Column names and values */
    public function row(): array
    {
        return [
            'provider' => self::PROVIDER,
            'translation_id' => $this->translationId,
            'abbreviation' => $this->abbreviation,
            'name' => $this->name,
            'passage_id' => $this->passageId,
            'reference' => $this->reference,
            'content' => $this->content,
            'copyright' => $this->copyright,
            'publisher_url' => $this->publisherUrl,
            'you_version_url' => $this->youVersionUrl,
            'retrieved_at' => Time::stored($this->retrievedAt),
        ];
    }

    /** @return array<string, mixed> A notice or link we were not given is left out, never made up */
    public function shown(): array
    {
        $given = static fn (mixed $value): bool => $value !== null && $value !== [];
        return array_filter([
            'provider' => self::PROVIDER,
            'translationId' => $this->translationId,
            'abbreviation' => $this->abbreviation,
            'name' => $this->name,
            'passageId' => $this->passageId,
            'reference' => $this->reference,
            'content' => $this->content,
            'copyright' => $this->copyright,
            'links' => array_filter(
                ['publisher' => $this->publisherUrl, 'youVersion' => $this->youVersionUrl],
                $given,
            ),
            'retrievedAt' => $this->retrievedAt,
        ], $given);
    }

    /** @return array<string, mixed> The same, as an exported file holds it */
    public function exported(): array
    {
        return array_filter([
            'reference' => $this->reference,
            'abbreviation' => $this->abbreviation,
            'name' => $this->name,
            'content' => $this->content,
            'translationId' => $this->translationId,
            'passageId' => $this->passageId,
            'copyright' => $this->copyright,
            'retrievedAt' => $this->retrievedAt,
        ], static fn (mixed $value): bool => $value !== null);
    }
}
