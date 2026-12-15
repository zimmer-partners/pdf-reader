<?php

declare(strict_types=1);

namespace PdfReader\Corpus;

use PdfReader\Document\TableCell;
use PdfReader\Document\TableRow;
use PdfReader\Document\TextBlock;

/**
 * The tables of a document as JSON, for the table measure: a list of tables in reading order, each with its rows, each
 * row with its header mark and the texts of its cells. A footnote marker is written as `{^3}`, whitespace is collapsed.
 * Loaded by the worker of the corpus comparison by its path, like BlockLineFormatter: it only relies on what TextBlock,
 * TableRow and TableCell offer since release 1.0.0 and matches the kind by its string value.
 *
 * @internal Part of the corpus tool, not part of the public API (use CorpusCommand, PdfSource and its loaders).
 */
final class TableJsonFormatter
{
    /**
     * @param list<TextBlock> $blocks
     */
    public static function json(array $blocks): string
    {
        $tables = [];

        foreach ($blocks as $block) {
            if ($block->kind->value === 'table') {
                $tables[] = ['rows' => array_map(self::row(...), $block->rows)];
            }
        }

        return json_encode($tables, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR) . "\n";
    }

    /**
     * @return array{header: bool, cells: list<string>}
     */
    private static function row(TableRow $row): array
    {
        return ['header' => $row->header, 'cells' => array_map(static fn(TableCell $cell): string => self::cellText($cell->text, get_object_vars($cell)['spans'] ?? null), $row->cells)];
    }

    private static function cellText(string $text, mixed $spans): string
    {
        $withMarkers = (string) preg_replace('/\x{E000}(\d+)\x{E001}/u', '{^$1}', self::withMarkers(mb_scrub($text), $spans));

        return trim((string) preg_replace('/\s+/u', ' ', $withMarkers));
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
}
