<?php

declare(strict_types=1);

namespace PdfReader\Structure;

use PdfReader\Document\CellAlignment;
use PdfReader\Layout\LayoutRun;
use PdfReader\Document\TableRow;
use PdfReader\Document\TextBlock;

/**
 * Turns runs of tabular lines into tables (TableBuilder decides about columns and cells).
 *
 * A candidate starts with a tabular line (TableLine::isTabular), or with a label that wraps above the tabular line with
 * its amount, and takes the lines below it on the same page while
 * each is at most three line pitches below the line before (a blank gap of up to two lines, as between the groups of a
 * cost table). Besides tabular lines it takes continuation lines (a single segment at most 1.4 line pitches below the
 * line before, at the left edge of a later column, or of the first column when it goes on with the label above: the
 * next line of a wrapped cell) and label rows (a single segment at the left edge of a first column, such as a group
 * title). A label row stays only when a tabular row follows and it is bold, or short and without a sentence end; two
 * label rows in a row end the candidate. Label rows at the end of a candidate are given back: they are the text after
 * the table. A table also
 * ends before what TableEnd finds: a footnote, a heading or the header of another table. A table never
 * continues over a page break (known limit: it becomes two tables).
 *
 * When the builder refuses a candidate, ShortenedTable looks for a table above the line that does not fit. Without
 * one the next line starts a new candidate: a stray line on top must not hide the table
 * below it. A table that starts inside a refused candidate needs a column of amounts, because text set in columns or the
 * captions of a figure line up like a table of short cells (known limit: a table without amounts below a stray line
 * stays text).
 *
 * Runs after FootnoteExtractor (markers in cells are numbered already) and before VectorFigureStage, ListDetector and
 * ParagraphBuilder, which only see the lines that are no table. TableOfContentsDetector has taken the dot leader lines
 * before. A table keeps the box of its lines (FlowItem::bounds()).
 */
final class TableDetector implements StructureStage
{
    private const MAX_ROW_DISTANCE_IN_LINE_PITCHES = 3.0;
    private const MAX_CONTINUATION_DISTANCE_IN_LINE_PITCHES = 1.4;
    /** Characters; the longest group title of the measured cost tables has 59. */
    private const MAX_GROUP_TITLE_LENGTH = 70;

    private readonly TableEnd $tableEnd;
    private readonly ShortenedTable $shortenedTable;

    public function __construct(private readonly TableBuilder $builder)
    {
        $this->tableEnd = new TableEnd($builder);
        $this->shortenedTable = new ShortenedTable($builder);
    }

    public function apply(StructureDraft $draft): StructureDraft
    {
        $pitches = LinePitches::of($draft);
        $items = $draft->items;
        $count = count($items);

        /** @var array<int, array{int, FlowItem}> $tablesByFirstPosition first position => last position and the table */
        $tablesByFirstPosition = [];
        $position = 0;
        $refusedUntil = -1;

        while ($position < $count) {
            $line = $items[$position]->line;

            if ($line === null || !(TableLine::isTabular($line) || $this->isLabelWrappingAboveATabularLine($items, $position, $pitches))) {
                ++$position;
                continue;
            }

            $lines = $this->candidateAt($items, $position, $pitches);
            $lastPosition = $lines[array_key_last($lines)]->position;
            $rows = $this->builder->build($lines);

            // Inside a refused candidate the layout is doubtful (text in columns, captions of a figure): a table found
            // there must have a column of amounts.
            if ($rows !== null && $position <= $refusedUntil && !$this->hasAColumnOfAmounts($rows)) {
                $rows = null;
            }

            $shortened = $rows === null ? $this->shortenedTable->of($lines) : null;

            if ($shortened !== null) {
                [$lines, $rows] = $shortened;
                $lastPosition = $lines[array_key_last($lines)]->position;
            }

            if ($rows === null) {
                // A stray line on top can spoil the columns of the table below it: try again from the next line. A
                // candidate never leaves its page, so the retries cost at most the square of the lines of one page.
                $refusedUntil = max($refusedUntil, $lastPosition);
                ++$position;
                continue;
            }

            $first = $items[$position];
            $tablesByFirstPosition[$position] = [$lastPosition, FlowItem::ofBlock(TextBlock::table($rows), $first->pageIndex, $first->pageHeight, $this->boundsOf($lines), $first->printedPage)];
            $position = $lastPosition + 1;
        }

        if ($tablesByFirstPosition === []) {
            return $draft;
        }

        $kept = [];
        $skipUntil = -1;
        foreach ($items as $itemPosition => $item) {
            if ($itemPosition <= $skipUntil) {
                continue;
            }

            if (isset($tablesByFirstPosition[$itemPosition])) {
                [$skipUntil, $table] = $tablesByFirstPosition[$itemPosition];
                $kept[] = $table;
                continue;
            }

            $kept[] = $item;
        }

        return $draft->withItems($kept);
    }

