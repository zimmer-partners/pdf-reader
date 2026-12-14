<?php

declare(strict_types=1);

namespace PdfReader\Structure;

use PdfReader\Document\CellAlignment;
use PdfReader\Layout\LayoutRun;
use PdfReader\Document\TableCell;
use PdfReader\Profile\Conventions;
use PdfReader\Document\TableRow;

/**
 * Turns the lines of a table candidate into rows and cells, or refuses them when the columns are not clear.
 *
 * Column anchors: the left edges of the segments of the tabular rows, and for amounts their right edges, each clustered
 * within 3 pt (4.5 px); an anchor must carry segments of at least two rows. When the first segments of the rows start at
 * different left edges while the last segments share one right edge (labels with amounts), the first column takes all
 * first segments and their left edges are indentation levels (0 to 3), not further columns. Every other segment belongs
 * to the anchor it lies at. A continuation line is joined to the cell above it with the rules of a paragraph, and a
 * label that wraps above the row with its amount is joined to the label of that row.
 *
 * Accepted are at least three rows and two columns, with at least 60 % tabular rows, when every segment below the header
 * lies at an anchor, no row has two segments at one anchor, no column reads as running text and at least one column
 * holds short cells (a mean of at most 25 characters). The first row is a header row when all its segments are bold
 * and each stands over the cells of one column (centred or aligned to either side) and no later row is a header of other
 * labels; otherwise it must line up like any row. A column is right-aligned when all its cells below the header are amounts. Anchors whose cells overlap and never
 * share a row are one column (amounts and long texts excepted); it stays right-aligned when one of them holds only amounts and the other cells are short.
 *
 * @internal Helper of the structure stages, not part of the public API.
 */
final class TableBuilder
{
    /** 3 pt: pdftohtml writes positions in pixels at a zoom of 1.5. */
    public const ANCHOR_TOLERANCE = 4.5;
    private const MIN_ROWS = 3;
    private const MIN_COLUMNS = 2;
    private const MIN_TABULAR_SHARE = 0.6;
    private const MIN_ROWS_PER_ANCHOR = 2;
    private const MIN_SENTENCE_CONTINUATIONS = 2;
    private const RUNNING_TEXT_SHARE = 0.4;
    /** Characters; the key column of a key-value table ("Umschreibung der Produktegruppe:") stays below. */
    private const MAX_MEAN_LENGTH_OF_SHORT_CELLS = 25;
    /** A header label covers a column when it overlaps at least half of the narrower of label and column. */
    private const HEADER_COVER_SHARE = 0.5;

    private readonly AmountText $amountText;

    public function __construct(private readonly LineJoiner $lineJoiner, Conventions $conventions = new Conventions())
    {
        $this->amountText = new AmountText($conventions);
    }

