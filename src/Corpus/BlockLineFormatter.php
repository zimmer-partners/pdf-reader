<?php

declare(strict_types=1);

namespace PdfReader\Corpus;

use PdfReader\Document\TextBlock;

/**
 * One line of text per block of a document: `[H2] 2.1 Titel`, `[Q LI1 1.] Frage?`, `[TABLE 4x3] cell text ...`,
 * `[FIGURE-HINT p5 n2]`. A footnote marker is written as `{^3}`. Used by the worker of the corpus comparison, which
 * loads this file by its path and structures with the classes of another git state: it only relies on what TextBlock
 * offered since release 2.4.0 and matches the kind by its string value, because states differ in the kinds they know.
 *
 * @internal Part of the corpus tool, not part of the public API (use CorpusCommand, PdfSource and its loaders).
 */
final class BlockLineFormatter
{
    public static function line(TextBlock $block): string
    {
        $quoted = property_exists($block, 'quoted') && $block->quoted === true ? 'Q ' : '';
        $text = self::singleLine(self::textWithMarkers($block));

        return '[' . $quoted . self::label($block) . ']' . ($text === '' ? '' : ' ' . $text);
    }

    public static function titleLine(?string $title): string
    {
        return 'TITLE: ' . ($title === null ? '(none)' : self::singleLine($title));
    }

    private static function textWithMarkers(TextBlock $block): string
    {
        if ($block->kind->value !== 'table') {
            return self::withMarkers($block->text, get_object_vars($block)['spans'] ?? null);
        }

        $texts = [];

        foreach ($block->rows as $row) {
            foreach ($row->cells as $cell) {
                $texts[] = self::withMarkers($cell->text, get_object_vars($cell)['spans'] ?? null);
            }
        }

        return implode(' ', $texts);
    }

    private static function label(TextBlock $block): string
    {
        $kind = $block->kind->value;
        $firstRow = $block->rows[0] ?? null;
        // The worker also reads blocks of older git states, where a hint kept its page in `number`.
        $properties = get_object_vars($block);
        $hintPage = $properties['pdfPage'] ?? $properties['number'] ?? null;

        return match ($kind) {
            'heading' => 'H' . $block->level,
            'list-item' => 'LI' . $block->level . ' ' . $block->marker,
            'footnote' => 'FN ' . $block->marker,
            'table' => 'TABLE ' . count($block->rows) . 'x' . ($firstRow === null ? 0 : count($firstRow->cells)),
            'figure-hint' => 'FIGURE-HINT p' . $hintPage . ' n' . $block->count,
            'graphic-hint' => 'GRAPHIC-HINT p' . $hintPage . ' n' . $block->count,
            'custom' => 'CUSTOM ' . ($properties['customKind'] ?? ''),
            default => strtoupper($kind),
        };
    }

    /**
     * The text with `{^<target>}` at every footnote span (the spans of a state before this release do not exist: its text still holds placeholders).
     *
     * @param mixed $spans
     */
    private static function withMarkers(string $text, mixed $spans): string
    {
        if (is_array($spans)) {
            foreach (array_reverse($spans) as $span) {
                if ($span->kind->value === 'footnote') {
                    $text = mb_substr($text, 0, $span->end) . '{^' . $span->target . '}' . mb_substr($text, $span->end);
                }
            }
        }

        return $text;
    }

    private static function singleLine(string $text): string
    {
        $withMarkers = (string) preg_replace('/\x{E000}(\d+)\x{E001}/u', '{^$1}', $text);

        return trim((string) preg_replace('/\s+/u', ' ', $withMarkers));
    }
}
