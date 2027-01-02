<?php

declare(strict_types=1);

namespace Chat\Library;

use Chat\Auth\Account;
use Chat\Bible\SavedPassages;
use Chat\Database;
use Chat\Notes\NoteInput;
use Chat\Notes\Notes;
use Chat\Reflections\Format;
use Chat\Reflections\Reflection;
use Chat\Reflections\Reflections;
use Chat\Tags\TagCheck;
use Chat\Tags\TagRegistry;
use Chat\Time;

/** Somebody's writing out to a file, and back in as new private copies. */
final class Backup
{
    public function __construct(
        private readonly Database $db,
        private readonly Reflections $reflections,
        private readonly SavedPassages $passages,
        private readonly Notes $notes,
        private readonly TagRegistry $tags,
    ) {
    }

    /** @return array<string, mixed> */
    public function export(Account $owner, Selection $selection): array
    {
        $passages = $selection->reflections ? $this->passages->everything($owner) : [];
        return [
            'kind' => ImportFile::KIND,
            'schemaVersion' => 1,
            'exportedAt' => Time::now(),
            'reflections' => array_map(static fn (Reflection $one): array => [
                'format' => $one->format,
                'title' => $one->title,
                'scriptureReference' => $one->reference,
                'tags' => $one->tags,
                'createdAt' => $one->createdAt,
                'updatedAt' => $one->updatedAt,
                'sections' => self::written($one),
                'passage' => ($passages[$one->key] ?? null)?->exported(),
            ], $selection->reflections ? $this->reflections->of($owner) : []),
            'notes' => array_map(static fn (array $note): array => [
                'title' => $note['title'],
                'body' => $note['body'],
                'pinned' => $note['pinned'],
                'archived' => $note['archived'],
                'deleted' => $note['deletedAt'] !== null,
                'createdAt' => $note['createdAt'],
                'updatedAt' => $note['updatedAt'],
            ], $selection->notes ? $this->notes->everything($owner) : []),
        ];
    }

    /**
     * All of it is kept or, if something breaks, none of it. What is too long
     * is skipped and named, never cut.
     *
     * @return array{imported: array{reflections: int, notes: int}, skipped: list<array{kind: string, reason: string}>}
     */
    public function import(Account $owner, ImportFile $file, Selection $selection): array
    {
        return $this->db->transaction(function () use ($owner, $file, $selection): array {
            $imported = ['reflections' => 0, 'notes' => 0];
            $skipped = [];
            /* Lists show the newest first, so the last in the file goes in first. */
            foreach (array_reverse($selection->reflections ? $file->reflections : []) as $reflection) {
                $problem = $reflection->problem();
                if ($problem === null) {
                    $this->addReflection($owner, $reflection);
                    $imported['reflections']++;
                } else {
                    array_unshift($skipped, ['kind' => 'reflection', 'reason' => $problem]);
                }
            }
            $skippedNotes = [];
            foreach (array_reverse($selection->notes ? $file->notes : []) as $note) {
                $problem = $note->problem();
                if ($problem === null) {
                    $this->addNote($owner, $note);
                    $imported['notes']++;
                } else {
                    array_unshift($skippedNotes, ['kind' => 'note', 'reason' => $problem]);
                }
            }
            return ['imported' => $imported, 'skipped' => [...$skipped, ...$skippedNotes]];
        });
    }

    private function addReflection(Account $owner, ImportedReflection $from): void
    {
        $title = $from->title ?: $from->reference ?? 'Imported reflection';
        $made = $this->reflections->create($owner, $from->format, $title, $from->reference);
        $tags = TagCheck::of($from->tags)->accepted;
        if ($tags !== []) {
            $this->reflections->describe($made, $from->format, $title, $from->reference, $tags);
            $this->tags->record($owner, $tags, false);
        }
        foreach ($from->sections as $name => $section) {
            $this->reflections->write($made, $name, $section['content'], $section['authorOrigin']);
        }
        if ($from->passage !== null) {
            $this->passages->save($made, $from->passage);
        }
    }

    private function addNote(Account $owner, ImportedNote $from): void
    {
        $made = $this->notes->create($owner, new NoteInput(
            $from->title,
            $from->body,
            $from->pinned && !$from->deleted,
            $from->archived && !$from->deleted,
        ));
        if ($from->deleted) {
            $this->notes->trash($owner, $made['id']);
        }
    }

    /** @return array<string, array{content: string, authorOrigin: string}> */
    private static function written(Reflection $reflection): array
    {
        $written = [];
        foreach ([...Format::SECTIONS[Format::FULL], ...Format::SECTIONS[Format::CONDENSED]] as $name) {
            if ($reflection->text($name) !== '') {
                $written[$name] = $reflection->written[$name];
            }
        }
        return $written;
    }
}