    /**
     * @param non-empty-list<TableLine> $lines row lines and continuation lines in reading order
     *
     * @return ?non-empty-list<TableRow> null when the lines are no clear table
     */
    public function build(array $lines): ?array
    {
        $lines = $this->withWrappedLabelsJoined($lines);
        $rowLines = array_values(array_filter($lines, static fn(TableLine $line): bool => !$line->isContinuation));
        $tabularRows = array_values(array_filter($rowLines, static fn(TableLine $line): bool => $line->isTabularRow()));

        if (count($rowLines) < self::MIN_ROWS || count($tabularRows) < self::MIN_TABULAR_SHARE * count($rowLines)) {
            return null;
        }

        $hasHeader = $this->isHeader($rowLines[0]);
        $labelIndents = $this->labelIndents($rowLines, $tabularRows, $hasHeader);
        $anchors = $this->anchors($tabularRows, $labelIndents !== null);

        /** @var list<array<int, LayoutRun>> $cellsByRow row index => anchor index => segment (anchor -1 is the label column) */
        $cellsByRow = [];
        /** @var list<LayoutRun> $headerContinuations the further lines of a header, placed with the header */
        $headerContinuations = [];
        /** @var array<int, list<string>> $referencesByRow row index => the footnote references in the margin of its lines */
        $referencesByRow = [];

        foreach ($lines as $lineIndex => $line) {
            $reference = $line->marginReference();

            if ($reference !== null) {
                $referencesByRow[$line->isContinuation ? max(0, count($cellsByRow) - 1) : count($cellsByRow)][] = $reference;
            }

            if ($hasHeader && $lineIndex === 0) {
                $cellsByRow[] = [];
                continue;
            }

            if ($line->isContinuation) {
                $last = array_key_last($cellsByRow);
                $segment = $line->segments[0];

                if ($hasHeader && $last === 0) {
                    $headerContinuations[] = $segment;
                    continue;
                }

                if ($last === null) {
                    return null;
                }

                $anchorIndex = $this->anchorAt($anchors, $segment)
                    ?? $this->cellWithAHyphenatedWord($cellsByRow[$last], $segment)
                    ?? ($labelIndents !== null ? -1 : null);

                if ($anchorIndex === null) {
                    return null;
                }

                $cellsByRow[$last][$anchorIndex] = isset($cellsByRow[$last][$anchorIndex])
                    ? $this->joinedLines($cellsByRow[$last][$anchorIndex], $segment)
                    : $segment;
                continue;
            }

            $cells = $this->cellsAtAnchors($line, $anchors, $labelIndents !== null);

            if ($cells === null) {
                return null;
            }

            $cellsByRow[] = $cells;
        }

        $rowsAtAnchors = $cellsByRow;
        $columnOfAnchor = $this->columnsAtOnePosition($cellsByRow);
        $joinedColumnsOfAmounts = $this->joinedColumnsOfAmounts($cellsByRow, $columnOfAnchor);
        $cellsByRow = array_map(fn(array $cells): array => $this->movedToColumns($cells, $columnOfAnchor), $cellsByRow);

        if ($hasHeader) {
            $headerCells = $this->headerCells($rowLines[0], $headerContinuations, array_slice($cellsByRow, 1));

            // A header whose labels do not stand over one column each, or that stands above rows with a header of their
            // own, is no header: never put labels over the wrong numbers. As an ordinary row it must line up like the
            // others.
            if ($headerCells === null || $this->hasAnotherHeader($headerCells, array_slice($cellsByRow, 1))) {
                $hasHeader = false;
                $cells = $headerContinuations === [] ? $this->cellsAtAnchors($rowLines[0], $anchors, $labelIndents !== null) : null;
                $rowsAtAnchors[0] = $cells ?? [];
                $headerCells = $cells === null ? null : $this->movedToColumns($cells, $columnOfAnchor);

                // Two segments of the row in what is one column: the row does not line up.
                if ($headerCells !== null && count($headerCells) !== count($cells)) {
                    $headerCells = null;
                }
            }

            if ($headerCells === null) {
                return null;
            }

            $cellsByRow[0] = $headerCells;
        }

        $columns = $this->columnsInReadingOrder($cellsByRow);

        $bodyRows = $hasHeader ? array_slice($cellsByRow, 1) : $cellsByRow;

        // Running text is looked for before the join: cells of two positions read as one column, such as "2024 - 2026"
        // above "jährlich", would look like a sentence that goes on.
        $bodyRowsAtAnchors = $hasHeader ? array_slice($rowsAtAnchors, 1) : $rowsAtAnchors;

        if (count($columns) < self::MIN_COLUMNS || $this->hasAColumnOfRunningText($bodyRowsAtAnchors, $this->columnsInReadingOrder($bodyRowsAtAnchors)) || !$this->hasAColumnOfShortCells($bodyRows, $columns)) {
            return null;
        }

        $alignments = $this->alignments($bodyRows, $columns, $joinedColumnsOfAmounts);

        // A bold row of figures, such as a total or an opening balance, is placed like a header but is none.
        $isMarkedAsHeader = $hasHeader && !array_any($rowLines[0]->segments, fn(LayoutRun $segment): bool => $this->isValue($segment->text));

        return $this->withReferenceColumn($this->rows($cellsByRow, $alignments, $labelIndents ?? [], $isMarkedAsHeader), $referencesByRow);
    }

