<?php

declare(strict_types=1);

namespace PdfReader\Render;

use PdfReader\Document\CellAlignment;
use PdfReader\Document\InlineSpan;
use PdfReader\Document\TableCell;
use PdfReader\Document\TableRow;
use PdfReader\Document\TextBlock;

/**
 * Writes a table block as a GFM table. GFM has no spans: the text of a spanning cell stands in its first cell, the cells
 * it covers are empty.
 *
 * @internal Helper of the Markdown renderer, not part of the public API.
 */
final readonly class MarkdownTableWriter
{
    private const NO_BREAK_SPACE = "\u{00A0}";

    /** Markdown has no indentation inside a table cell, so a label is indented by no-break spaces. */
    private const NO_BREAK_SPACES_PER_INDENT_LEVEL = 2;

    private const LEFT_ALIGNED_DELIMITER = ' --- ';
    private const RIGHT_ALIGNED_DELIMITER = ' ---: ';
    private const EMPTY_HEADER_CELL = '   ';

    /** White space of every kind, also the no-break space, at the start or the end of a text. */
    private const OUTER_WHITE_SPACE_PATTERN = '/^[\s\p{Z}]+|[\s\p{Z}]+$/u';

    /**
     * A GFM table. Its header row is the first row when that is a header row, otherwise an empty one (GFM needs one);
     * further header rows are written as body rows, because GFM has only one.
     */
    public function buildTable(TextBlock $block, MarkdownInlineFormatter $formatter): string
    {
        $firstRow = $block->rows[0];
        $headerRow = $firstRow->header ? $firstRow : null;
        $bodyRows = $headerRow === null ? $block->rows : array_slice($block->rows, 1);

        $lines = [
            $headerRow === null ? '|' . str_repeat(self::EMPTY_HEADER_CELL . '|', count($firstRow->cells)) : $this->buildRow($headerRow, $formatter),
            $this->buildDelimiterRow($headerRow, $bodyRows),
        ];

        foreach ($bodyRows as $row) {
            $lines[] = $this->buildRow($row, $formatter);
        }

        return implode("\n", $lines);
    }

    /**
     * The row below the header: a column is right-aligned when its cells are.
     *
     * @param list<TableRow> $bodyRows
     */
    private function buildDelimiterRow(?TableRow $headerRow, array $bodyRows): string
    {
        $columnCount = count(($headerRow ?? $bodyRows[0])->cells);
        $delimiters = [];

        foreach (range(0, $columnCount - 1) as $position) {
            $isRightAligned = $this->decideAlignmentOfColumn($position, $headerRow, $bodyRows) === CellAlignment::Right;
            $delimiters[] = $isRightAligned ? self::RIGHT_ALIGNED_DELIMITER : self::LEFT_ALIGNED_DELIMITER;
        }

        return '|' . implode('|', $delimiters) . '|';
    }

    /**
     * The alignment of the first non-empty body cell of the column; without body cells the one of the header cell.
     *
     * @param list<TableRow> $bodyRows
     */
    private function decideAlignmentOfColumn(int $position, ?TableRow $headerRow, array $bodyRows): CellAlignment
    {
        foreach ($bodyRows as $row) {
            if ($this->trimOuterWhiteSpace($row->cells[$position]->text) !== '') {
                return $row->cells[$position]->alignment;
            }
        }

        return $headerRow === null ? CellAlignment::Left : $headerRow->cells[$position]->alignment;
    }

    private function buildRow(TableRow $row, MarkdownInlineFormatter $formatter): string
    {
        $cells = array_map(fn(TableCell $cell): string => $this->buildCell($cell, $formatter), $row->cells);

        return '| ' . implode(' | ', $cells) . ' |';
    }

    /**
     * Line breaks become <br>, bold and italic become emphasis around the trimmed text (nothing for a cell without
     * visible text), the indent of a label becomes no-break spaces in front of it.
     */
    private function buildCell(TableCell $cell, MarkdownInlineFormatter $formatter): string
    {
        $lines = $this->visibleLinesOfCell($cell);

        if ($lines === []) {
            return '';
        }

        $hasSpans = array_filter($lines, static fn(array $line): bool => $line[1] !== []) !== [];
        $lines = array_map(static fn(array $line): string => $formatter->format($line[0], $line[1]), $lines);
        $content = implode('<br>', $lines);

        // A text of nothing but placeholder characters has no visible content either; a marker is visible content.
        if (!$hasSpans && str_replace('<br>', '', $content) === '') {
            return '';
        }

        $emphasis = match (true) {
            $cell->bold && $cell->italic => '***',
            $cell->bold => '**',
            $cell->italic => '*',
            default => '',
        };

        return str_repeat(self::NO_BREAK_SPACE, self::NO_BREAK_SPACES_PER_INDENT_LEVEL * $cell->indent) . $emphasis . $content . $emphasis;
    }

    /**
     * The lines of a cell with the spans that lie in them, each trimmed of outer white space; blank lines before the first
     * and after the last visible one are dropped.
     *
     * @return list<array{string, list<InlineSpan>}>
     */
    private function visibleLinesOfCell(TableCell $cell): array
    {
        $parts = preg_split('/\r\n|\r|\n/', $cell->text, -1, PREG_SPLIT_OFFSET_CAPTURE);
        $lines = [];

        foreach ($parts === false ? [] : $parts as [$line, $byteOffset]) {
            $lines[] = $this->trimLineKeepingSpans($line, mb_strlen(substr($cell->text, 0, $byteOffset)), $cell->spans);
        }

        while ($lines !== [] && $lines[0][0] === '' && $lines[0][1] === []) {
            array_shift($lines);
        }
        while ($lines !== [] && $lines[array_key_last($lines)][0] === '' && $lines[array_key_last($lines)][1] === []) {
            array_pop($lines);
        }

        return $lines;
    }

    /**
     * White space right behind a marker (a zero-width span) belongs to the text: a marker was a character before.
     *
     * @param int              $start the offset of the line in the text of the cell
     * @param list<InlineSpan> $spans the spans of the whole cell
     *
     * @return array{string, list<InlineSpan>} the trimmed line and the spans in it
     */
    private function trimLineKeepingSpans(string $line, int $start, array $spans): array
    {
        $inLine = $this->spansWithin($spans, $start, $start + mb_strlen($line));
        $firstKept = $inLine === [] ? PHP_INT_MAX : min(array_map(static fn(InlineSpan $span): int => $span->start, $inLine));
        $lastKept = $inLine === [] ? 0 : max(array_map(static fn(InlineSpan $span): int => $span->end, $inLine));
        $skipped = min(preg_match('/^[\s\p{Z}]+/u', $line, $leading) === 1 ? mb_strlen($leading[0]) : 0, $firstKept);
        $kept = mb_substr($line, $skipped);
        $trailing = preg_match('/[\s\p{Z}]+$/u', $kept, $tail) === 1 ? mb_strlen($tail[0]) : 0;
        $keptLength = max(mb_strlen($kept) - $trailing, $lastKept - $skipped);

        return [mb_substr($kept, 0, $keptLength), $this->spansWithin($spans, $start + $skipped, $start + $skipped + $keptLength)];
    }

    /**
     * @param list<InlineSpan> $spans
     *
     * @return list<InlineSpan> the spans inside the range, moved so that the range starts at 0
     */
    private function spansWithin(array $spans, int $from, int $to): array
    {
        $inside = [];

        foreach ($spans as $span) {
            if ($span->kind->isEmphasis()) {
                // Emphasis that goes over a line break is written on each of the lines.
                $start = max($span->start, $from);
                $end = min($span->end, $to);

                if ($end > $start) {
                    $inside[] = new InlineSpan($start - $from, $end - $from, $span->kind);
                }
            } elseif ($span->start >= $from && $span->end <= $to) {
                $inside[] = new InlineSpan($span->start - $from, $span->end - $from, $span->kind, $span->target);
            }
        }

        return $inside;
    }

    private function trimOuterWhiteSpace(string $text): string
    {
        return (string) preg_replace(self::OUTER_WHITE_SPACE_PATTERN, '', $text);
    }
}
