<?php

declare(strict_types=1);

namespace PdfReader\Layout;

/**
 * Reads running text that is set in two columns one column after the other. pdftohtml delivers the fragments of both
 * columns, and the rows built from their heights would glue every line of the left column to the line of the right
 * column. A band of rows is a set of text columns when
 *
 *  - at least MIN_ROWS rows have a gap of a gutter's width with a wide piece of text on both sides, and the right
 *    piece starts at the same place in all of them,
 *  - no fragment of the band crosses that place, and no gap between two rows is larger than a paragraph or a heading
 *    needs (a picture ends the columns), and
 *  - the right pieces reach the width of a text column in at least one row, and the left pieces are as wide as one
 *    and reach up to the gutter (in most rows): running text fills its column, while the date, label or number
 *    column of a table is narrow or ends far before the next column starts. Two rows are enough for the captions of
 *    two pictures side by side, but then both must be of two text columns.
 *
 * The rows of such a band are split at the start of the right column; the pieces of the left column come first, then
 * the pieces of the right column. All numbers are pixels at the zoom pdftohtml is run with.
 *
 * @internal Helper of the layout reader, not part of the public API.
 */
final class ColumnBandSplitter
{
    private const MIN_GUTTER_WIDTH = 12.0;
    private const MIN_COLUMN_TEXT_WIDTH = 60.0;
    private const SAME_START_TOLERANCE = 6.0;
    private const MIN_ROWS = 2;
    private const ROWS_THAT_MUST_ALL_BE_TEXT_COLUMNS = 5;
    private const MAX_GAP_BETWEEN_ROWS = 80.0;
    private const MAX_GAP_TO_A_TRAILING_ROW = 40.0;
    private const NEAR_GUTTER_DISTANCE = 90.0;
    private const MIN_TEXT_COLUMN_WIDTH_OF_ROW = 200.0;
    private const MIN_SHARE_OF_ROWS_NEAR_GUTTER = 0.5;

    /**
     * @param list<non-empty-list<TextFragment>> $rows from top to bottom, each row from left to right
     * @param (\Closure(list<non-empty-list<TextFragment>>, list<non-empty-list<TextFragment>>): bool)|null $isToBeSplit
     *                                             gets the pieces of a band left and right of the column start and says
     *                                             whether the band is split; default: every band is
     *
     * @return list<non-empty-list<TextFragment>>
     */
    public function split(array $rows, ?\Closure $isToBeSplit = null): array
    {
        $result = [];
        $next = 0;

        foreach ($this->bands($rows) as $band) {
            array_push($result, ...array_slice($rows, $next, $band['firstRow'] - $next));
            $bandRows = array_slice($rows, $band['firstRow'], $band['rowCount']);
            [$left, $right] = $this->splitBand($bandRows, $band['columnStart']);
            array_push($result, ...($isToBeSplit === null || $isToBeSplit($left, $right) ? [...$left, ...$right] : $bandRows));
            $next = $band['firstRow'] + $band['rowCount'];
        }

        array_push($result, ...array_slice($rows, $next));

        return $result;
    }

    /**
     * The bands of text columns the criteria find: the index of the first row, the number of rows and the left edge of
     * the right column.
     *
     * @param list<non-empty-list<TextFragment>> $rows from top to bottom, each row from left to right
     *
     * @return list<array{firstRow: int, rowCount: int, columnStart: float}>
     */
    public function bands(array $rows): array
    {
        $bands = [];
        $index = 0;

        while ($index < count($rows)) {
            $band = $this->bandStartingAt($rows, $index);

            if ($band === null) {
                ++$index;
                continue;
            }

            [$rowCount, $columnStart] = $band;
            $bands[] = ['firstRow' => $index, 'rowCount' => $rowCount, 'columnStart' => $columnStart];
            $index += $rowCount;
        }

        return $bands;
    }

    /**
     * @param list<non-empty-list<TextFragment>> $rows
     *
     * @return array{int, float}|null the number of rows of the band and the left edge of its right column
     */
    private function bandStartingAt(array $rows, int $first): ?array
    {
        foreach ($this->columnStartsOf($rows[$first]) as $columnStart) {
            $splitRows = 0;
            $nearGutter = 0;
            $widestRightPiece = 0.0;
            $lastSplitRow = null;

            for ($index = $first; $index < count($rows); ++$index) {
                $row = $rows[$index];

                if ($this->crosses($row, $columnStart) || $this->isFarBelow($rows[$index - 1] ?? null, $row, $index > $first)) {
                    break;
                }

                if (in_array(true, array_map(static fn(float $start): bool => abs($start - $columnStart) <= self::SAME_START_TOLERANCE, $this->columnStartsOf($row)), true)) {
                    ++$splitRows;
                    $lastSplitRow = $index;
                    $nearGutter += $this->isRowOfTwoTextColumns($row, $columnStart) ? 1 : 0;
                    $widestRightPiece = max($widestRightPiece, $this->rightPieceWidth($row, $columnStart));
                }
            }

            if ($lastSplitRow === null || $splitRows < self::MIN_ROWS || $widestRightPiece < self::MIN_TEXT_COLUMN_WIDTH_OF_ROW) {
                continue;
            }

            $requiredRows = $splitRows < self::ROWS_THAT_MUST_ALL_BE_TEXT_COLUMNS ? $splitRows : self::MIN_SHARE_OF_ROWS_NEAR_GUTTER * $splitRows;

            if ($nearGutter < $requiredRows) {
                continue;
            }

            return [$this->withTrailingRowsOfOneColumn($rows, $lastSplitRow, $columnStart) - $first + 1, $columnStart];
        }

        return null;
    }