    /**
     * The first line of a label whose amount stands on its last line: a single segment right above a tabular line, at
     * the left edge of its label, going on there. It starts the candidate; TableBuilder joins the two.
     *
     * @param list<FlowItem> $items
     */
    private function isLabelWrappingAboveATabularLine(array $items, int $position, LinePitches $pitches): bool
    {
        $item = $items[$position];
        $next = $items[$position + 1] ?? null;

        if ($item->line === null || $next?->line === null || $next->pageIndex !== $item->pageIndex || !TableLine::isTabular($next->line)) {
            return false;
        }

        $segments = TableLine::segmentsOf($item->line);
        $nextLabel = TableLine::segmentsOf($next->line)[0];
        $distance = $next->line->top - $item->line->top;

        return count($segments) === 1
            && $distance > 0.0 && $distance <= self::MAX_CONTINUATION_DISTANCE_IN_LINE_PITCHES * $pitches->pitchFor($next)
            && abs($segments[0]->left - $nextLabel->left) <= TableBuilder::ANCHOR_TOLERANCE
            && TableLine::wrapsOnto($segments[0]->text, $nextLabel->text);
    }

    /**
     * The box around the lines of the table, so that VectorFigureStage can tell a table from the drawing around it.
     * The list is never empty: a candidate starts with the tabular line at its position.
     *
     * @param non-empty-list<TableLine> $lines
     */
    private function boundsOf(array $lines): FlowBounds
    {
        return FlowBounds::around(array_values(array_filter(array_map(static fn(TableLine $line) => $line->item->line, $lines))));
    }

