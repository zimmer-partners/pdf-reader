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
    private const PARAGRAPH_GAP_FACTOR = 1.5;

    /** Tops of fragments this close are one row. */
    private const SAME_ROW_TOLERANCE_IN_PIXELS = 3.0;

    private const SAME_START_TOLERANCE_IN_PIXELS = 4.0;

    /** With fewer starts in a column the alignment says nothing. */
    private const MIN_STARTS_PER_COLUMN = 4;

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
}