    /**
     * Text such as "n.a." and the amounts of one column get an anchor each (a left edge and a right edge). Two anchors
     * whose cells overlap sideways and never share a row are one column, but amounts are not joined with long texts,
     * such as the explanations below a table.
     *
     * @param list<array<int, LayoutRun>> $cellsByRow
     *
     * @return array<int, int> anchor index => anchor index of the column it belongs to, only for anchors that move
     */
    private function columnsAtOnePosition(array $cellsByRow): array
    {
        $extents = $this->columnExtents($cellsByRow);
        uasort($extents, static fn(array $first, array $second): int => $first[0] <=> $second[0]);

        $columnOfAnchor = [];
        $column = null;
        $columnRight = 0.0;
        $columnRows = [];

        foreach ($extents as $anchorIndex => [$left, $right]) {
            $rows = array_keys(array_filter($cellsByRow, static fn(array $cells): bool => isset($cells[$anchorIndex])));

            if ($column !== null && $left < $columnRight && array_intersect($rows, $columnRows) === []
                && !$this->areAmountsAndLongTexts($cellsByRow, $column, $anchorIndex)) {
                $columnOfAnchor[$anchorIndex] = $column;
                $columnRight = max($columnRight, $right);
                $columnRows = [...$columnRows, ...$rows];
                continue;
            }

            $column = $anchorIndex;
            $columnRight = $right;
            $columnRows = $rows;
        }

        return $columnOfAnchor;
    }

    /**
     * @param list<array<int, LayoutRun>> $rows
     */
    private function areAmountsAndLongTexts(array $rows, int $first, int $second): bool
    {
        return ($this->holdsOnlyAmounts($rows, $first) && $this->meanLength($rows, $second) > self::MAX_MEAN_LENGTH_OF_SHORT_CELLS)
            || ($this->holdsOnlyAmounts($rows, $second) && $this->meanLength($rows, $first) > self::MAX_MEAN_LENGTH_OF_SHORT_CELLS);
    }

    /**
     * The mean length in characters of the cells of a column, 0.0 for a column without cells.
     *
     * @param list<array<int, LayoutRun>> $rows
     */
    private function meanLength(array $rows, int $anchorIndex): float
    {
        $lengths = array_map(static fn(LayoutRun $cell): int => mb_strlen($cell->text), array_column($rows, $anchorIndex));

        return $lengths === [] ? 0.0 : array_sum($lengths) / count($lengths);
    }

