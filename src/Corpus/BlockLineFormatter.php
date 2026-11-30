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
        $text = self::singleLine($block->readableText());

        return '[' . $quoted . self::label($block) . ']' . ($text === '' ? '' : ' ' . $text);
    }

    public static function titleLine(?string $title): string
    {
        return 'TITLE: ' . ($title === null ? '(none)' : self::singleLine($title));
    }

    private static function label(TextBlock $block): string
    {
        $kind = $block->kind->value;
        $firstRow = $block->rows[0] ?? null;

        return match ($kind) {
            'heading' => 'H' . $block->level,
            'list-item' => 'LI' . $block->level . ' ' . $block->marker,
            'footnote' => 'FN ' . $block->marker,
            'table' => 'TABLE ' . count($block->rows) . 'x' . ($firstRow === null ? 0 : count($firstRow->cells)),
            'figure-hint' => 'FIGURE-HINT p' . $block->number . ' n' . $block->count,
            'graphic-hint' => 'GRAPHIC-HINT p' . $block->number . ' n' . $block->count,
            default => strtoupper($kind),
        };
    }

    private static function singleLine(string $text): string
    {
        $withMarkers = (string) preg_replace('/\x{E000}(\d+)\x{E001}/u', '{^$1}', $text);

        return trim((string) preg_replace('/\s+/u', ' ', $withMarkers));
    }
}
