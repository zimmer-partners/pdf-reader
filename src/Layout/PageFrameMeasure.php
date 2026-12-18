<?php

declare(strict_types=1);

namespace PdfReader\Layout;

/**
 * Measures the frame of one page: the runs of text of its rows, the body rows, the footnote rows and the edges of the text.
 *
 * Running lines (headers, footers, page numbers) are cut from the rows by `RunningRowFinder` before the page is measured: they never
 * count as text of the frame and never start a heading run. A second cutter takes rows out by the position (a row that stands at the
 * same height on at least three pages, `RepeatedRowPositions`), which also finds a header of a part of the document or of a few pages,
 * and a header whose text changes beyond its digits.
 *
 * The thresholds were tuned against the reference of frames (`tests/Corpus/frames.tsv`) and the 166 documents of bs-docs; every
 * constant names the page that justified it. The value of a constant is tuned on that real page; a test pins the rule, not the value.
 *
 * @internal Helper of the text frame analysis, not part of the public API.
 */
final readonly class PageFrameMeasure
{
    /**
     * Two rows belong to one run of text when the gap between them is at most this many body line heights. A paragraph gap
     * is about one line and the gap before a heading about two, so a run reaches over headings; a header that stands
     * further away is not part of the text (bs-fkom budget p8: the table stands 70 pixels below the running header).
     */
    private const MAX_GAP_BETWEEN_RUNS_IN_LINE_HEIGHTS = 3.0;

    /**
     * The gap after a heading may be this many times wider before the text
     * is cut into runs: a heading stands further from the text it introduces than a paragraph from the next (bs-budget p180: a heading
     * and a bold lead paragraph before the text).
     */
    private const GAP_AFTER_A_HEADING_FACTOR = 2.0;

    /**
     * A row below the last body row, or a row set smaller than the body text above the first one, is part of the text only
     * if it follows closely (at most this many body line heights), so that a footer or a running header 40 pixels away is not (zh budget p3: the page number 35 pixels below the text).
     */
    private const MAX_GAP_TO_THE_BODY_ROW_AT_THE_EDGE_IN_LINE_HEIGHTS = 1.5;

    /**
     * A run of up to six rows (page number, running title, heading, column heads, unit line) that ends in a heading (larger than
     * the body or bold) and stands far above the text still belongs to it (bvb p5 and p11: the title of a chapter opener).
     */
    private const MAX_ROWS_OF_A_HEADING_RUN = 6;

    /** A fragment of at most this many digits and nothing else is a bare number (a page number, a footnote number) and does not decide how large a row is set. */
    private const MAX_DIGITS_OF_A_BARE_NUMBER = 4;

    /**
     * Rows at the edge that do not follow closely are still part of the text if there are at least this many of them: a
     * table set smaller than the body text below it (its rows are set in 10 pixels, the text in 14) is text, while
     * a footer or a running header has one or two lines (bs-budget p98: the table under the text, bs-budget p68).
     */
    private const MIN_ROWS_OF_A_BLOCK_AT_THE_EDGE_THAT_IS_TEXT = 4;

    /** A page has enough body text for a frame of its own when the runs of text hold at least this many body rows (a letter page has 4 to 6 lines of address). */
    private const MIN_BODY_ROWS = 5;

    /**
     * A run of rows counts as text only with at least this many body rows. One lonely line is no text if they
     * stand at the top or the bottom edge of the text area; between two runs that count they are part of it (efd p3: the chart labels above the text).
     */
    private const MIN_BODY_ROWS_OF_A_RUN = 2;

    public function __construct(
        private FootnoteRowFinder $footnoteRowFinder,
        private RepeatedRowPositions $repeatedRowPositions,
        private ?BodyTextStyle $documentStyle,
        private PageNumberForm $pageNumberForm,
    ) {}

    /**
     * @param list<non-empty-list<TextFragment>> $rows the rows of the page without its running lines
     *
     * @return ?PageFrame the frame measured on this page; null if the page has too little body text
     */
    public function measure(PageFragments $page, array $rows): ?PageFrame
    {
        $bodyStyle = BodyTextStyle::ofPage($page, $this->documentStyle);
        $bodyLineHeight = $bodyStyle === null ? null : $this->measureBodyLineHeight($rows, $bodyStyle);

        if ($bodyStyle === null || $bodyLineHeight === null) {
            return null;
        }

        $textRows = $this->findRowsOfTextArea($this->cutRunningHeaderAndFooter($rows, $bodyLineHeight), $bodyStyle, $bodyLineHeight);

        if ($textRows === [] || $this->countBodyRowsOf($textRows, $bodyStyle) < self::MIN_BODY_ROWS) {
            return null;
        }

        $footnoteRows = $this->footnoteRowFinder->findRows($rows, $this->findLastBodyRow($textRows, $bodyStyle), $bodyStyle, $bodyLineHeight);

        return $this->buildFrameOfTextRows($rows, $textRows, $footnoteRows, $bodyLineHeight);
    }

    /**
     * @param list<non-empty-list<TextFragment>> $rows
     * @param non-empty-list<non-empty-list<TextFragment>> $textRows
     * @param list<non-empty-list<TextFragment>> $footnoteRows
     */
    private function buildFrameOfTextRows(array $rows, array $textRows, array $footnoteRows, float $bodyLineHeight): PageFrame
    {
        $bodyBottom = $this->findBottomOfTextAboveFootnotes($rows, $textRows, $footnoteRows);

        return new PageFrame(
            top: RowMeasure::topOf($textRows[0]),
            bodyBottom: $bodyBottom,
            textBottom: max([$bodyBottom, ...array_map(RowMeasure::bottomOf(...), $footnoteRows)]),
            left: min(array_map(RowMeasure::leftOf(...), $textRows)),
            right: max(array_map(RowMeasure::rightOf(...), $textRows)),
            bodyLineHeight: $bodyLineHeight,
        );
    }

    /**
     * The bottom of everything above the footnotes (a signature block that is no run of text counts), or without footnotes the
     * bottom of the last row of text.
     *
     * @param list<non-empty-list<TextFragment>> $rows
     * @param non-empty-list<non-empty-list<TextFragment>> $textRows
     * @param list<non-empty-list<TextFragment>> $footnoteRows
     */
    private function findBottomOfTextAboveFootnotes(array $rows, array $textRows, array $footnoteRows): float
    {
        $rowsAbove = $textRows;

        if ($footnoteRows !== []) {
            $footnoteTop = RowMeasure::topOf($footnoteRows[0]);
            $rowsAbove = array_filter($rows, static fn(array $row): bool => RowMeasure::topOf($row) < $footnoteTop);
        }

        return max([0.0, ...array_map(RowMeasure::bottomOf(...), $rowsAbove)]);
    }

    /**
     * @param non-empty-list<TextFragment> $row
     */
    private function isPageNumberRow(array $row): bool
    {
        return $this->pageNumberForm->isPageNumberRow($row);
    }

    /**
     * @param non-empty-list<non-empty-list<TextFragment>> $textRows
     *
     * @return non-empty-list<TextFragment>
     */
    private function findLastBodyRow(array $textRows, BodyTextStyle $bodyStyle): array
    {
        foreach (array_reverse($textRows) as $row) {
            if (RowMeasure::isMostlySetIn($row, $bodyStyle) && !$this->isPageNumberRow($row)) {
                return $row;
            }
        }

        return $textRows[0];
    }

    /**
     * The text area: the rows from the first row of the first run that counts to the last row of the last run that counts,
     * so a short run between two runs that count is part of it; the rows below the last body row only as far as they follow it
     * closely.
     *
     * @param list<non-empty-list<TextFragment>> $rows
     *
     * @return list<non-empty-list<TextFragment>>
     */
    private function findRowsOfTextArea(array $rows, BodyTextStyle $bodyStyle, float $bodyLineHeight): array
    {
        $runs = $this->splitIntoRuns($rows, $bodyStyle, self::MAX_GAP_BETWEEN_RUNS_IN_LINE_HEIGHTS * $bodyLineHeight);
        $indexesOfRunsThatCount = array_keys(array_filter(
            $runs,
            fn(array $run): bool => $this->countBodyRowsOf($run, $bodyStyle) >= self::MIN_BODY_ROWS_OF_A_RUN,
        ));

        if ($indexesOfRunsThatCount === []) {
            return [];
        }

        $firstRunIndex = $this->includeHeadingRunsAbove($runs, $indexesOfRunsThatCount[0], $bodyStyle);

        for ($runIndex = $firstRunIndex; $runIndex < $indexesOfRunsThatCount[0]; ++$runIndex) {
            $runs[$runIndex] = $this->keepTrailingRowsNotSetSmaller($runs[$runIndex], $bodyStyle);
        }

        $runsOfTextArea = array_slice($runs, $firstRunIndex, $indexesOfRunsThatCount[array_key_last($indexesOfRunsThatCount)] - $firstRunIndex + 1);

        $rowsOfTextArea = $this->cutRowsFarBelowTheLastBodyRow(array_merge(...$runsOfTextArea), $bodyStyle, $bodyLineHeight);

        return $this->cutSmallRowsFarAboveTheFirstBodyRow($rowsOfTextArea, $bodyStyle, $bodyLineHeight);
    }

    /**
     * The title of a page stands far above its text (a chapter opener): the runs above the first run that counts, as far as
     * they are few rows that end with a heading (set larger than the body by the heading factor, or bold), belong to the text, without the small rows in front of the heading (a running header).
     *
     * @param list<list<non-empty-list<TextFragment>>> $runs
     *
     * @return int the index of the first run of the text area
     */
    private function includeHeadingRunsAbove(array $runs, int $firstRunIndex, BodyTextStyle $bodyStyle): int
    {
        while ($firstRunIndex > 0 && $this->isRunOfHeadingRows($runs[$firstRunIndex - 1], $bodyStyle)) {
            --$firstRunIndex;
        }

        return $firstRunIndex;
    }

    /**
     * @param list<non-empty-list<TextFragment>> $run
     *
     * @return list<non-empty-list<TextFragment>> the rows of the run from the first of its last rows that are set no smaller than the body text
     */
    private function keepTrailingRowsNotSetSmaller(array $run, BodyTextStyle $bodyStyle): array
    {
        $firstIndex = count($run);

        while ($firstIndex > 0 && !$this->isSetSmallerThanTheBodyIgnoringBareNumbers($run[$firstIndex - 1], $bodyStyle)) {
            --$firstIndex;
        }

        return array_slice($run, $firstIndex);
    }

    /**
     * @param list<non-empty-list<TextFragment>> $run
     */
    private function isRunOfHeadingRows(array $run, BodyTextStyle $bodyStyle): bool
    {
        $lastRow = end($run);

        return $lastRow !== false && count($run) <= self::MAX_ROWS_OF_A_HEADING_RUN && $this->isHeadingRow($lastRow, $bodyStyle);
    }

    /**
     * Bare numbers do not make a heading however large they are set: they are page numbers; the size of a row is that of its other fragments.
     *
     * @param non-empty-list<TextFragment> $row
     */
    private function isHeadingRow(array $row, BodyTextStyle $bodyStyle): bool
    {
        $words = $this->withoutBareNumbers($row);

        if ($words === []) {
            return false;
        }

        return max(array_map(static fn(TextFragment $fragment): float => $fragment->fontSize, $words)) >= $bodyStyle->headingSizeInPixels()
            || (array_all($words, static fn(TextFragment $fragment): bool => $fragment->bold) && !$this->isSetSmallerThanTheBodyIgnoringBareNumbers($row, $bodyStyle));
    }

    /**
     * A running header or footer, however it is set, is no text: the rows at the top (or at the bottom) that stand at the same
     * height on many pages, together with the rows that follow them closely, when a gap separates them from the rest.
     *
     * @param list<non-empty-list<TextFragment>> $rows
     *
     * @return list<non-empty-list<TextFragment>>
     */
    private function cutRunningHeaderAndFooter(array $rows, float $bodyLineHeight): array
    {
        $maxGap = self::MAX_GAP_TO_THE_BODY_ROW_AT_THE_EDGE_IN_LINE_HEIGHTS * $bodyLineHeight;
        $headerRowCount = $this->countRepeatingRowsFromTheEdge($rows, FrameEdge::Top, $maxGap);
        $rowsWithoutHeader = array_slice($rows, $headerRowCount);
        $footerRowCount = $this->countRepeatingRowsFromTheEdge(array_reverse($rowsWithoutHeader), FrameEdge::Bottom, $maxGap);

        return array_slice($rowsWithoutHeader, 0, count($rowsWithoutHeader) - $footerRowCount);
    }

    /**
     * @param non-empty-list<TextFragment> $rowCloserToTheEdge
     * @param non-empty-list<TextFragment> $rowFurtherIn
     */
    private function gapBetween(array $rowCloserToTheEdge, array $rowFurtherIn, FrameEdge $edge): float
    {
        return $edge === FrameEdge::Top
            ? RowMeasure::topOf($rowFurtherIn) - RowMeasure::bottomOf($rowCloserToTheEdge)
            : RowMeasure::topOf($rowCloserToTheEdge) - RowMeasure::bottomOf($rowFurtherIn);
    }

    /**
     * @param list<non-empty-list<TextFragment>> $rowsFromTheEdge the rows, read from the edge inwards
     *
     * @return int how many rows from the edge are a running header or footer: repeating rows that follow each other closely,
     *             with a gap of more than the limit behind them or set smaller than the row behind them (the header of the
     *             Basel-Stadt template stands one line above the table); a repeated heading as large as the text is no header
     */
    private function countRepeatingRowsFromTheEdge(array $rowsFromTheEdge, FrameEdge $edge, float $maxGap): int
    {
        $count = 0;

        while (isset($rowsFromTheEdge[$count]) && $this->repeatedRowPositions->isRepeating($rowsFromTheEdge[$count])
            && ($count === 0 || $this->gapBetween($rowsFromTheEdge[$count - 1], $rowsFromTheEdge[$count], $edge) <= $maxGap)) {
            ++$count;
        }

        if ($count === 0 || !isset($rowsFromTheEdge[$count])) {
            return 0;
        }

        $isSeparated = $this->gapBetween($rowsFromTheEdge[$count - 1], $rowsFromTheEdge[$count], $edge) > $maxGap
            || RowMeasure::largestFontSizeOf($rowsFromTheEdge[$count - 1]) < RowMeasure::largestFontSizeOf($rowsFromTheEdge[$count]);

        return $isSeparated && $count <= RunningRows::MAX_ROWS ? $count : 0;
    }

    /**
     * A running header set smaller than the body text, 40 pixels above the text, is no text; a heading set larger is.
     *
     * @param list<non-empty-list<TextFragment>> $rows
     *
     * @return list<non-empty-list<TextFragment>> the rows without the small rows at the top that do not follow closely
     */
    private function cutSmallRowsFarAboveTheFirstBodyRow(array $rows, BodyTextStyle $bodyStyle, float $bodyLineHeight): array
    {
        $maxGap = self::MAX_GAP_TO_THE_BODY_ROW_AT_THE_EDGE_IN_LINE_HEIGHTS * $bodyLineHeight;
        $firstIndex = 0;

        // A large numeral beside small rows lets them overlap: a small row that overlaps the next one is cut with the gap behind it.
        for ($index = 0; isset($rows[$index + 1]) && $this->isSetSmallerThanTheBodyIgnoringBareNumbers($rows[$index], $bodyStyle); ++$index) {
            $gap = RowMeasure::topOf($rows[$index + 1]) - RowMeasure::bottomOf($rows[$index]);

            if ($gap > $maxGap) {
                $firstIndex = $index + 1;
            } elseif ($gap > 0.0) {
                break;
            }
        }

        return array_slice($rows, $firstIndex);
    }

    /**
     * @param non-empty-list<TextFragment> $row
     */
    private function isSetSmallerThanTheBodyIgnoringBareNumbers(array $row, BodyTextStyle $bodyStyle): bool
    {
        $words = $this->withoutBareNumbers($row);

        return $words === [] || (int) round(RowMeasure::largestFontSizeOf($words)) < $bodyStyle->fontSizeInPixels;
    }

    /**
     * Bare numbers (a page number set in a large size) do not decide how large a row is set.
     *
     * @param non-empty-list<TextFragment> $row
     *
     * @return list<TextFragment>
     */
    private function withoutBareNumbers(array $row): array
    {
        return array_values(array_filter($row, static fn(TextFragment $fragment): bool => preg_match(sprintf('/^\\s*\\d{1,%d}\\s*$/', self::MAX_DIGITS_OF_A_BARE_NUMBER), $fragment->text) !== 1));
    }

    /**
     * @param list<non-empty-list<TextFragment>> $rows
     *
     * @return list<non-empty-list<TextFragment>> the rows up to the last body row and the rows that follow it closely
     */
    private function cutRowsFarBelowTheLastBodyRow(array $rows, BodyTextStyle $bodyStyle, float $bodyLineHeight): array
    {
        $lastBodyRowIndex = 0;

        foreach ($rows as $index => $row) {
            if (RowMeasure::isMostlySetIn($row, $bodyStyle)) {
                $lastBodyRowIndex = $index;
            }
        }

        $lastIndex = $lastBodyRowIndex;
        $maxGap = self::MAX_GAP_TO_THE_BODY_ROW_AT_THE_EDGE_IN_LINE_HEIGHTS * $bodyLineHeight;

        while (isset($rows[$lastIndex + 1]) && RowMeasure::topOf($rows[$lastIndex + 1]) - RowMeasure::bottomOf($rows[$lastIndex]) <= $maxGap) {
            ++$lastIndex;
        }

        if (count($rows) - $lastIndex - 1 >= self::MIN_ROWS_OF_A_BLOCK_AT_THE_EDGE_THAT_IS_TEXT) {
            return $rows;
        }

        return array_slice($rows, 0, $lastIndex + 1);
    }

    /**
     * @param list<non-empty-list<TextFragment>> $rows
     *
     * @return list<list<non-empty-list<TextFragment>>> the rows cut into runs wherever the gap between two rows exceeds the limit
     */
    private function splitIntoRuns(array $rows, BodyTextStyle $bodyStyle, float $maxGapInPixels): array
    {
        $runs = [];
        $previousRow = null;

        foreach ($rows as $row) {
            if ($previousRow === null || RowMeasure::topOf($row) - RowMeasure::bottomOf($previousRow) > $this->maxGapAfter($previousRow, $bodyStyle, $maxGapInPixels)) {
                $runs[] = [];
            }

            $runs[array_key_last($runs)][] = $row;
            $previousRow = $row;
        }

        return $runs;
    }

    /**
     * @param non-empty-list<TextFragment> $previousRow
     */
    private function maxGapAfter(array $previousRow, BodyTextStyle $bodyStyle, float $maxGapInPixels): float
    {
        $isHeading = RowMeasure::largestFontSizeOf($previousRow) >= $bodyStyle->headingSizeInPixels();

        return $isHeading ? self::GAP_AFTER_A_HEADING_FACTOR * $maxGapInPixels : $maxGapInPixels;
    }

    /**
     * @param list<non-empty-list<TextFragment>> $rows
     */
    private function countBodyRowsOf(array $rows, BodyTextStyle $bodyStyle): int
    {
        return count(array_filter($rows, static fn(array $row): bool => RowMeasure::isMostlySetIn($row, $bodyStyle)));
    }

    /**
     * @param list<non-empty-list<TextFragment>> $rows
     *
     * @return ?float the median height of the body rows; null if the page has no body row
     */
    private function measureBodyLineHeight(array $rows, BodyTextStyle $bodyStyle): ?float
    {
        $heights = [];

        foreach ($rows as $row) {
            if (RowMeasure::isMostlySetIn($row, $bodyStyle)) {
                $heights[] = RowMeasure::bottomOf($row) - RowMeasure::topOf($row);
            }
        }

        return $heights === [] ? null : Median::of($heights);
    }
}
