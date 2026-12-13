<?php

declare(strict_types=1);

namespace PdfReader\Layout;

/**
 * Measures whether the paragraphs of the columns of a band start on the same rows. Text that flows from one column
 * into the next starts its paragraphs wherever they happen to fall; a table of text (a synopsis: every section is a
 * row, read across) starts every cell on the row of the cell next to it.
 *
 * @internal Helper of the column analysis, not part of the public API.
 */
final class RowStartAlignment
{
    /** A row starts a paragraph when the gap above it is more than this many times the usual gap of its column. */
    private const PARAGRAPH_GAP_FACTOR = TextCellMeasures::PARAGRAPH_GAP_FACTOR;

    /** Tops of fragments this close are one row. */
    private const SAME_ROW_TOLERANCE_IN_PIXELS = 3.0;

    private const SAME_START_TOLERANCE_IN_PIXELS = 4.0;

    /** With fewer starts in a column the alignment says nothing. */
    private const MIN_STARTS_PER_COLUMN = 4;

    /** With fewer paragraph starts in all columns together the tolerant alignment says nothing. */
    private const MIN_STARTS = 10; // 4 turned a page of picture cards into text cells; tuned on the corpus only, no proof beyond it

    /** Columns whose paragraphs start on the same rows to this share are the cells of a table, not text that flows. */
    private const MIN_ROW_ALIGNMENT_OF_TABLE = 0.8;

    /**
     * The share of paragraph starts that cut into no other column, from which columns are cells although some cells are empty
     * or without counterpart. More is asked than of the exact measure: that measure counts an empty cell against the table, this
     * one does not, so a text with a few starts out of line must still fail (every synopsis page of the corpus has 1.0).
     */
    private const MIN_CONSISTENT_STARTS_OF_CELLS = 0.9; // tuned on the synopsis pages of the corpus; no proof beyond it

    /**
     * Whether the paragraphs of the columns start on the same rows: exactly, or tolerating the cells that are empty or
     * that have no counterpart in the other column (a synopsis: new text without old text, "unchanged" centred in its cell).
     */
    public function isAligned(ColumnCandidate $candidate, float $columnToleranceInPixels): bool
    {
        $exact = $this->measure($candidate, $columnToleranceInPixels);
        $tolerant = $this->measureTolerantOfEmptyCells($candidate, $columnToleranceInPixels);

        return ($exact !== null && $exact >= self::MIN_ROW_ALIGNMENT_OF_TABLE) || ($tolerant !== null && $tolerant >= self::MIN_CONSISTENT_STARTS_OF_CELLS);
    }

    /**
     * @param float $columnToleranceInPixels the tolerance of the column edges the candidate assigns fragments with
     *
     * @return float|null the lowest share, over all pairs of columns, of the paragraph starts of the column of the pair
     *                    with fewer starts that have a start in the other column on the same row; null when a column
     *                    has too few starts to tell
     */
    public function measure(ColumnCandidate $candidate, float $columnToleranceInPixels): ?float
    {
        $startsOfColumns = array_values(array_map(
            fn(array $tops): array => $this->findParagraphStarts($tops),
            $this->collectRowTopsOfColumns($candidate, $columnToleranceInPixels),
        ));
        $lowestShare = null;

        foreach ($startsOfColumns as $index => $starts) {
            if ($index > 0 && count($starts) < self::MIN_STARTS_PER_COLUMN || count($startsOfColumns[0]) < self::MIN_STARTS_PER_COLUMN) {
                return null;
            }

            for ($earlier = 0; $earlier < $index; ++$earlier) {
                $share = $this->shareOfAlignedStarts($startsOfColumns[$earlier], $starts);
                $lowestShare = $lowestShare === null ? $share : min($lowestShare, $share);
            }
        }

        return $lowestShare;
    }

    /**
     * @param float $columnToleranceInPixels the tolerance of the column edges the candidate assigns fragments with
     *
     * @return float|null the share of all paragraph starts of the columns that do not cut into the text of another
     *                    column: a start is consistent when every other column has a start on the same row, or has no
     *                    text there (an empty cell, a paragraph that ended above, a paragraph without counterpart); it is
     *                    inconsistent when another column goes on in the middle of a paragraph on that row, as the
     *                    columns of flowing text do; null when the columns have too few starts to tell
     */
    public function measureTolerantOfEmptyCells(ColumnCandidate $candidate, float $columnToleranceInPixels): ?float
    {
        $topsOfColumns = array_values($this->collectRowTopsOfColumns($candidate, $columnToleranceInPixels));

        if (count($topsOfColumns) < 2) {
            return null;
        }

        $usualGap = $this->findUsualGap($topsOfColumns);
        $startsOfColumns = array_map(fn(array $tops): array => $this->findParagraphStartsAtGap($tops, $usualGap), $topsOfColumns);
        $allStarts = array_sum(array_map(count(...), $startsOfColumns));
        $starts = 0;
        $consistentStarts = 0;

        foreach ($startsOfColumns as $column => $columnStarts) {
            foreach ($columnStarts as $start) {
                $isCutting = $this->isStartCuttingIntoAnotherColumn($start, $column, $topsOfColumns, $startsOfColumns, $usualGap);

                // A cell of one line that stands inside a paragraph of another column (the "unchanged" that is centred in
                // its cell, a label) says nothing; a paragraph that does is flowing text.
                if ($isCutting && !$this->isParagraphStart($start, $topsOfColumns[$column], $usualGap)) {
                    continue;
                }

                ++$starts;
                $consistentStarts += $isCutting ? 0 : 1;
            }
        }

        return $allStarts < self::MIN_STARTS || $starts === 0 ? null : $consistentStarts / $starts;
    }

