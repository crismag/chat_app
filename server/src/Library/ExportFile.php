<?php

declare(strict_types=1);

namespace Chat\Library;

use Chat\Reflections\Format;
use Chat\Text;

/** Writes an archive as JSON, to import again, or as Markdown, to read. */
final class ExportFile
{
    /** @param array<string, mixed> $archive */
    public static function json(array $archive): string
    {
        foreach ($archive['reflections'] as $index => $reflection) {
            /* With nothing written it is still {} and not []. */
            $archive['reflections'][$index]['sections'] = (object) $reflection['sections'];
        }
        $text = json_encode($archive, JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES
            | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_LINE_TERMINATORS);
        return Text::replace('/^( +)\1/m', '$1', $text) . "\n";
    }

    /** @param array<string, mixed> $archive */
    public static function markdown(array $archive): string
    {
        $lines = ['# C.H.A.T. library', '', "Exported {$archive['exportedAt']}", ''];
        foreach ($archive['reflections'] as $index => $one) {
            array_push($lines, ...($index === 0 ? ['## Reflections', ''] : ['---', '']));
            array_push($lines, '### ' . ($one['title'] ?: 'Untitled reflection'), '');
            if (($one['scriptureReference'] ?? '') !== '') {
                $lines[] = "**Scripture:** {$one['scriptureReference']}";
            }
            $lines[] = '**Format:** ' . ($one['format'] === Format::CONDENSED ? 'Short' : 'Full C.H.A.T.');
            if ($one['tags'] !== []) {
                $lines[] = '**Tags:** ' . implode(', ', array_column($one['tags'], 'label'));
            }
            array_push($lines, "**Written:** {$one['createdAt']}", '');
            foreach ($one['sections'] as $name => $section) {
                $text = Text::trim($section['content']);
                if ($text !== '') {
                    array_push($lines, '#### ' . ucfirst($name), '', str_replace("\r\n", "\n", $text), '');
                }
            }
        }
        foreach ($archive['notes'] as $index => $note) {
            array_push($lines, ...($index === 0 ? ['## Notes', ''] : ['---', '']));
            array_push($lines, '### ' . ($note['title'] ?: 'Untitled note'), '');
            $flags = array_keys(array_filter([
                '**Pinned**' => $note['pinned'],
                '**Archived**' => $note['archived'],
                '**In trash**' => $note['deleted'],
            ]));
            if ($flags !== []) {
                array_push($lines, implode(' · ', $flags), '');
            }
            $body = Text::trim($note['body']);
            if ($body !== '') {
                array_push($lines, str_replace("\r\n", "\n", $body), '');
            }
        }
        return Text::trim(implode("\n", $lines)) . "\n";
    }
}
