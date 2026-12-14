<?php

declare(strict_types=1);

namespace PdfReader\Structure;

use PdfReader\Document\TableRow;
use PdfReader\Layout\LayoutRun;

/**
 * Tells where a table ends although the next line could still be read as one of its rows or cells. A table ends before
 *
 * - a line set in clearly larger type than the rows that holds no amount: the heading of what follows, or, below at
 *   least three rows, running text set larger than the table (the names in a grid of profiles are larger too);
 * - a footnote: a footnote number and, beside it, one text. Either that text runs on into the places of at least two
 *   amounts of a row above, which no label of a table does, or a blank line sets it off and its number stands at the
 *   left edge of a table whose rows are not numbered. Footnotes are often set as large as the rows, so their size is
 *   no evidence;
 * - the header of another table: below at least three rows of a table with a header of bold labels, after a blank line, other labels without
 *   an amount and nothing in the column of the row labels. A row of labels that carries a label in that column stays
 *   (two plans compared in one table).
 *
 * @internal Helper of the structure stages, not part of the public API.
 */
final readonly class TableEnd
{
    private const int MIN_ROWS_OF_A_TABLE = 3;
    private const float LARGER_TYPE_FACTOR = 1.15;
    private const int MIN_AMOUNTS_A_FOOTNOTE_TEXT_REACHES = 2;
    private const string FOOTNOTE_NUMBER_PATTERN = '/^(?:[1-9]\d?|\x{E000}\d+\x{E001})\)?$/u';

    public function __construct(private TableBuilder $builder) {}

    /**
     * @param non-empty-list<TableLine> $lines the lines of the candidate so far
     */
    public function isAt(array $lines, FlowItem $next, LinePitches $pitches): bool
    {
        if ($next->line === null) {
            return false;
        }

        $segments = TableLine::segmentsOf($next->line);

        // A heading stands alone on its line; a larger line of several segments needs a table above it to end.
        $mayBeLargerText = count($segments) === 1 || $this->holdsTheRowsOfATable($lines);

        return $this->isFootnote($next, $segments, $lines, $pitches)
            || ($mayBeLargerText && $this->isLargerTextWithoutAmounts($next, $segments, $lines))
            || $this->isHeaderOfAnotherTable($next, $segments, $lines, $pitches);
    }

    /**
     * Numbered notes set like two columns: every row has a note number or nothing at the left and text without a value
     * beside it. Such a list starts below a table, where TableEnd has ended it, or stands on its own.
     *
     * @param non-empty-list<TableRow> $rows
     */
    public function isAListOfNotes(array $rows): bool
    {
        foreach ($rows as $row) {
            if (count($row->cells) !== 2 || $this->builder->isValue($row->cells[1]->text)
                || !($row->cells[0]->text === '' || preg_match(self::FOOTNOTE_NUMBER_PATTERN, $row->cells[0]->text) === 1)) {
                return false;
            }
        }

        return true;
    }

    /**
     * @param non-empty-list<TableLine> $lines
     */
    private function holdsTheRowsOfATable(array $lines): bool
    {
        return count(array_filter($lines, static fn(TableLine $line): bool => !$line->isContinuation)) >= self::MIN_ROWS_OF_A_TABLE;
    }

    /**
     * @param non-empty-list<LayoutRun> $segments
     * @param non-empty-list<TableLine> $lines
     */
    private function isLargerTextWithoutAmounts(FlowItem $next, array $segments, array $lines): bool
    {
        $largestOfTheRows = max(array_map(static fn(TableLine $line): float => $line->item->line->fontSize ?? 0.0, $lines));

        return $next->line !== null && $next->line->fontSize > self::LARGER_TYPE_FACTOR * $largestOfTheRows && !$this->holdsAValue($segments);
    }

    /**
     * @param non-empty-list<LayoutRun> $segments
     * @param non-empty-list<TableLine> $lines
     */
    private function isFootnote(FlowItem $next, array $segments, array $lines, LinePitches $pitches): bool
    {
        if (count($segments) !== 2 || !$this->isFootnoteNumber($segments[0]) || $this->builder->isValue($segments[1]->text)) {
            return false;
        }

        return $this->reachesIntoTheColumnsOfValues($segments[1], $lines) || $this->isSetOffBelowValues($next, $segments[0], $lines, $pitches);
    }

    private function isFootnoteNumber(LayoutRun $segment): bool
    {
        return preg_match(self::FOOTNOTE_NUMBER_PATTERN, $segment->text) === 1;
    }

    /**
     * No label of a table runs on into the places of the amounts.
     *
     * @param non-empty-list<TableLine> $lines
     */
    private function reachesIntoTheColumnsOfValues(LayoutRun $text, array $lines): bool
    {
        return array_any($lines, fn(TableLine $line): bool => count(array_filter(
            $line->segments,
            fn(LayoutRun $cell): bool => $this->builder->isValue($cell->text) && $cell->left >= $text->left && $cell->left < $text->right,
        )) >= self::MIN_AMOUNTS_A_FOOTNOTE_TEXT_REACHES);
    }

    /**
     * A short footnote, apart from the table by a blank line: its number stands at the left edge of the table, whose
     * rows hold amounts and are not numbered like that themselves.
     *
     * @param non-empty-list<TableLine> $lines
     */
    private function isSetOffBelowValues(FlowItem $next, LayoutRun $number, array $lines, LinePitches $pitches): bool
    {
        $last = $lines[array_key_last($lines)]->item;

        return $pitches->isABlankLineApart($last, $next)
            && $number->left <= $lines[0]->segments[0]->left + TableBuilder::ANCHOR_TOLERANCE
            && array_any($lines, fn(TableLine $line): bool => $this->holdsAValue($line->segments))
            && array_all($lines, fn(TableLine $line): bool => !$this->isFootnoteNumber($line->segments[0]));
    }

    /**
     * @param non-empty-list<LayoutRun> $segments
     * @param non-empty-list<TableLine> $lines
     */
    private function isHeaderOfAnotherTable(FlowItem $next, array $segments, array $lines, LinePitches $pitches): bool
    {
        $header = $lines[0]->segments;
        // Below fewer rows than a table has, the labels may be the second line of its header.
        if (!$this->holdsTheRowsOfATable($lines) || count($segments) < 2 || !$this->isHeader($header) || $this->holdsAValue($segments)
            || $this->textsOf($segments) === $this->textsOf($header)
            || !$pitches->isABlankLineApart($lines[array_key_last($lines)]->item, $next)) {
            return false;
        }

        $labelColumnLeft = min(array_map(static fn(TableLine $line): float => $line->segments[0]->left, $lines));

        return $segments[0]->left > $labelColumnLeft + TableBuilder::ANCHOR_TOLERANCE;
    }

    /**
     * The header of the table: bold labels without an amount. Without one nothing tells which labels would be another.
     *
     * @param non-empty-list<LayoutRun> $segments
     */
    private function isHeader(array $segments): bool
    {
        return !$this->holdsAValue($segments) && array_all($segments, static fn(LayoutRun $segment): bool => $segment->bold);
    }

    /**
     * @param non-empty-list<LayoutRun> $segments
     *
     * @return list<string>
     */
    private function textsOf(array $segments): array
    {
        return array_map(static fn(LayoutRun $segment): string => $segment->text, $segments);
    }

    /**
     * @param non-empty-list<LayoutRun> $segments
     */
    private function holdsAValue(array $segments): bool
    {
        return array_any($segments, fn(LayoutRun $segment): bool => $this->builder->isValue($segment->text));
    }
}