    /**
     * @param list<float> $tops sorted
     */
    private function isParagraphStart(float $start, array $tops, float $usualGap): bool
    {
        $index = array_search($start, $tops, true);

        return $index !== false && isset($tops[$index + 1]) && $tops[$index + 1] - $start <= self::PARAGRAPH_GAP_FACTOR * $usualGap;
    }

    /**
     * @param list<list<float>> $topsOfColumns
     * @param list<list<float>> $startsOfColumns
     */
    private function isStartCuttingIntoAnotherColumn(float $start, int $column, array $topsOfColumns, array $startsOfColumns, float $usualGap): bool
    {
        foreach ($topsOfColumns as $other => $tops) {
            if ($other !== $column && !$this->hasStartNear($startsOfColumns[$other], $start) && $this->isInsideAParagraph($tops, $start, $usualGap)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param list<float> $starts
     */
    private function hasStartNear(array $starts, float $top): bool
    {
        foreach ($starts as $start) {
            if (abs($start - $top) <= self::SAME_START_TOLERANCE_IN_PIXELS) {
                return true;
            }
        }

        return false;
    }

    /**
     * A row lies inside a paragraph of a column when two lines of the column that follow each other at the usual distance
     * enclose it (or it is the row of one of them).
     *
     * @param list<float> $tops sorted
     */
    private function isInsideAParagraph(array $tops, float $top, float $usualGap): bool
    {
        for ($index = 1; $index < count($tops); ++$index) {
            $isOneParagraph = $tops[$index] - $tops[$index - 1] <= self::PARAGRAPH_GAP_FACTOR * $usualGap;

            if ($isOneParagraph && $tops[$index - 1] - self::SAME_START_TOLERANCE_IN_PIXELS <= $top && $top <= $tops[$index] + self::SAME_START_TOLERANCE_IN_PIXELS) {
                return true;
            }
        }

        return false;
    }

    /**
     * The usual distance of two lines of a paragraph in the band: the lower quartile of all distances between the rows of
     * a column. A column of single-line cells has only paragraph gaps, the other columns tell the line distance.
     *
     * @param list<list<float>> $topsOfColumns
     */
    private function findUsualGap(array $topsOfColumns): float
    {
        $gaps = [];

        foreach ($topsOfColumns as $tops) {
            for ($index = 1; $index < count($tops); ++$index) {
                $gaps[] = $tops[$index] - $tops[$index - 1];
            }
        }

        sort($gaps);

        return $gaps === [] ? 0.0 : $gaps[intdiv(count($gaps), 4)];
    }

    /**
     * @return array<int, list<float>> the sorted tops of the rows of every column, one per row of the column
     */
    private function collectRowTopsOfColumns(ColumnCandidate $candidate, float $columnToleranceInPixels): array
    {
        $topsOfColumns = [];

        foreach ($candidate->rows as $row) {
            foreach ($row as $fragment) {
                if (trim($fragment->text) !== '') {
                    $topsOfColumns[$candidate->columnIndexOf($fragment, $columnToleranceInPixels)][] = $fragment->top;
                }
            }
        }

        ksort($topsOfColumns);

        return array_map($this->mergeTopsOfSameRow(...), $topsOfColumns);
    }

    /**
     * @param list<float> $tops
     *
     * @return list<float>
     */
    private function mergeTopsOfSameRow(array $tops): array
    {
        sort($tops);
        $rowTops = [];

        foreach ($tops as $top) {
            if ($rowTops === [] || $top - $rowTops[array_key_last($rowTops)] > self::SAME_ROW_TOLERANCE_IN_PIXELS) {
                $rowTops[] = $top;
            }
        }

        return $rowTops;
    }

    /**
     * @param list<float> $rowTops sorted
     *
     * @return list<float>
     */
    private function findParagraphStarts(array $rowTops): array
    {
        if (count($rowTops) < 2) {
            return $rowTops;
        }

        $gaps = [];

        for ($index = 1; $index < count($rowTops); ++$index) {
            $gaps[] = $rowTops[$index] - $rowTops[$index - 1];
        }

        $sortedGaps = $gaps;
        sort($sortedGaps);
        $usualGap = $sortedGaps[intdiv(count($sortedGaps), 2)];
        $starts = [$rowTops[0]];

        foreach ($gaps as $index => $gap) {
            if ($gap > self::PARAGRAPH_GAP_FACTOR * $usualGap) {
                $starts[] = $rowTops[$index + 1];
            }
        }

        return $starts;
    }

    /**
     * @param list<float> $firstStarts
     * @param list<float> $starts
     */
    private function shareOfAlignedStarts(array $firstStarts, array $starts): float
    {
        [$fewer, $more] = count($firstStarts) <= count($starts) ? [$firstStarts, $starts] : [$starts, $firstStarts];
        $aligned = 0;

        foreach ($fewer as $start) {
            foreach ($more as $otherStart) {
                if (abs($start - $otherStart) <= self::SAME_START_TOLERANCE_IN_PIXELS) {
                    ++$aligned;
                    break;
                }
            }
        }

        return $aligned / count($fewer);
    }

    /**
     * @param list<float> $rowTops sorted
     *
     * @return list<float>
     */
    private function findParagraphStartsAtGap(array $rowTops, float $usualGap): array
    {
        if ($rowTops === []) {
            return [];
        }

        $starts = [$rowTops[0]];

        for ($index = 1; $index < count($rowTops); ++$index) {
            if ($rowTops[$index] - $rowTops[$index - 1] > self::PARAGRAPH_GAP_FACTOR * $usualGap) {
                $starts[] = $rowTops[$index];
            }
        }

        return $starts;
    }
}