    /**
     * @param non-empty-list<TableRow> $rows
     */
    private function hasAColumnOfAmounts(array $rows): bool
    {
        foreach ($rows[0]->cells as $cell) {
            if ($cell->alignment === CellAlignment::Right) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param list<FlowItem> $items
     *
     * @return non-empty-list<TableLine>
     */
    private function candidateAt(array $items, int $position, LinePitches $pitches): array
    {
        $lines = [TableLine::row($position, $items[$position])];
        $lastKept = 0;
        $firstColumnLefts = [];
        $laterColumnLefts = [];
        $this->rememberLefts($lines[0], $firstColumnLefts, $laterColumnLefts);
        /** @var ?LayoutRun $openLabel a label row (with its continuation lines) that no tabular row has followed yet */
        $openLabel = null;

        for ($next = $position + 1, $count = count($items); $next < $count; ++$next) {
            $item = $items[$next];
            $previous = $lines[array_key_last($lines)]->item;

            if ($item->line === null || $previous->line === null || $item->pageIndex !== $previous->pageIndex) {
                break;
            }

            $distance = $item->line->top - $previous->line->top;
            $pitch = $pitches->pitchFor($item);

            if ($distance <= 0.0 || $distance > self::MAX_ROW_DISTANCE_IN_LINE_PITCHES * $pitch || $this->tableEnd->isAt($lines, $item, $pitches)) {
                break;
            }

            if (TableLine::isTabular($item->line)) {
                if ($openLabel !== null && !$this->isGroupTitle($openLabel)) {
                    break;
                }

                $openLabel = null;
                $lines[] = TableLine::row($next, $item);
                $lastKept = array_key_last($lines);
                $this->rememberLefts($lines[$lastKept], $firstColumnLefts, $laterColumnLefts);
                continue;
            }

            $segments = TableLine::segmentsOf($item->line);

            if (count($segments) !== 1) {
                break;
            }

            if ($this->isContinuationLine($segments[0], $lines[array_key_last($lines)], $distance, $pitch, $firstColumnLefts, $laterColumnLefts)) {
                $lines[] = TableLine::continuation($next, $item);

                if ($openLabel !== null) {
                    $openLabel = $this->labelGoingOn($openLabel, $segments[0]);
                }

                if ($lastKept === array_key_last($lines) - 1) {
                    $lastKept = array_key_last($lines);
                }
                continue;
            }

            // At most one label row before the next tabular row: two of them are text after the table.
            if ($openLabel === null && $this->isLabelRow($segments[0], $firstColumnLefts)) {
                $lines[] = TableLine::row($next, $item);
                $openLabel = $segments[0];
                continue;
            }

            break;
        }

        return array_slice($lines, 0, $lastKept + 1);
    }

    /**
     * The next line of a wrapped cell: close below the line before, at the left edge of a later column, or of the first
     * column when it goes on with the label above, or anywhere under a cell above that breaks a word with a hyphen.
     *
     * @param list<float> $firstColumnLefts
     * @param list<float> $laterColumnLefts
     */
    private function isContinuationLine(LayoutRun $segment, TableLine $above, float $distance, float $pitch, array $firstColumnLefts, array $laterColumnLefts): bool
    {
        if ($distance > self::MAX_CONTINUATION_DISTANCE_IN_LINE_PITCHES * $pitch) {
            return false;
        }

        foreach ($above->segments as $segmentAbove) {
            if (TableLine::goesOnWithTheHyphenatedWordOf($segmentAbove, $segment)) {
                return true;
            }
        }

        return $this->isNearOneOf($segment->left, $laterColumnLefts)
            || ($this->isNearOneOf($segment->left, $firstColumnLefts) && $this->continuesTheTextAbove($above, $segment->text));
    }

    /**
     * A row of its own with a single segment at the left edge of the first column, such as a group title.
     *
     * @param list<float> $firstColumnLefts
     */
    private function isLabelRow(LayoutRun $segment, array $firstColumnLefts): bool
    {
        return $this->isNearOneOf($segment->left, $firstColumnLefts);
    }

    /**
     * A label row inside a table titles the rows below it: it is bold, or short and without a sentence end. A paragraph
     * between two groups of rows, or a sentence that introduces them ("Nachstehend sind ... aufgeführt:"), is text.
     */
    private function isGroupTitle(LayoutRun $label): bool
    {
        return $label->bold || (mb_strlen($label->text) <= self::MAX_GROUP_TITLE_LENGTH && !SentenceEnd::isAt($label->text));
    }

    private function labelGoingOn(LayoutRun $label, LayoutRun $continuation): LayoutRun
    {
        return new LayoutRun(
            $label->text . ' ' . $continuation->text,
            min($label->left, $continuation->left),
            max($label->right, $continuation->right),
            $label->bold && $continuation->bold,
            $label->italic && $continuation->italic,
        );
    }

    /**
     * A line in the first column continues the label above it when that ends in a hyphenated word or the line starts
     * in lower case ("Projektierung ... (ohne bau-" / "liche Massnahmen)"); otherwise it is a row of its own.
     */
    private function continuesTheTextAbove(TableLine $above, string $text): bool
    {
        return preg_match('/\p{L}-$/u', $above->segments[0]->text) === 1 || preg_match('/^\p{Ll}/u', $text) === 1;
    }

    /**
     * @param list<float> $firstColumnLefts
     * @param list<float> $laterColumnLefts
     */
    private function rememberLefts(TableLine $line, array &$firstColumnLefts, array &$laterColumnLefts): void
    {
        foreach ($line->segments as $index => $segment) {
            if ($index === 0) {
                $firstColumnLefts[] = $segment->left;
            } else {
                $laterColumnLefts[] = $segment->left;
            }
        }
    }

    /**
     * @param list<float> $lefts
     */
    private function isNearOneOf(float $left, array $lefts): bool
    {
        foreach ($lefts as $candidate) {
            if (abs($left - $candidate) <= TableBuilder::ANCHOR_TOLERANCE) {
                return true;
            }
        }

        return false;
    }
}