    /**
     * A caption or a column goes on in a row that has text in one column only (the last syllable of a word, a short
     * line): such rows directly below the band belong to it.
     *
     * @param list<non-empty-list<TextFragment>> $rows
     *
     * @return int the index of the last row of the band
     */
    private function withTrailingRowsOfOneColumn(array $rows, int $lastSplitRow, float $columnStart): int
    {
        $last = $lastSplitRow;

        while (isset($rows[$last + 1])
            && !$this->crosses($rows[$last + 1], $columnStart)
            && $this->topOf($rows[$last + 1]) - $this->topOf($rows[$last]) <= self::MAX_GAP_TO_A_TRAILING_ROW
            && $this->columnStartsOf($rows[$last + 1]) === []) {
            ++$last;
        }

        return $last;
    }

    /**
     * The places in a row where a wide piece of text starts after a gutter and a wide piece of text lies before it.
     *
     * @param non-empty-list<TextFragment> $row
     *
     * @return list<float>
     */
    private function columnStartsOf(array $row): array
    {
        $starts = [];
        $reach = $row[0]->right;

        foreach (array_slice($row, 1) as $fragment) {
            if ($fragment->left - $reach >= self::MIN_GUTTER_WIDTH
                && $reach - $row[0]->left >= self::MIN_COLUMN_TEXT_WIDTH
                && $this->widthFrom($row, $fragment) >= self::MIN_COLUMN_TEXT_WIDTH) {
                $starts[] = $fragment->left;
            }

            $reach = max($reach, $fragment->right);
        }

        return $starts;
    }

    /**
     * @param non-empty-list<TextFragment> $row
     */
    private function widthFrom(array $row, TextFragment $start): float
    {
        $right = $start->right;

        foreach ($row as $fragment) {
            if ($fragment->left >= $start->left) {
                $right = max($right, $fragment->right);
            }
        }

        return $right - $start->left;
    }

    /**
     * @param non-empty-list<TextFragment>|null $previous
     * @param non-empty-list<TextFragment> $row
     */
    private function isFarBelow(?array $previous, array $row, bool $hasPrevious): bool
    {
        return $hasPrevious && $previous !== null && $this->topOf($row) - $this->topOf($previous) > self::MAX_GAP_BETWEEN_ROWS;
    }

    /**
     * @param non-empty-list<TextFragment> $row
     */
    private function topOf(array $row): float
    {
        return min(array_map(static fn(TextFragment $fragment): float => $fragment->top, $row));
    }

    /**
     * @param non-empty-list<TextFragment> $row
     */
    private function crosses(array $row, float $columnStart): bool
    {
        foreach ($row as $fragment) {
            if ($fragment->left < $columnStart - self::SAME_START_TOLERANCE && $fragment->right > $columnStart) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param non-empty-list<TextFragment> $row
     */
    private function rightPieceWidth(array $row, float $columnStart): float
    {
        $pieces = array_filter($row, static fn(TextFragment $fragment): bool => $fragment->left >= $columnStart - self::SAME_START_TOLERANCE);

        return $pieces === [] ? 0.0 : max(array_map(static fn(TextFragment $fragment): float => $fragment->right, $pieces)) - $columnStart;
    }

    /**
     * @param non-empty-list<TextFragment> $row
     */
    private function isRowOfTwoTextColumns(array $row, float $columnStart): bool
    {
        $reach = 0.0;
        $start = $columnStart;

        foreach ($row as $fragment) {
            if ($fragment->left < $columnStart - self::SAME_START_TOLERANCE) {
                $reach = max($reach, $fragment->right);
                $start = min($start, $fragment->left);
            }
        }

        return $columnStart - $reach <= self::NEAR_GUTTER_DISTANCE && $reach - $start >= self::MIN_TEXT_COLUMN_WIDTH_OF_ROW;
    }

    /**
     * @param list<non-empty-list<TextFragment>> $band
     *
     * @return array{list<non-empty-list<TextFragment>>, list<non-empty-list<TextFragment>>} the pieces of the rows left of the start and from it
     */
    private function splitBand(array $band, float $columnStart): array
    {
        $left = [];
        $right = [];

        foreach ($band as $row) {
            $leftPiece = array_values(array_filter($row, static fn(TextFragment $fragment): bool => $fragment->left < $columnStart - self::SAME_START_TOLERANCE));
            $rightPiece = array_values(array_filter($row, static fn(TextFragment $fragment): bool => $fragment->left >= $columnStart - self::SAME_START_TOLERANCE));

            if ($leftPiece !== []) {
                $left[] = $leftPiece;
            }

            if ($rightPiece !== []) {
                $right[] = $rightPiece;
            }
        }

        return [$left, $right];
    }
}
