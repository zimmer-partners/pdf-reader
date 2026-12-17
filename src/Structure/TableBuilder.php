<?php

declare(strict_types=1);

namespace PdfReader\Structure;

use PdfReader\Document\CellAlignment;
use PdfReader\Layout\EmphasisPart;
use PdfReader\Layout\LayoutRun;
use PdfReader\Document\TableCell;
use PdfReader\Profile\Conventions;
use PdfReader\Document\TableRow;

/**
 * Turns the lines of a table candidate into rows and cells, or refuses them when the columns are not clear.
 *
 * A text of several values with single spaces between them is split where the columns are known (FusedValues).
 *
 * Column anchors: the left edges of the segments of the tabular rows, and for amounts their right edges, each clustered
 * within 3 pt (4.5 px); an anchor must carry segments of at least two rows. buildWithSparseColumns() also takes the
 * columns of single cells below a header label (SparseColumnAnchors). When the first segments of the rows start at
 * different left edges while the last segments share one right edge (labels with amounts), the first column takes all
 * first segments and their left edges are indentation levels (0 to 3), not further columns. Every other segment belongs
 * to the anchor it lies at. A mark of a missing value (MissingValueMark) that ends where amounts end, and does not
 * start where a text below the header starts, is set at the right edge of that column of amounts like an amount. A
 * continuation line is joined to the cell above it with the rules of a paragraph, and a label that wraps above the row
 * with its amount is joined to the label of that row.
 *
 * Accepted are at least three rows and two columns, with at least 60 % tabular rows, when every segment below the header
 * lies at an anchor, no row has two segments at one anchor, no column reads as running text and at least one column
 * holds short cells (a mean of at most 25 characters). The leading rows without a value are header rows when TableHeader
 * can place them over one column each and no later row is a header of other labels; otherwise they must line up like any
 * row. A column is right-aligned when all its cells below the header are amounts. Anchors whose cells overlap and never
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
    /** The number of a footnote behind a value: one to three digits and no unit. */
    private const TRAILING_REFERENCE_PATTERN = '/^\d{1,3}$/';
    /** A reference starts at least this far right of the edge where the rows end (bl-afp page 154: 5 pixels). */
    private const MIN_GAP_OF_A_TRAILING_REFERENCE_PIXELS = 3.0;
    private const MIN_SEGMENTS_BEFORE_A_TRAILING_REFERENCE = 2;
    /** One word of letters (a unit, a name): no space inside. */
    private const SINGLE_WORD_PATTERN = '/^\p{L}+$/u';
    /** A hyphen, an en dash or an em dash on its own: the missing value of a column of amounts. */
    private const MISSING_VALUE_DASH_PATTERN = '/^[-\x{2013}\x{2014}]$/u';

    private readonly AmountText $amountText;
    private readonly AccountNumberColumn $accountNumbers;
    private readonly TableHeader $header;
    private readonly SparseColumnAnchors $sparseColumns;
    private readonly FusedValues $fusedValues;

    public function __construct(LineJoiner $lineJoiner, Conventions $conventions = new Conventions())
    {
        $this->amountText = new AmountText($conventions);
        $this->accountNumbers = new AccountNumberColumn();
        $this->header = new TableHeader($this->amountText, $lineJoiner);
        $this->sparseColumns = new SparseColumnAnchors($this->amountText);
        $this->fusedValues = new FusedValues($this->amountText);
    }

    /**
     * @param non-empty-list<TableLine> $lines row lines and continuation lines in reading order
     *
     * @return ?non-empty-list<TableRow> null when the lines are no clear table
     */
    public function build(array $lines): ?array
    {
        return $this->buildPlacingAtLeast($lines, 0, null);
    }

    /**
     * The same with the columns of single cells below a header label (SparseColumnAnchors), for lines that build()
     * refuses. Such a column needs a header label, so at least one row is placed by its labels.
     *
     * @param non-empty-list<TableLine> $lines row lines and continuation lines in reading order
     *
     * @return ?non-empty-list<TableRow> null when the lines are no clear table
     */
    public function buildWithSparseColumns(array $lines): ?array
    {
        return $this->buildPlacingAtLeast($lines, 1, $this->sparseColumns);
    }

    /**
     * As many rows as can be placed by their labels; the rows below them must line up.
     *
     * @param non-empty-list<TableLine> $lines
     *
     * @return ?non-empty-list<TableRow>
     */
    private function buildPlacingAtLeast(array $lines, int $fewestPlacedRows, ?SparseColumnAnchors $sparseColumns): ?array
    {
        $rowLines = array_values(array_filter($lines, static fn(TableLine $line): bool => !$line->isContinuation));
        $headerRows = $rowLines === [] ? 0 : $this->header->countLeadingRowsOfLabels($rowLines);
        $lines = $this->fusedValues->splitFusedValues($lines, array_slice($rowLines, 0, $headerRows));
        $lines = $this->withWrappedLabelsJoined($this->withTrailingNumbersAsReferences($lines));
        $rowLines = array_values(array_filter($lines, static fn(TableLine $line): bool => !$line->isContinuation));
        $tabularRows = array_values(array_filter($rowLines, static fn(TableLine $line): bool => $line->isTabularRow()));

        if (count($rowLines) < self::MIN_ROWS || count($tabularRows) < self::MIN_TABULAR_SHARE * count($rowLines)) {
            return null;
        }

        $labelRows = $this->header->countLeadingRowsOfLabels($rowLines);
        // A bold first row is a header also when the rows of labels cannot be told apart from the body. A bold first
        // row of figures, such as a total or an opening balance, is placed like a header but is none.
        $isBoldWithoutLabelRows = $labelRows === 0 && $this->isBold($rowLines[0]);
        $isBoldRowOfFigures = $isBoldWithoutLabelRows && array_any($rowLines[0]->segments, fn(LayoutRun $segment): bool => $this->isValue($segment->text));

        for ($placedRows = $isBoldWithoutLabelRows ? 1 : $labelRows; $placedRows >= $fewestPlacedRows; --$placedRows) {
            $rows = $this->buildWithTabLettersOverReferences($lines, $placedRows, $isBoldRowOfFigures, $sparseColumns)
                ?? $this->buildWithPlacedRows($lines, $rowLines, $tabularRows, $placedRows, $isBoldRowOfFigures, [], $sparseColumns);

            if ($rows !== null) {
                return $rows;
            }
        }

        return null;
    }

    /**
     * The same attempt with the tab letter of the header taken off ("F 2030 B"), when it stands over footnote
     * references in the margin: the letter heads their column.
     *
     * @param non-empty-list<TableLine> $lines
     *
     * @return ?non-empty-list<TableRow> null when no letter stands over the references or the attempt fails
     */
    private function buildWithTabLettersOverReferences(array $lines, int $headerRows, bool $isFirstRowOfFigures, ?SparseColumnAnchors $sparseColumns): ?array
    {
        $extents = array_filter(array_map(static fn(TableLine $line): ?array => $line->marginReferenceExtent(), $lines));

        if ($headerRows === 0 || $extents === []) {
            return null;
        }

        $referenceExtent = [min(array_column($extents, 0)), max(array_column($extents, 1))];
        /** @var array<int, string> $tabLetters row index => the letter */
        $tabLetters = [];
        $row = 0;

        foreach ($lines as $position => $line) {
            if ($line->isContinuation) {
                continue;
            }

            if ($row >= $headerRows) {
                break;
            }

            $split = $this->header->withoutTabLetterOverReferences($line, $referenceExtent);

            if ($split !== null) {
                $lines[$position] = $split[0];
                $tabLetters[$row] = $split[1];
            }

            ++$row;
        }

        if ($tabLetters === []) {
            return null;
        }

        $rowLines = array_values(array_filter($lines, static fn(TableLine $line): bool => !$line->isContinuation));
        \assert($rowLines !== []);
        $tabularRows = array_values(array_filter($rowLines, static fn(TableLine $line): bool => $line->isTabularRow()));

        return $this->buildWithPlacedRows($lines, $rowLines, $tabularRows, $headerRows, $isFirstRowOfFigures, $tabLetters, $sparseColumns);
    }

    /**
     * @param non-empty-list<TableLine> $lines
     * @param non-empty-list<TableLine> $rowLines
     * @param list<TableLine>           $tabularRows
     * @param int                       $headerRows   the leading rows that are placed by their labels, not at anchors
     * @param bool                      $isFirstRowOfFigures whether the one row placed is a bold row of figures
     * @param array<int, string>        $tabLetters          header row index => the tab letter taken off it, which heads the references
     * @param ?SparseColumnAnchors      $sparseColumns       adds the columns of single cells, null in build()
     *
     * @return ?non-empty-list<TableRow>
     */
    private function buildWithPlacedRows(array $lines, array $rowLines, array $tabularRows, int $headerRows, bool $isFirstRowOfFigures, array $tabLetters, ?SparseColumnAnchors $sparseColumns): ?array
    {
        // A bold first row with further lines is a header or nothing.
        if ($headerRows === 0 && $this->isBold($rowLines[0]) && $this->hasContinuations($lines)) {
            return null;
        }

        $labelIndents = $this->labelIndents($rowLines, $tabularRows, $headerRows);
        $anchors = $this->anchors($tabularRows, $labelIndents !== null, array_slice($rowLines, 0, $headerRows));
        $anchors = [...$anchors, ...($sparseColumns?->of(array_slice($rowLines, 0, $headerRows), $tabularRows, $anchors, $labelIndents !== null) ?? [])];

        /** @var list<?array<int, LayoutRun>> $cellsByRow row index => anchor index => segment (anchor -1 is the label column) */
        $cellsByRow = [];
        /** @var array<int, list<LayoutRun>> $headerContinuations header row index => its further lines, placed with it */
        $headerContinuations = [];
        /** @var array<int, list<string>> $referencesByRow row index => the footnote references in the margin of its lines */
        $referencesByRow = [];
        $rowLine = null;

        foreach ($lines as $line) {
            $reference = $line->marginReference();

            if ($reference !== null) {
                $referencesByRow[$line->isContinuation ? max(0, count($cellsByRow) - 1) : count($cellsByRow)][] = $reference;
            }

            if (!$line->isContinuation) {
                $cells = $this->cellsAtAnchors($line, $anchors, $labelIndents !== null);

                // A row that is placed by its labels need not line up.
                if ($cells === null && count($cellsByRow) >= $headerRows) {
                    return null;
                }

                $cellsByRow[] = $cells;
                $rowLine = $line;
                continue;
            }

            $last = array_key_last($cellsByRow);

            // The first segment is the next line of a wrapped cell; a second one is the rest of a reference that broke.
            foreach ($line->segments as $segment) {
                if ($last !== null && $last < $headerRows) {
                    $headerContinuations[$last][] = $segment;
                    continue;
                }

                if ($last === null) {
                    return null;
                }

                $anchorIndex = $this->cellOfTheReferenceThatBroke($cellsByRow[$last] ?? [], $segment)
                    ?? $this->cellOfTheLabelOf($rowLine, $cellsByRow[$last] ?? [], $segment, true)
                    ?? $this->anchorAt($anchors, $segment)
                    ?? $this->cellWithAHyphenatedWord($cellsByRow[$last] ?? [], $segment)
                    ?? $this->cellOfTheLabelOf($rowLine, $cellsByRow[$last] ?? [], $segment, false)
                    ?? ($labelIndents !== null ? -1 : null);

                if ($anchorIndex === null) {
                    return null;
                }

                $cellsByRow[$last][$anchorIndex] = isset($cellsByRow[$last][$anchorIndex])
                    ? $this->joinedWithTheLineBelow($cellsByRow[$last][$anchorIndex], $segment)
                    : $segment;
            }
        }

        $bodyTypeSizes = array_map(static fn(TableLine $line): float => $line->item->line->fontSize ?? 0.0, array_slice($rowLines, $headerRows));
        $smallestBodyType = $bodyTypeSizes === [] ? 0.0 : min($bodyTypeSizes);
        $markedRows = $isFirstRowOfFigures ? 0 : $headerRows;

        // The header ends at the first row that is none; the rows from there on are rows of the table, also for the
        // columns. So the columns are read again until the header rows stay the same.
        while (true) {
            $rowsAtAnchors = array_map(static fn(int $row, ?array $cells): array => $row < $markedRows ? [] : $cells ?? [], array_keys($cellsByRow), $cellsByRow);
            $columnOfAnchor = $this->columnsAtOnePosition($rowsAtAnchors);
            $joinedColumnsOfAmounts = $this->joinedColumnsOfAmounts($rowsAtAnchors, $columnOfAnchor);
            $movedRows = array_map(fn(array $cells): array => $this->movedToColumns($cells, $columnOfAnchor), $rowsAtAnchors);
            $bodyRows = array_slice($movedRows, max($markedRows, $isFirstRowOfFigures ? 1 : 0));
            $labelsByRow = [];

            for ($row = 0; $row < $headerRows; ++$row) {
                $labelsByRow[$row] = $this->header->place($rowLines[$row], $headerContinuations[$row] ?? [], $bodyRows);
            }

            $headerRowsFound = 0;

            while ($headerRowsFound < $markedRows && $labelsByRow[$headerRowsFound] !== null
                && $this->header->isHeaderRow($rowLines[$headerRowsFound], $labelsByRow[$headerRowsFound], $bodyRows, $smallestBodyType)) {
                ++$headerRowsFound;
            }

            if ($headerRowsFound === $markedRows) {
                break;
            }

            $markedRows = $headerRowsFound;
        }

        if ($headerRows > 0 && $markedRows === 0 && !$isFirstRowOfFigures) {
            return null;
        }

        foreach ($labelsByRow as $row => $labels) {
            // A row below the header that lines up stays where it is; so does the text of its wrapped cells.
            if ($row >= max($markedRows, $isFirstRowOfFigures ? 1 : 0) && $cellsByRow[$row] !== null && !isset($headerContinuations[$row])) {
                continue;
            }

            if ($labels === null) {
                return null;
            }

            $movedRows[$row] = $labels;
        }

        $cellsByRow = $movedRows;
        $bodyRows = array_slice($cellsByRow, max($markedRows, $isFirstRowOfFigures ? 1 : 0));
        $firstBodyRow = count($cellsByRow) - count($bodyRows);

        // A header that stands above rows with a header of their own is no header: never put labels over the wrong
        // numbers.
        if ($firstBodyRow > 0 && $this->hasAnotherHeader(array_slice($cellsByRow, 0, $firstBodyRow), $bodyRows)) {
            return null;
        }

        $columns = $this->columnsInReadingOrder($cellsByRow);

        if ($markedRows > 0) {
            array_splice($cellsByRow, 0, $markedRows, $this->header->moveSpanningLabelsAboveTheirFirstColumn(array_slice($cellsByRow, 0, $markedRows), $bodyRows, $columns));
            $columns = $this->columnsInReadingOrder($cellsByRow);
        }

        // Running text is looked for before the join: cells of two positions read as one column, such as "2024 - 2026"
        // above "jährlich", would look like a sentence that goes on.
        $bodyRowsAtAnchors = array_slice($rowsAtAnchors, $firstBodyRow);

        if (count($columns) < self::MIN_COLUMNS || $this->hasAColumnOfRunningText($bodyRowsAtAnchors, $this->columnsInReadingOrder($bodyRowsAtAnchors), $firstBodyRow === 0) || !$this->hasAColumnOfShortCells($bodyRows, $columns)) {
            return null;
        }

        // A letter taken off a row that is no header row would be lost.
        if (array_any(array_keys($tabLetters), static fn(int $row): bool => $row >= $markedRows)) {
            return null;
        }

        $alignments = $this->alignments($bodyRows, $columns, $joinedColumnsOfAmounts);

        $isLastColumnOfReferences = ReferenceColumn::isTheColumnOfTheReferences(
            array_map(static fn(array $cells): ?LayoutRun => $cells[$columns[array_key_last($columns)]] ?? null, $cellsByRow),
            $lines,
            array_keys($referencesByRow + $tabLetters),
            $markedRows,
        );

        $rows = $this->rows($cellsByRow, $alignments, $labelIndents ?? [], $markedRows);

        return $this->accountNumbers->apply($isLastColumnOfReferences
            ? ReferenceColumn::fillLastColumnWithReferences($rows, $referencesByRow, $tabLetters)
            : ReferenceColumn::appendReferenceColumn($rows, $referencesByRow, $tabLetters));
    }

    /**
     * @param non-empty-list<TableLine> $lines
     */
    private function hasContinuations(array $lines): bool
    {
        return ($lines[1] ?? null)?->isContinuation === true;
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
     * label into a column than the header rows did is the header of the rows below it. A header that is merely repeated
     * and a second header line above the values are none.
     *
     * @param list<array<int, LayoutRun>> $headerRows column => label, of every header row
     * @param list<array<int, LayoutRun>>           $bodyRows
     */
    private function hasAnotherHeader(array $headerRows, array $bodyRows): bool
    {
        $hasSeenValues = false;

        foreach ($bodyRows as $cells) {
            if (array_filter($cells, fn(LayoutRun $cell): bool => $this->header->isValue($cell->text)) !== []) {
                $hasSeenValues = true;
                continue;
            }

            if (!$hasSeenValues || count($cells) < self::MIN_COLUMNS || array_filter($cells, static fn(LayoutRun $cell): bool => !$cell->bold) !== []) {
                continue;
            }

            foreach ($cells as $column => $cell) {
                if (array_all($headerRows, static fn(array $header): bool => $cell->text !== ($header[$column]->text ?? null))) {
                    return true;
                }
            }
        }

        return false;
    }

    public function isValue(string $text): bool
    {
        return $this->header->isValue($text);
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
     * Whether the column holds amounts and, beside them, nothing but marks of missing values.
     *
     * @param list<array<int, LayoutRun>> $rows
     */
    private function holdsOnlyAmounts(array $rows, int $anchorIndex): bool
    {
        $cells = array_filter(array_column($rows, $anchorIndex), static fn(LayoutRun $cell): bool => !MissingValueMark::matches($cell->text));

        return $cells !== [] && array_all($cells, fn(LayoutRun $cell): bool => $this->amountText->isAmount($cell->text));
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
     * @param array<int, LayoutRun> $cells anchor index => cell of the row above
     *
     * @return ?int the anchor of the references of the row when the segment is the rest of them at their left edge
     *              (bl-afp page 172: ",4" under "2,3"). The references are set at two edges: the amounts end at 807, the
     *              single numbers at 797, so the edge of the cell tells where the rest belongs.
     */
    private function cellOfTheReferenceThatBroke(array $cells, LayoutRun $segment): ?int
    {
        foreach ($cells as $anchorIndex => $cell) {
            // The references stand right of everything else in their row: a decimal in a column of figures is none.
            if ($anchorIndex >= 0 && TableLine::isTheRestOfReferences($cell->text, $segment->text) && abs($cell->left - $segment->left) <= self::ANCHOR_TOLERANCE
                && $cell->right >= $segment->right && $cell->left >= max(array_map(static fn(LayoutRun $other): float => $other->left, $cells))) {
                return $anchorIndex;
            }
        }

        return null;
    }

    /**
     * The next line of a wrapped cell joined to the cell, as a paragraph is. The references of the footnotes have no
     * spaces: a list that breaks inside ("2,3" and ",4", "1,1" and "0") is one list.
     */
    private function joinedWithTheLineBelow(LayoutRun $cell, LayoutRun $segment): LayoutRun
    {
        if (!TableLine::isTheRestOfReferences($cell->text, $segment->text)) {
            return $this->header->joinLines($cell, $segment);
        }

        $text = $cell->text . $segment->text;

        return new LayoutRun($text, min($cell->left, $segment->left), max($cell->right, $segment->right), $cell->bold && $segment->bold, $cell->italic && $segment->italic, parts: EmphasisPart::joined(EmphasisPart::partsOf($cell), EmphasisPart::partsOf($segment), $text) ?? []);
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
     * A small number behind the last value of a row, right of the edge where most rows end, is the footnote reference of
     * its row, like the marked ones of the other rows (the layout reader did not mark it). When most rows have one it
     * is a column of its own and the edge moves out with it.
     *
     * @param non-empty-list<TableLine> $lines
     *
     * @return non-empty-list<TableLine>
     */
    private function withTrailingNumbersAsReferences(array $lines): array
    {
        $rows = array_filter($lines, static fn(TableLine $line): bool => $line->isTabularRow());
        $lastOf = static fn(TableLine $row): LayoutRun => $row->segments[array_key_last($row->segments)];

        if (count($rows) < self::MIN_ROWS) {
            return $lines;
        }

        $bodyRight = $this->median(array_values(array_map(static fn(TableLine $row): float => $lastOf($row)->right, $rows)));
        $isReference = fn(TableLine $row): bool => count($row->segments) > self::MIN_SEGMENTS_BEFORE_A_TRAILING_REFERENCE
            && preg_match(self::TRAILING_REFERENCE_PATTERN, $lastOf($row)->text) === 1
            && $this->isValue($row->segments[count($row->segments) - 2]->text)
            && !$row->hasMarginReference()
            && $lastOf($row)->left >= $bodyRight + self::MIN_GAP_OF_A_TRAILING_REFERENCE_PIXELS;

        return array_map(static fn(TableLine $line): TableLine => isset($rows[array_search($line, $lines, true)]) && $isReference($line) ? $line->withLastSegmentAsReference() : $line, $lines);
    }

    /**
     * @param non-empty-list<float> $values
     */
    private function median(array $values): float
    {
        sort($values);

        return $values[intdiv(count($values), 2)];
    }

    /**
     * The anchor of the label cell of a row when the line below starts inside the label (a label that wraps below its
     * row, its text further right than the code in front of it).
     *
     * @param array<int, LayoutRun> $cells
     * @param bool                  $mustBeIndented only a line that starts right of the left edge of the label (the text after a code)
     */
    private function cellOfTheLabelOf(?TableLine $row, array $cells, LayoutRun $segment, bool $mustBeIndented): ?int
    {
        $label = $row?->segments[0];

        if ($label === null || $segment->left < $label->left - self::ANCHOR_TOLERANCE || $segment->left > $label->right
            || ($mustBeIndented && $segment->left <= $label->left + self::ANCHOR_TOLERANCE)) {
            return null;
        }

        foreach ($cells as $anchorIndex => $cell) {
            if ($cell === $label) {
                return $anchorIndex;
            }
        }

        return null;
    }

    /**
     * A label that wraps above the row with its amount (the amount stands on its last line) is joined to the label of
     * that row: a single segment at the left edge of the next row's label, which goes on there (TableLine::wrapsOnto),
     * in the weight of that label (a bold group title above a row in lower case is no wrapped label).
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
                && $above->segments[0]->bold === $line->segments[0]->bold
                && TableLine::wrapsOnto($above->segments[0]->text, $line->segments[0]->text)) {
                $joined[$last] = $line->withFirstSegment($this->header->joinLines($above->segments[0], $line->segments[0]));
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
                : $this->anchorAt($anchors, $segment) ?? $this->rightEdgeOfAColumnBelowTheDash($anchors, $segment);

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
     * The dash of a missing value is not set at the right edge of its column of amounts, but across it (bs-fkom page 50:
     * the dash stands at 799 to 816, the amounts end at 810).
     *
     * @param list<ColumnAnchor> $anchors
     *
     * @return ?int the anchor of the one column of amounts whose right edge the dash stands across, otherwise null
     */
    private function rightEdgeOfAColumnBelowTheDash(array $anchors, LayoutRun $segment): ?int
    {
        if (preg_match(self::MISSING_VALUE_DASH_PATTERN, $segment->text) !== 1) {
            return null;
        }

        $columns = array_keys(array_filter($anchors, static fn(ColumnAnchor $anchor): bool => $anchor->isRightEdge && $anchor->position >= $segment->left && $anchor->position <= $segment->right));

        return count($columns) === 1 ? $columns[0] : null;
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
     * A cell that repeats the one above it ("jährlich" in every row) goes on with nothing.
     *
     * @param list<array<int, LayoutRun>> $bodyRows
     * @param list<int>                   $columns
     * @param bool                       $hasNoHeader a word cut at the line end counts double only in lines without a header
     *                                                (a table of questions with a header wraps its cells as well)
     */
    private function hasAColumnOfRunningText(array $bodyRows, array $columns, bool $hasNoHeader): bool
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

                if ($above->text !== $below->text && !SentenceEnd::isAt($above->text) && preg_match('/^\p{Ll}/u', $below->text) === 1) {
                    // A word cut at the end of the line is the surest sign that the text goes on, unless the first column
                    // holds short labels ("ANTRAG" | "BEGRÜNDUNG"): then the text beside them is the value of a field.
                    $isCut = $hasNoHeader && preg_match('/\p{L}-$/u', $above->text) === 1 && $this->meanLength($bodyRows, $columns[0]) > self::MAX_MEAN_LENGTH_OF_SHORT_CELLS;
                    $continuations += $isCut ? self::MIN_SENTENCE_CONTINUATIONS : 1;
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
    private function labelIndents(array $rowLines, array $tabularRows, int $headerRows): ?array
    {
        $firstLefts = array_map(static fn(TableLine $line): float => $line->segments[0]->left, $rowLines);
        $header = array_slice($rowLines, 0, $headerRows);
        $bodyTabularRows = array_filter($tabularRows, static fn(TableLine $line): bool => !in_array($line, $header, true));
        $lastRights = array_map(static fn(TableLine $line): float => $line->segments[array_key_last($line->segments)]->right, $bodyTabularRows);

        if (count($this->clusterStarts($firstLefts)) < 2 || $lastRights === [] || max($lastRights) - min($lastRights) > self::ANCHOR_TOLERANCE
            || $this->startWithNumbersBesideEachOther($bodyTabularRows)) {
            return null;
        }

        $anchors = $this->anchors($tabularRows, true, $header);
        $labelLefts = [];
        foreach (array_slice($rowLines, $headerRows) as $line) {
            if ($this->anchorOfAFirstSegment($anchors, $line->segments[0]) === null) {
                $labelLefts[] = $line->segments[0]->left;
            }
        }
        $levels = $this->clusterStarts($labelLefts);

        return array_map(static function (TableLine $line) use ($levels, $header): int {
            if (in_array($line, $header, true)) {
                return 0;
            }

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
     *              edge, or an amount or a mark of a missing value at its right edge; otherwise null
     */
    private function anchorOfAFirstSegment(array $anchors, LayoutRun $segment): ?int
    {
        $anchorIndex = $this->anchorAt($anchors, $segment);

        if ($anchorIndex === null) {
            return null;
        }

        $isAmount = $this->amountText->isAmount($segment->text);
        $belongsToTheAnchor = $anchors[$anchorIndex]->isRightEdge ? $isAmount || MissingValueMark::matches($segment->text) : !$isAmount;

        return $belongsToTheAnchor ? $anchorIndex : null;
    }

    /**
     * @param list<TableLine> $tabularRows
     * @param list<TableLine> $headerLines the rows that are placed by their labels
     *
     * @return list<ColumnAnchor>
     */
    private function anchors(array $tabularRows, bool $firstSegmentIsLabel, array $headerLines): array
    {
        [$texts, $amounts, $marks] = $this->segmentsByKind($tabularRows, $firstSegmentIsLabel);
        // A header label says nothing about the alignment of the cells below it.
        $textsBelowTheHeader = array_filter($texts, static fn(array $text): bool => !in_array($tabularRows[$text[1]], $headerLines, true));
        $textRuns = array_column($textsBelowTheHeader, 0);
        $amountRights = array_map(static fn(array $amount): float => $amount[0]->right, $amounts);

        foreach ($marks as $mark) {
            if ($this->isAMarkOfAColumnOfAmounts($mark[0], $amountRights, $textRuns)) {
                $amounts[] = $mark;
            } else {
                $texts[] = $mark;
            }
        }

        // An amount lines up at its right edge; its left edge depends on the number of digits.
        $lefts = array_map(static fn(array $text): array => [$text[0]->left, $text[1]], $texts);
        $rights = array_map(static fn(array $amount): array => [$amount[0]->right, $amount[1]], $amounts);

        return [...$this->anchorsOf($lefts, false), ...$this->anchorsOf($rights, true), ...$this->rightEdgesOfWords($texts)];
    }

    /**
     * @param list<TableLine> $tabularRows
     *
     * @return array{list<array{LayoutRun, int}>, list<array{LayoutRun, int}>, list<array{LayoutRun, int}>} the texts,
     *         amounts and marks of missing values, each with its row index
     */
    private function segmentsByKind(array $tabularRows, bool $firstSegmentIsLabel): array
    {
        $texts = [];
        $amounts = [];
        $marks = [];

        foreach ($tabularRows as $rowIndex => $line) {
            foreach ($line->segments as $index => $segment) {
                if ($firstSegmentIsLabel && $index === 0) {
                    continue;
                }

                if ($this->amountText->isAmount($segment->text)) {
                    $amounts[] = [$segment, $rowIndex];
                } elseif (MissingValueMark::matches($segment->text)) {
                    $marks[] = [$segment, $rowIndex];
                } else {
                    $texts[] = [$segment, $rowIndex];
                }
            }
        }

        return [$texts, $amounts, $marks];
    }

    /**
     * Whether a mark of a missing value is set at the right edge of a column of amounts. A mark that starts where a text
     * starts belongs to the left-aligned column of that text.
     *
     * @param list<float>     $amountRights
     * @param list<LayoutRun> $texts        of the rows below the header, without the marks
     */
    private function isAMarkOfAColumnOfAmounts(LayoutRun $mark, array $amountRights, array $texts): bool
    {
        return !array_any($texts, static fn(LayoutRun $text): bool => abs($text->left - $mark->left) <= self::ANCHOR_TOLERANCE)
            && array_any($amountRights, static fn(float $right): bool => abs($right - $mark->right) <= self::ANCHOR_TOLERANCE);
    }

    /**
     * The right edges where single words line up that do not line up at their left edge: units set right-aligned
     * ("Laufmeter", "Gigabites", "Anzahl" all end at 404 on bl-afp page 140). A column of text that is aligned left needs
     * none.
     *
     * @param list<array{LayoutRun, int}> $words the text segments and their row index
     *
     * @return list<ColumnAnchor>
     */
    private function rightEdgesOfWords(array $words): array
    {
        $singleWords = array_filter($words, static fn(array $word): bool => preg_match(self::SINGLE_WORD_PATTERN, $word[0]->text) === 1);
        $anchors = [];

        foreach ($this->anchorsOf(array_map(static fn(array $word): array => [$word[0]->right, $word[1]], array_values($singleWords)), true) as $anchor) {
            $atTheEdge = array_filter($singleWords, static fn(array $word): bool => abs($word[0]->right - $anchor->position) <= self::ANCHOR_TOLERANCE);
            $lefts = array_map(static fn(array $word): float => $word[0]->left, $atTheEdge);

            if ($lefts !== [] && max($lefts) - min($lefts) > self::ANCHOR_TOLERANCE) {
                $anchors[] = $anchor;
            }
        }

        return $anchors;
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

    private function isBold(TableLine $row): bool
    {
        return array_filter($row->segments, static fn(LayoutRun $segment): bool => !$segment->bold) === [];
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
    private function rows(array $cellsByRow, array $alignments, array $labelIndents, int $markedRows): array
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
                    $segment === null ? [] : CellEmphasis::spansOf($segment),
                );
            }

            $rows[] = new TableRow($tableCells, $rowIndex < $markedRows);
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
            $cells = array_column($bodyRows, $anchorIndex);
            $holdsAnAmount = array_any($cells, fn(LayoutRun $cell): bool => $this->amountText->isAmount($cell->text));
            // Marks set on the anchor of the amounts make a column of two kinds of cells, like anchors that are joined.
            $isJoined = in_array($anchorIndex, $joinedColumnsOfAmounts, true)
                || ($holdsAnAmount && array_any($cells, static fn(LayoutRun $cell): bool => MissingValueMark::matches($cell->text)));
            $maxLengthOfText = $isJoined ? self::MAX_MEAN_LENGTH_OF_SHORT_CELLS : 0;
            // A mark of a missing value or a bound ("<-100.0%") does not take the right alignment from a column of amounts.
            $otherCells = array_filter($cells, fn(LayoutRun $cell): bool => !$this->amountText->isAmount($cell->text)
                && !($holdsAnAmount && (MissingValueMark::matches($cell->text) || MissingValueMark::isBoundOfAPercentage($cell->text)))
                && mb_strlen($cell->text) > $maxLengthOfText);

            $alignments[$anchorIndex] = $cells !== [] && $otherCells === [] ? CellAlignment::Right : CellAlignment::Left;
        }

        return $alignments;
    }
}