    /**
     * Tables stacked below each other: after the first values a row of bold labels without a value that puts another
     * label into a column than the first row did is the header of the rows below it. A header that is merely repeated
     * and a second header line above the values are none.
     *
     * @param array<int, LayoutRun>       $header   anchor index => label of the first row
     * @param list<array<int, LayoutRun>> $bodyRows
     */
    private function hasAnotherHeader(array $header, array $bodyRows): bool
    {
        $hasSeenValues = false;

        foreach ($bodyRows as $cells) {
            if (array_filter($cells, fn(LayoutRun $cell): bool => $this->isValue($cell->text)) !== []) {
                $hasSeenValues = true;
                continue;
            }

            if (!$hasSeenValues || count($cells) < self::MIN_COLUMNS || array_filter($cells, static fn(LayoutRun $cell): bool => !$cell->bold) !== []) {
                continue;
            }

            foreach ($cells as $anchorIndex => $cell) {
                if ($cell->text !== ($header[$anchorIndex]->text ?? null)) {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * An amount that is no year: "2027" alone is a label in a header.
     */
    public function isValue(string $text): bool
    {
        return $this->amountText->isAmount($text) && preg_match('/^(19|20)\d\d$/', $text) !== 1;
    }

    /**
     * @param list<array<int, LayoutRun>> $cellsByRow     the cells at their anchors, before the columns are joined
     * @param array<int, int>             $columnOfAnchor
     *
     * @return list<int> the columns that were joined from anchors of which one holds only amounts
     */
    private function joinedColumnsOfAmounts(array $cellsByRow, array $columnOfAnchor): array
    {
        $joined = [];

        foreach ($columnOfAnchor as $anchorIndex => $column) {
            if ($this->holdsOnlyAmounts($cellsByRow, $anchorIndex) || $this->holdsOnlyAmounts($cellsByRow, $column)) {
                $joined[] = $column;
            }
        }

        return $joined;
    }

    /**
     * @param list<array<int, LayoutRun>> $rows
     */
    private function holdsOnlyAmounts(array $rows, int $anchorIndex): bool
    {
        $cells = array_column($rows, $anchorIndex);

        return $cells !== [] && array_filter($cells, fn(LayoutRun $cell): bool => !$this->amountText->isAmount($cell->text)) === [];
    }

    /**
     * @param array<int, LayoutRun> $cells          anchor index => cell
     * @param array<int, int>       $columnOfAnchor
     *
     * @return array<int, LayoutRun>
     */
    private function movedToColumns(array $cells, array $columnOfAnchor): array
    {
        $moved = [];

        foreach ($cells as $anchorIndex => $cell) {
            $moved[$columnOfAnchor[$anchorIndex] ?? $anchorIndex] = $cell;
        }

        return $moved;
    }

    /**
     * The footnote references stood in the margin beside the table; they become a last column of their own, so that
     * each stays with its row and no amount gets a digit glued to it.
     *
     * @param non-empty-list<TableRow>  $rows
     * @param array<int, list<string>> $referencesByRow
     *
     * @return non-empty-list<TableRow>
     */
    private function withReferenceColumn(array $rows, array $referencesByRow): array
    {
        if ($referencesByRow === []) {
            return $rows;
        }

        return array_map(static fn(int $rowIndex, TableRow $row): TableRow => new TableRow(
            [...$row->cells, new TableCell(implode(' ', $referencesByRow[$rowIndex] ?? []), CellAlignment::Left)],
            $row->header,
        ), array_keys($rows), $rows);
    }

    /**
     * @param array<int, LayoutRun> $cellsAbove anchor index => cell of the row above
     *
     * @return ?int the anchor of the cell above whose hyphenated last word the segment goes on with
     */
    private function cellWithAHyphenatedWord(array $cellsAbove, LayoutRun $segment): ?int
    {
        foreach ($cellsAbove as $anchorIndex => $cell) {
            if (TableLine::goesOnWithTheHyphenatedWordOf($cell, $segment)) {
                return $anchorIndex;
            }
        }

        return null;
    }

    /**
     * A label that wraps above the row with its amount (the amount stands on its last line) is joined to the label of
     * that row: a single segment at the left edge of the next row's label, which goes on there (TableLine::wrapsOnto).
     *
     * @param non-empty-list<TableLine> $lines
     *
     * @return non-empty-list<TableLine>
     */
    private function withWrappedLabelsJoined(array $lines): array
    {
        $joined = [];

        foreach ($lines as $line) {
            $last = array_key_last($joined);
            $above = $last !== null ? $joined[$last] : null;

            if ($above !== null && !$above->isContinuation && count($above->segments) === 1 && $line->isTabularRow()
                && abs($above->segments[0]->left - $line->segments[0]->left) <= self::ANCHOR_TOLERANCE
                && TableLine::wrapsOnto($above->segments[0]->text, $line->segments[0]->text)) {
                $joined[$last] = $line->withFirstSegment($this->joinedLines($above->segments[0], $line->segments[0]));
                continue;
            }

            $joined[] = $line;
        }

        return $joined;
    }

    /**
     * The segments of a row at the anchors they line up with; the first segment of a row of labels with amounts goes
     * to the label column (-1), unless it starts at the left edge of a later column or is an amount that ends at the
     * right edge of one (the total of a row without a label).
     *
     * @param list<ColumnAnchor> $anchors
     *
     * @return ?array<int, LayoutRun> anchor index => segment, null when the row does not line up
     */
    private function cellsAtAnchors(TableLine $line, array $anchors, bool $firstSegmentIsLabel): ?array
    {
        $cells = [];

        foreach ($line->segments as $index => $segment) {
            $anchorIndex = $firstSegmentIsLabel && $index === 0
                ? $this->anchorOfAFirstSegment($anchors, $segment) ?? -1
                : $this->anchorAt($anchors, $segment);

            // A segment between the columns, two segments in one column or the cells of several columns in one
            // segment: the columns are not clear.
            if ($anchorIndex === null || isset($cells[$anchorIndex]) || $this->amountText->isSeveralAmounts($segment->text)) {
                return null;
            }

            $cells[$anchorIndex] = $segment;
        }

        return $cells;
    }

    /**
     * A header may be centred over its column or aligned to either side, so its labels go to the column whose cells
     * they overlap: by at least half of the narrower of label and column. A label that covers no column or two, or a
     * second label over one column, makes the row no header.
     *
     * @param list<LayoutRun>             $continuations further lines of the header
     * @param list<array<int, LayoutRun>> $bodyRows
     *
     * @return ?array<int, LayoutRun> anchor index => label
     */
    private function headerCells(TableLine $header, array $continuations, array $bodyRows): ?array
    {
        $extents = $this->columnExtents($bodyRows);
        $cells = [];

        foreach ($header->segments as $segment) {
            $anchorIndex = $this->coveredColumn($segment, $extents);

            if ($anchorIndex === null || isset($cells[$anchorIndex])) {
                return null;
            }

            $cells[$anchorIndex] = $segment;
        }

        foreach ($continuations as $segment) {
            $anchorIndex = $this->coveredColumn($segment, $extents);

            if ($anchorIndex === null) {
                return null;
            }

            $cells[$anchorIndex] = isset($cells[$anchorIndex]) ? $this->joinedLines($cells[$anchorIndex], $segment) : $segment;
        }

        return $cells;
    }

    /**
     * @param array<int, array{float, float}> $extents anchor index => left and right edge of its cells
     *
     * @return ?int the one column the segment covers, null for none or several
     */
    private function coveredColumn(LayoutRun $segment, array $extents): ?int
    {
        $covered = [];

        foreach ($extents as $anchorIndex => [$left, $right]) {
            $overlap = min($segment->right, $right) - max($segment->left, $left);
            $narrower = min($segment->right - $segment->left, $right - $left);

            if ($overlap > 0.0 && $overlap >= self::HEADER_COVER_SHARE * $narrower) {
                $covered[] = $anchorIndex;
            }
        }

        return count($covered) === 1 ? $covered[0] : null;
    }

    /**
     * @param list<array<int, LayoutRun>> $bodyRows
     *
     * @return array<int, array{float, float}> anchor index => left and right edge of its cells
     */
    private function columnExtents(array $bodyRows): array
    {
        $extents = [];

        foreach ($bodyRows as $cells) {
            foreach ($cells as $anchorIndex => $segment) {
                $extents[$anchorIndex] = isset($extents[$anchorIndex])
                    ? [min($extents[$anchorIndex][0], $segment->left), max($extents[$anchorIndex][1], $segment->right)]
                    : [$segment->left, $segment->right];
            }
        }

        return $extents;
    }

    /**
     * A table has at least one column of short cells (dates, amounts, names, keys); text set in columns has only long
     * ones. The mean length of the non-empty cells below the header decides.
     *
     * @param list<array<int, LayoutRun>> $bodyRows
     * @param list<int>                   $columns
     */
    private function hasAColumnOfShortCells(array $bodyRows, array $columns): bool
    {
        foreach ($columns as $anchorIndex) {
            $hasCells = array_column($bodyRows, $anchorIndex) !== [];

            if ($hasCells && $this->meanLength($bodyRows, $anchorIndex) <= self::MAX_MEAN_LENGTH_OF_SHORT_CELLS) {
                return true;
            }
        }

        return false;
    }

    /**
     * Text set in two columns lines up like a table, but its cells go on from row to row: a cell that ends without a
     * sentence end above a cell that starts in lower case. When at least 40 % of the neighbouring cells of a column (and
     * at least two) do that, the lines are running text, not a table. Nouns start in upper case in German, so a column
     * of running text reaches about half, a column of a table almost never more than one.
     *
     * @param list<array<int, LayoutRun>> $bodyRows
     * @param list<int>                   $columns
     */
    private function hasAColumnOfRunningText(array $bodyRows, array $columns): bool
    {
        foreach ($columns as $anchorIndex) {
            $neighbours = 0;
            $continuations = 0;

            for ($row = 1, $count = count($bodyRows); $row < $count; ++$row) {
                $above = $bodyRows[$row - 1][$anchorIndex] ?? null;
                $below = $bodyRows[$row][$anchorIndex] ?? null;

                if ($above === null || $below === null) {
                    continue;
                }

                ++$neighbours;

                if (!SentenceEnd::isAt($above->text) && preg_match('/^\p{Ll}/u', $below->text) === 1) {
                    ++$continuations;
                }
            }

            if ($continuations >= self::MIN_SENTENCE_CONTINUATIONS && $continuations >= self::RUNNING_TEXT_SHARE * $neighbours) {
                return true;
            }
        }

        return false;
    }

    /**
     * The indentation level of the first segment of every row, or null when the first segments are a column like the
     * others (they all start at one left edge, or the last segments do not share a right edge). A first segment that belongs
     * to a later column (anchorOfAFirstSegment) is no indentation level; the right edges of a header row
     * do not count (a left-aligned "Betrag" over right-aligned amounts). Numbers that stand beside each other in
     * different rows are two columns, not indented labels: the margin number in one row, the amount alone in the next.
     *
     * @param list<TableLine> $rowLines
     * @param list<TableLine> $tabularRows
     *
     * @return ?list<int> row index => indentation level
     */
    private function labelIndents(array $rowLines, array $tabularRows, bool $hasHeader): ?array
    {
        $firstLefts = array_map(static fn(TableLine $line): float => $line->segments[0]->left, $rowLines);
        $bodyTabularRows = array_filter($tabularRows, static fn(TableLine $line): bool => !$hasHeader || $line !== $rowLines[0]);
        $lastRights = array_map(static fn(TableLine $line): float => $line->segments[array_key_last($line->segments)]->right, $bodyTabularRows);

        if (count($this->clusterStarts($firstLefts)) < 2 || $lastRights === [] || max($lastRights) - min($lastRights) > self::ANCHOR_TOLERANCE
            || $this->startWithNumbersBesideEachOther($bodyTabularRows)) {
            return null;
        }

        $anchors = $this->anchors($tabularRows, true);
        $labelLefts = [];
        foreach ($rowLines as $line) {
            if ($this->anchorOfAFirstSegment($anchors, $line->segments[0]) === null) {
                $labelLefts[] = $line->segments[0]->left;
            }
        }
        $levels = $this->clusterStarts($labelLefts);

        return array_map(static function (TableLine $line) use ($levels): int {
            $level = 0;
            foreach ($levels as $index => $start) {
                if ($line->segments[0]->left >= $start - self::ANCHOR_TOLERANCE) {
                    $level = $index;
                }
            }

            return min(TableCell::MAX_INDENT, $level);
        }, $rowLines);
    }

    /**
     * @param array<TableLine> $rows
     *
     * @return bool whether two rows start with numbers of which one ends left of where the other begins
     */
    private function startWithNumbersBesideEachOther(array $rows): bool
    {
        $numbers = array_filter(
            array_map(static fn(TableLine $line): LayoutRun => $line->segments[0], $rows),
            fn(LayoutRun $segment): bool => $this->amountText->isAmount($segment->text),
        );

        return $numbers !== []
            && max(array_map(static fn(LayoutRun $segment): float => $segment->left, $numbers))
                > min(array_map(static fn(LayoutRun $segment): float => $segment->right, $numbers));
    }

    /**
     * @param list<ColumnAnchor> $anchors
     *
     * @return ?int the index of the anchor of a later column the first segment of a row belongs to: a text at its left
     *              edge, or an amount at its right edge; otherwise null
     */
    private function anchorOfAFirstSegment(array $anchors, LayoutRun $segment): ?int
    {
        $anchorIndex = $this->anchorAt($anchors, $segment);

        return $anchorIndex !== null && $anchors[$anchorIndex]->isRightEdge === $this->amountText->isAmount($segment->text) ? $anchorIndex : null;
    }

    /**
     * @param list<TableLine> $tabularRows
     *
     * @return list<ColumnAnchor>
     */
    private function anchors(array $tabularRows, bool $firstSegmentIsLabel): array
    {
        $lefts = [];
        $rights = [];

        foreach ($tabularRows as $rowIndex => $line) {
            foreach ($line->segments as $index => $segment) {
                if ($firstSegmentIsLabel && $index === 0) {
                    continue;
                }

                // An amount lines up at its right edge; its left edge depends on the number of digits.
                if ($this->amountText->isAmount($segment->text)) {
                    $rights[] = [$segment->right, $rowIndex];
                } else {
                    $lefts[] = [$segment->left, $rowIndex];
                }
            }
        }

        return [...$this->anchorsOf($lefts, false), ...$this->anchorsOf($rights, true)];
    }

    /**
     * @param list<array{float, int}> $edges position and row index
     *
     * @return list<ColumnAnchor>
     */
    private function anchorsOf(array $edges, bool $isRightEdge): array
    {
        usort($edges, static fn(array $a, array $b): int => $a[0] <=> $b[0]);

        $clusters = [];
        foreach ($edges as [$position, $rowIndex]) {
            $last = array_key_last($clusters);

            if ($last !== null && $position - $clusters[$last]['start'] <= self::ANCHOR_TOLERANCE) {
                $clusters[$last]['positions'][] = $position;
                $clusters[$last]['rows'][$rowIndex] = true;
            } else {
                $clusters[] = ['start' => $position, 'positions' => [$position], 'rows' => [$rowIndex => true]];
            }
        }

        $anchors = [];
        foreach ($clusters as $cluster) {
            if (count($cluster['rows']) >= self::MIN_ROWS_PER_ANCHOR) {
                $anchors[] = new ColumnAnchor(array_sum($cluster['positions']) / count($cluster['positions']), $isRightEdge);
            }
        }

        return $anchors;
    }

    /**
     * The first value of each group of values closer than the tolerance, from left to right.
     *
     * @param list<float> $values
     *
     * @return list<float>
     */
    private function clusterStarts(array $values): array
    {
        sort($values);
        $starts = [];

        foreach ($values as $value) {
            if ($starts === [] || $value - $starts[array_key_last($starts)] > self::ANCHOR_TOLERANCE) {
                $starts[] = $value;
            }
        }

        return $starts;
    }

    private function isHeader(TableLine $firstRow): bool
    {
        return array_filter($firstRow->segments, static fn(LayoutRun $segment): bool => !$segment->bold) === [];
    }

    /**
     * @param list<ColumnAnchor> $anchors
     *
     * @return ?int the index of the nearest anchor, null when there is none
     */
    private function nearestAnchor(array $anchors, LayoutRun $segment): ?int
    {
        $nearest = null;
        $smallestDistance = INF;

        foreach ($anchors as $index => $anchor) {
            $distance = $anchor->distanceTo($segment);

            if ($distance < $smallestDistance) {
                $nearest = $index;
                $smallestDistance = $distance;
            }
        }

        return $nearest;
    }

    /**
     * @param list<ColumnAnchor> $anchors
     *
     * @return ?int the index of the nearest anchor when the segment lines up with it, otherwise null
     */
    private function anchorAt(array $anchors, LayoutRun $segment): ?int
    {
        $nearest = $this->nearestAnchor($anchors, $segment);

        return $nearest !== null && $anchors[$nearest]->distanceTo($segment) <= self::ANCHOR_TOLERANCE ? $nearest : null;
    }

    /**
     * The second line of a wrapped cell joined to the first, with the rules of a paragraph (hyphens, spaces).
     */
    private function joinedLines(LayoutRun $first, LayoutRun $second): LayoutRun
    {
        return new LayoutRun(
            $this->lineJoiner->join($first->text, $second->text),
            min($first->left, $second->left),
            max($first->right, $second->right),
            $first->bold && $second->bold,
            $first->italic && $second->italic,
        );
    }

    /**
     * The anchors that received cells, ordered by the middle left edge of their cells (the label column first). The
     * middle one, not the mean: a long text that ends at the right edge of a column is a cell of it and starts far to
     * its left, which must not swap the column with its neighbour.
     *
     * @param list<array<int, LayoutRun>> $cellsByRow
     *
     * @return list<int> anchor indexes
     */
    private function columnsInReadingOrder(array $cellsByRow): array
    {
        $leftsByAnchor = [];
        foreach ($cellsByRow as $cells) {
            foreach ($cells as $anchorIndex => $segment) {
                $leftsByAnchor[$anchorIndex][] = $segment->left;
            }
        }

        $middleLefts = array_map(static function (array $lefts): float {
            sort($lefts);

            return $lefts[intdiv(count($lefts), 2)];
        }, $leftsByAnchor);
        asort($middleLefts);

        return array_keys($middleLefts);
    }

    /**
     * @param list<array<int, LayoutRun>> $cellsByRow
     * @param array<int, CellAlignment>   $alignments   anchor index => alignment, in reading order of the columns
     * @param list<int>                   $labelIndents
     *
     * @return non-empty-list<TableRow>
     */
    private function rows(array $cellsByRow, array $alignments, array $labelIndents, bool $hasHeader): array
    {
        $rows = [];
        foreach ($cellsByRow as $rowIndex => $cells) {
            $tableCells = [];

            foreach ($alignments as $anchorIndex => $alignment) {
                $segment = $cells[$anchorIndex] ?? null;
                $tableCells[] = new TableCell(
                    $segment->text ?? '',
                    $alignment,
                    $segment->bold ?? false,
                    $segment->italic ?? false,
                    $anchorIndex === -1 ? ($labelIndents[$rowIndex] ?? 0) : 0,
                );
            }

            $rows[] = new TableRow($tableCells, $hasHeader && $rowIndex === 0);
        }

        return $rows;
    }

    /**
     * A column of amounts is right-aligned. A column that was joined with other anchors keeps that when its other cells
     * are short, such as "n.a." or a second header line; running text is never right-aligned.
     *
     * @param list<array<int, LayoutRun>> $bodyRows
     * @param list<int>                   $columns
     * @param list<int>                   $joinedColumnsOfAmounts
     *
     * @return array<int, CellAlignment> anchor index => alignment, in the order of the columns
     */
    private function alignments(array $bodyRows, array $columns, array $joinedColumnsOfAmounts): array
    {
        $alignments = [];

        foreach ($columns as $anchorIndex) {
            $maxLengthOfText = in_array($anchorIndex, $joinedColumnsOfAmounts, true) ? self::MAX_MEAN_LENGTH_OF_SHORT_CELLS : 0;
            $cells = array_column($bodyRows, $anchorIndex);
            $otherCells = array_filter($cells, fn(LayoutRun $cell): bool => !$this->amountText->isAmount($cell->text) && mb_strlen($cell->text) > $maxLengthOfText);

            $alignments[$anchorIndex] = $cells !== [] && $otherCells === [] ? CellAlignment::Right : CellAlignment::Left;
        }

        return $alignments;
    }
}
