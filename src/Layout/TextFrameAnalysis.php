<?php

declare(strict_types=1);

namespace PdfReader\Layout;

use PdfReader\Profile\Conventions;

/**
 * Measures where the text of a document stands on its pages: the top and the bottom edge (and the lateral edges) of the text,
 * separately for left-hand and right-hand pages.
 *
 * Everything above the top edge is a header, everything below the bottom edge is a footer, whatever its distance from the edge.
 * The frame of a page is the envelope of the frame of the document and the frame measured on the page: a page may widen the
 * frame of the document, never cut it, so that a heading above the text, a last line a little lower than usual or a closing
 * section of a heading and two lines stay inside. The pages are grouped by their height (a page belongs to the group of the first page
 * whose height it equals within 2 %); every group with at least three measured pages of a parity has a document frame of its own
 * (a landscape page among portrait pages is measured against the other landscape pages). A page in a group with fewer measured pages
 * takes only its own measure, or no frame.
 *
 * Running lines (headers, footers, page numbers) are found first, by the identity of their text (`RunningRows`), and cut from the
 * rows before the frame is measured: they never count as text of the frame, never start a heading run and never widen the frame of the
 * document. They are page furniture on pages without a frame too.
 *
 * Two cutters take rows out before the frame is measured, and both are needed: `cutRunningRows` removes what `RunningRows` found by the
 * identity of the text (a row at the first or last places of a quarter of the pages); `cutRunningHeaderAndFooter` removes rows by the
 * position (a row that stands at the same height on at least three pages, `RepeatedRowPositions`), which also finds a header of a part
 * of the document or of a few pages, and a header whose text changes beyond its digits. The first one is the rule, the second one catches
 * what the identity does not reach.
 *
 * The thresholds were tuned against the reference of frames (`tests/Corpus/frames.tsv`) and the 166 documents of bs-docs; every
 * constant names the page that justified it. The value of a constant is tuned on that real page; a test pins the rule, not the value.
 *
 * @internal Helper of the layout reader, not part of the public API.
 */
final class TextFrameAnalysis
{
    /**
     * Two rows belong to one run of text when the gap between them is at most this many body line heights. A paragraph gap
     * is about one line and the gap before a heading about two, so a run reaches over headings; a header that stands
     * further away is not part of the text (bs-fkom budget p8: the table stands 70 pixels below the running header).
     */
    private const MAX_GAP_BETWEEN_RUNS_IN_LINE_HEIGHTS = 3.0;

    /** A row is a heading (or a title) when its font is at least this many times as large as the body font (bvb p5: 36 pixels against 14). */
    private const HEADING_SIZE_FACTOR = 1.25;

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

    /** The document has a frame only if at least this many pages (of one parity, else of all) have enough body text (a letter of two pages has none). */
    private const MIN_PAGES_FOR_DOCUMENT_FRAME = 3;

    /**
     * A page counts as a full page for the frame of the document if its text is at least this share as high as the highest
     * page text (the last page of a letter or a signature page is shorter; 26.1078.02 and 26.0555.01 p8 of bs-docs).
     */
    private const FULL_PAGE_SHARE = 0.8;

    /** A page belongs to the group of pages of one height if its height differs by at most this share from the first page of the group. */
    private const PAGE_HEIGHT_TOLERANCE_SHARE = 0.02;

    /** A number behind a label is a page number when this many of them of the document have the same offset from the page index. */
    private const MIN_PAGES_OF_A_SEQUENCE = 3;

    private readonly PageNumberForm $pageNumberForm;

    public function __construct(Conventions $conventions = new Conventions())
    {
        $this->pageNumberForm = new PageNumberForm($conventions);
    }

    /**
     * @param list<PageFragments> $pages
     */
    public function analyse(array $pages): TextFrames
    {
        $rowsOfPage = array_map(static fn(PageFragments $page): array => FragmentRows::of($page->fragments), $pages);
        $repeatedRowPositions = RepeatedRowPositions::ofPages($rowsOfPage);
        $footnoteRowFinder = new FootnoteRowFinder($repeatedRowPositions, $this->pageNumberForm);
        $runningRows = RunningRows::ofPages($rowsOfPage, $this->isPageNumberAtTheEdge(...));

        $documentStyle = BodyTextStyle::ofPages($pages);
        $offsetsOfTheSequence = $this->findOffsetsOfLabelledPageNumbers($rowsOfPage, $runningRows, $documentStyle);
        $runningRowsOfPage = [];
        $measuredFrameOfPage = [];

        foreach ($pages as $pageIndex => $page) {
            $runningRowsOfPage[] = $this->findRunningRows($rowsOfPage[$pageIndex], $runningRows, $documentStyle, $pageIndex, $offsetsOfTheSequence);
            $measuredFrameOfPage[] = $this->measureFrameOfPage($page, $this->cutRunningRows($rowsOfPage[$pageIndex], $runningRowsOfPage[$pageIndex]), $footnoteRowFinder, $repeatedRowPositions, $documentStyle);
        }

        $groupOfPage = $this->groupPagesByHeight($pages);
        $documentFrameOfGroup = $this->measureDocumentFrameOfEachGroup($measuredFrameOfPage, $groupOfPage);
        $appliedFrameOfPage = [];

        foreach (array_keys($pages) as $pageIndex) {
            $appliedFrameOfPage[] = $this->decideFrameOfPage(
                $measuredFrameOfPage[$pageIndex],
                $documentFrameOfGroup[$groupOfPage[$pageIndex]][$pageIndex % 2] ?? null,
            );
        }

        return TextFrames::ofPages($appliedFrameOfPage, $measuredFrameOfPage, $runningRowsOfPage);
    }

    /**
     * The rows at the edges of a page that are running lines: the rows of the running chain from the edge (`RunningRows`, text rows with
     * enough letters), and a page number (a form of the conventions) in the outermost row: when its text runs on enough pages, or when
     * it is set apart from the text behind it.
     *
     * @param list<non-empty-list<TextFragment>> $rows the rows of the page from top to bottom
     * @param array<int, true> $offsetsOfTheSequence
     *
     * @return list<RunningRowMark>
     */
    private function findRunningRows(array $rows, RunningRows $runningRows, ?BodyTextStyle $documentStyle, int $pageIndex, array $offsetsOfTheSequence): array
    {
        if (count($rows) < 2) {
            return [];
        }

        $marks = [];
        $headerRowCount = $this->countRunningRowsOf($rows, $runningRows->countRunningRowsAtTop($rows));

        for ($index = 0; $index < $headerRowCount; ++$index) {
            $marks[] = new RunningRowMark(RowMeasure::topOf($rows[$index]), RowMeasure::bottomOf($rows[$index]), true, $this->isPageNumberRow($rows[$index]));
        }

        $reversedRows = array_reverse($rows);
        $footerRowCount = $this->countRunningRowsOf($reversedRows, $runningRows->countRunningRowsAtBottom($rows));

        for ($index = 0; $index < $footerRowCount; ++$index) {
            $marks[] = new RunningRowMark(RowMeasure::topOf($reversedRows[$index]), RowMeasure::bottomOf($reversedRows[$index]), false, $this->isPageNumberRow($reversedRows[$index]));
        }

        $pageNumberAtTheTop = $this->findPageNumberNearTheEdge($rows, $headerRowCount, $runningRows->isRepeatingFirstRow($rows[0]), FrameEdge::Top, $documentStyle, $pageIndex, $offsetsOfTheSequence);
        $pageNumberAtTheBottom = $this->findPageNumberNearTheEdge($reversedRows, $footerRowCount, $runningRows->isRepeatingLastRow($reversedRows[0]), FrameEdge::Bottom, $documentStyle, $pageIndex, $offsetsOfTheSequence);

        if ($pageNumberAtTheTop !== null) {
            $marks[] = new RunningRowMark(RowMeasure::topOf($pageNumberAtTheTop), RowMeasure::bottomOf($pageNumberAtTheTop), true, true);
        }

        if ($pageNumberAtTheBottom !== null) {
            $marks[] = new RunningRowMark(RowMeasure::topOf($pageNumberAtTheBottom), RowMeasure::bottomOf($pageNumberAtTheBottom), false, true);
        }

        return $marks;
    }

    /**
     * @param list<non-empty-list<TextFragment>> $rowsFromTheEdge
     *
     * @return int how many of the rows that `RunningRows` counts are rows of running text (with enough letters, no page form); the chain ends at the first that is not
     */
    private function countRunningRowsOf(array $rowsFromTheEdge, int $countedRows): int
    {
        $count = 0;

        while ($count < $countedRows && (RowMeasure::hasLettersOfRunningText($rowsFromTheEdge[$count]) || $this->isPageNumberRow($rowsFromTheEdge[$count]))) {
            ++$count;
        }

        return $count;
    }

    /**
     * @param non-empty-list<TextFragment> $row
     * @param non-empty-list<TextFragment> $rowBehind the row behind it, towards the text
     */
    private function isPageNumberAtTheEdge(array $row, array $rowBehind, FrameEdge $edge): bool
    {
        if (!$this->isPageNumberRow($row)) {
            return false;
        }

        return $edge === FrameEdge::Top || !RowMeasure::continuesTheLineAbove($row, $rowBehind, RowMeasure::bottomOf($rowBehind) - RowMeasure::topOf($rowBehind));
    }

    /**
     * A page number that is not part of a running chain: the outermost row (when its text runs on enough pages or it is set apart from
     * the text behind it), or a page form among the outermost rows behind a label (the "403" above the label "Anhang" of bl-afp), if
     * it is not set larger than a heading (a chapter numeral of 275 px is no page number).
     *
     * A number behind a label must also belong to the sequence of the pages: the printed number minus the page index is the offset of at
     * least `MIN_PAGES_OF_A_SEQUENCE` such numbers of the document (an axis value "700" at the foot of a chart is not).
     *
     * @param list<non-empty-list<TextFragment>> $rowsFromTheEdge
     * @param array<int, true> $offsetsOfTheSequence
     *
     * @return ?non-empty-list<TextFragment>
     */
    private function findPageNumberNearTheEdge(array $rowsFromTheEdge, int $runningRowCount, bool $outermostRowRepeats, FrameEdge $edge, ?BodyTextStyle $documentStyle, int $pageIndex, array $offsetsOfTheSequence): ?array
    {
        if ($runningRowCount > 0 && array_any(array_slice($rowsFromTheEdge, 0, $runningRowCount), fn(array $row): bool => $this->isPageNumberRow($row))) {
            return null;
        }

        for ($place = $runningRowCount; $place < RunningRows::MAX_ROWS && isset($rowsFromTheEdge[$place + 1]); ++$place) {
            $row = $rowsFromTheEdge[$place];
            $rowBehind = $rowsFromTheEdge[$place + 1];

            $continuesTheLineAbove = $edge === FrameEdge::Bottom && RowMeasure::continuesTheLineAbove($row, $rowBehind, RowMeasure::bottomOf($rowBehind) - RowMeasure::topOf($rowBehind));

            if (!$this->isPageNumberRow($row) || $continuesTheLineAbove) {
                continue;
            }

            if ($place === 0) {
                $isPageNumber = $outermostRowRepeats || RunningRows::isSetApart($row, $rowBehind);
            } else {
                $isSmallEnough = $documentStyle === null || RowMeasure::largestFontSizeOf($row) <= self::HEADING_SIZE_FACTOR * $documentStyle->fontSizeInPixels;
                $isPageNumber = $isSmallEnough && isset($offsetsOfTheSequence[$this->offsetOfPageNumber($row, $pageIndex)]);
            }

            if ($isPageNumber) {
                return $row;
            }
        }

        return null;
    }

    /**
     * @param list<list<non-empty-list<TextFragment>>> $rowsOfPage
     *
     * @return array<int, true> the offsets (printed number minus page index) that at least `MIN_PAGES_OF_A_SEQUENCE` numbers behind a label have
     */
    private function findOffsetsOfLabelledPageNumbers(array $rowsOfPage, RunningRows $runningRows, ?BodyTextStyle $documentStyle): array
    {
        $countOfOffset = [];

        foreach ($rowsOfPage as $pageIndex => $rows) {
            if (count($rows) < 2) {
                continue;
            }

            $reversedRows = array_reverse($rows);
            $candidates = [
                $this->findPageFormBehindALabel($rows, $this->countRunningRowsOf($rows, $runningRows->countRunningRowsAtTop($rows)), FrameEdge::Top, $documentStyle),
                $this->findPageFormBehindALabel($reversedRows, $this->countRunningRowsOf($reversedRows, $runningRows->countRunningRowsAtBottom($rows)), FrameEdge::Bottom, $documentStyle),
            ];

            foreach (array_filter($candidates) as $candidate) {
                $offset = $this->offsetOfPageNumber($candidate, $pageIndex);
                $countOfOffset[$offset] = ($countOfOffset[$offset] ?? 0) + 1;
            }
        }

        return array_map(static fn(): bool => true, array_filter($countOfOffset, static fn(int $count): bool => $count >= self::MIN_PAGES_OF_A_SEQUENCE));
    }

    /**
     * @param list<non-empty-list<TextFragment>> $rowsFromTheEdge
     *
     * @return ?non-empty-list<TextFragment> the first page form behind the outermost rows that is set like a page number
     */
    private function findPageFormBehindALabel(array $rowsFromTheEdge, int $runningRowCount, FrameEdge $edge, ?BodyTextStyle $documentStyle): ?array
    {
        for ($place = max(1, $runningRowCount); $place < RunningRows::MAX_ROWS && isset($rowsFromTheEdge[$place + 1]); ++$place) {
            $row = $rowsFromTheEdge[$place];
            $rowBehind = $rowsFromTheEdge[$place + 1];

            if (!$this->isPageNumberRow($row) || ($edge === FrameEdge::Bottom && RowMeasure::continuesTheLineAbove($row, $rowBehind, RowMeasure::bottomOf($rowBehind) - RowMeasure::topOf($rowBehind)))) {
                continue;
            }

            if ($documentStyle === null || RowMeasure::largestFontSizeOf($row) <= self::HEADING_SIZE_FACTOR * $documentStyle->fontSizeInPixels) {
                return $row;
            }
        }

        return null;
    }

    /**
     * @param non-empty-list<TextFragment> $row a row that is a page number
     */
    private function offsetOfPageNumber(array $row, int $pageIndex): int
    {
        return ($this->pageNumberForm->read(RowMeasure::textOf($row))['number'] ?? 0) - $pageIndex;
    }

    /**
     * @param non-empty-list<TextFragment> $row
     */
    private function isPageNumberRow(array $row): bool
    {
        return $this->pageNumberForm->read(RowMeasure::textOf($row)) !== null;
    }

    /**
     * @param list<non-empty-list<TextFragment>> $rows
     * @param list<RunningRowMark> $marks
     *
     * @return list<non-empty-list<TextFragment>>
     */
    private function cutRunningRows(array $rows, array $marks): array
    {
        $kept = [];

        foreach ($rows as $row) {
            $top = RowMeasure::topOf($row);
            $bottom = RowMeasure::bottomOf($row);

            if (!array_any($marks, static fn(RunningRowMark $mark): bool => $mark->top === $top && $mark->bottom === $bottom)) {
                $kept[] = $row;
            }
        }

        return $kept;
    }

    /**
     * A page of a group that has no document frame (fewer than three measured pages of its height) takes only its own measure.
     */
    private function decideFrameOfPage(?PageFrame $measuredFrame, ?PageFrame $documentFrame): ?PageFrame
    {
        if ($documentFrame === null) {
            return $measuredFrame;
        }

        return $measuredFrame === null ? $documentFrame : $this->buildEnvelope($documentFrame, $measuredFrame);
    }

    private function buildEnvelope(PageFrame $documentFrame, PageFrame $pageFrame): PageFrame
    {
        return new PageFrame(
            top: min($documentFrame->top, $pageFrame->top),
            bodyBottom: max($documentFrame->bodyBottom, $pageFrame->bodyBottom),
            textBottom: max($documentFrame->textBottom, $pageFrame->textBottom),
            left: min($documentFrame->left, $pageFrame->left),
            right: max($documentFrame->right, $pageFrame->right),
            bodyLineHeight: $pageFrame->bodyLineHeight,
        );
    }

    /**
     * @param list<non-empty-list<TextFragment>> $rows the rows of the page without its running lines
     *
     * @return ?PageFrame the frame measured on this page; null if the page has too little body text
     */
    private function measureFrameOfPage(PageFragments $page, array $rows, FootnoteRowFinder $footnoteRowFinder, RepeatedRowPositions $repeatedRowPositions, ?BodyTextStyle $documentStyle): ?PageFrame
    {
        $bodyStyle = BodyTextStyle::ofPage($page, $documentStyle);
        $bodyLineHeight = $bodyStyle === null ? null : $this->measureBodyLineHeight($rows, $bodyStyle);

        if ($bodyStyle === null || $bodyLineHeight === null) {
            return null;
        }

        $textRows = $this->findRowsOfTextArea($this->cutRunningHeaderAndFooter($rows, $repeatedRowPositions, $bodyLineHeight), $bodyStyle, $bodyLineHeight);

        if ($textRows === [] || $this->countBodyRowsOf($textRows, $bodyStyle) < self::MIN_BODY_ROWS) {
            return null;
        }

        $footnoteRows = $footnoteRowFinder->findRows($rows, $this->findLastBodyRow($textRows, $bodyStyle), $bodyStyle, $bodyLineHeight);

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

        return max(array_map(static fn(TextFragment $fragment): float => $fragment->fontSize, $words)) >= self::HEADING_SIZE_FACTOR * $bodyStyle->fontSizeInPixels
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
    private function cutRunningHeaderAndFooter(array $rows, RepeatedRowPositions $repeatedRowPositions, float $bodyLineHeight): array
    {
        $maxGap = self::MAX_GAP_TO_THE_BODY_ROW_AT_THE_EDGE_IN_LINE_HEIGHTS * $bodyLineHeight;
        $headerRowCount = $this->countRunningHeaderRows($rows, $repeatedRowPositions, $maxGap);
        $rowsWithoutHeader = array_slice($rows, $headerRowCount);
        $footerRowCount = $this->countRunningFooterRows($rowsWithoutHeader, $repeatedRowPositions, $maxGap);

        return array_slice($rowsWithoutHeader, 0, count($rowsWithoutHeader) - $footerRowCount);
    }

    /**
     * @param list<non-empty-list<TextFragment>> $rows the rows of the page from top to bottom
     *
     * @return int how many rows from the top are a running header
     */
    private function countRunningHeaderRows(array $rows, RepeatedRowPositions $repeatedRowPositions, float $maxGap): int
    {
        return $this->countRepeatingRowsFromTheEdge($rows, $repeatedRowPositions, $maxGap, $this->gapBelow(...));
    }

    /**
     * @param list<non-empty-list<TextFragment>> $rows the rows of the page from top to bottom
     *
     * @return int how many rows from the bottom are a running footer
     */
    private function countRunningFooterRows(array $rows, RepeatedRowPositions $repeatedRowPositions, float $maxGap): int
    {
        return $this->countRepeatingRowsFromTheEdge(array_reverse($rows), $repeatedRowPositions, $maxGap, $this->gapAbove(...));
    }

    /**
     * @param non-empty-list<TextFragment> $upperRow
     * @param non-empty-list<TextFragment> $lowerRow
     */
    private function gapBelow(array $upperRow, array $lowerRow): float
    {
        return RowMeasure::topOf($lowerRow) - RowMeasure::bottomOf($upperRow);
    }

    /**
     * @param non-empty-list<TextFragment> $lowerRow
     * @param non-empty-list<TextFragment> $upperRow
     */
    private function gapAbove(array $lowerRow, array $upperRow): float
    {
        return RowMeasure::topOf($lowerRow) - RowMeasure::bottomOf($upperRow);
    }

    /**
     * @param list<non-empty-list<TextFragment>> $rows the rows, read from the edge inwards
     * @param callable(non-empty-list<TextFragment>, non-empty-list<TextFragment>): float $gapBetween the gap between a row and the next one inwards
     *
     * @return int how many rows from the edge are a running header or footer: repeating rows that follow each other closely,
     *             with a gap of more than the limit behind them or set smaller than the row behind them (the header of the
     *             Basel-Stadt template stands one line above the table); a repeated heading as large as the text is no header
     */
    private function countRepeatingRowsFromTheEdge(array $rows, RepeatedRowPositions $repeatedRowPositions, float $maxGap, callable $gapBetween): int
    {
        $count = 0;

        while (isset($rows[$count]) && $repeatedRowPositions->isRepeating($rows[$count])
            && ($count === 0 || $gapBetween($rows[$count - 1], $rows[$count]) <= $maxGap)) {
            ++$count;
        }

        if ($count === 0 || !isset($rows[$count])) {
            return 0;
        }

        $isSeparated = $gapBetween($rows[$count - 1], $rows[$count]) > $maxGap
            || RowMeasure::largestFontSizeOf($rows[$count - 1]) < RowMeasure::largestFontSizeOf($rows[$count]);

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
        $isHeading = RowMeasure::largestFontSizeOf($previousRow) >= self::HEADING_SIZE_FACTOR * $bodyStyle->fontSizeInPixels;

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

        return $heights === [] ? null : $this->medianOf($heights);
    }

    /**
     * @param list<?PageFrame> $measuredFrameOfPage
     * @param list<int> $groupOfPage
     *
     * @return array<int, array{?PageFrame, ?PageFrame}> by group, the document frame of the even and of the odd page indexes
     */
    private function measureDocumentFrameOfEachGroup(array $measuredFrameOfPage, array $groupOfPage): array
    {
        $framesOfGroupAndParity = [];
        $allFramesOfGroup = [];

        foreach ($measuredFrameOfPage as $pageIndex => $frame) {
            if ($frame !== null) {
                $framesOfGroupAndParity[$groupOfPage[$pageIndex]][$pageIndex % 2][] = $frame;
                $allFramesOfGroup[$groupOfPage[$pageIndex]][] = $frame;
            }
        }

        $documentFrameOfGroup = [];

        foreach ($allFramesOfGroup as $group => $allFrames) {
            $documentFrameOfGroup[$group] = count($allFrames) < self::MIN_PAGES_FOR_DOCUMENT_FRAME
                ? [null, null]
                : [
                    $this->takeMedianFrame($this->chooseFramesOfDocumentFrame($framesOfGroupAndParity[$group][0] ?? [], $allFrames)),
                    $this->takeMedianFrame($this->chooseFramesOfDocumentFrame($framesOfGroupAndParity[$group][1] ?? [], $allFrames)),
                ];
        }

        return $documentFrameOfGroup;
    }

    /**
     * The full pages of the parity, if there are enough; else all pages of the parity (a letter of few pages: the first page with
     * its letterhead must not set the frame alone); else the full pages of all pages, else all.
     *
     * @param list<PageFrame> $framesOfParity
     * @param non-empty-list<PageFrame> $allFrames
     *
     * @return non-empty-list<PageFrame>
     */
    private function chooseFramesOfDocumentFrame(array $framesOfParity, array $allFrames): array
    {
        if (count($framesOfParity) >= self::MIN_PAGES_FOR_DOCUMENT_FRAME) {
            $fullFrames = $this->keepFullPages($framesOfParity);

            return count($fullFrames) >= self::MIN_PAGES_FOR_DOCUMENT_FRAME ? $fullFrames : $framesOfParity;
        }

        $fullFrames = $this->keepFullPages($allFrames);

        return count($fullFrames) >= self::MIN_PAGES_FOR_DOCUMENT_FRAME ? $fullFrames : $allFrames;
    }

    /**
     * The last page of a letter or a signature page ends high up and would pull the bottom edge of the document frame up.
     *
     * @param non-empty-list<PageFrame> $frames
     *
     * @return non-empty-list<PageFrame> the frames whose text is at least the full page share of the highest text high
     */
    private function keepFullPages(array $frames): array
    {
        $heights = array_map(static fn(PageFrame $frame): float => $frame->textBottom - $frame->top, $frames);
        $minHeight = self::FULL_PAGE_SHARE * max($heights);
        $fullFrames = array_values(array_filter($frames, static fn(PageFrame $frame): bool => $frame->textBottom - $frame->top >= $minHeight));

        return $fullFrames === [] ? $frames : $fullFrames;
    }

    /**
     * @param non-empty-list<PageFrame> $frames
     */
    private function takeMedianFrame(array $frames): PageFrame
    {
        return new PageFrame(
            top: $this->medianOf(array_map(static fn(PageFrame $frame): float => $frame->top, $frames)),
            bodyBottom: $this->medianOf(array_map(static fn(PageFrame $frame): float => $frame->bodyBottom, $frames)),
            textBottom: $this->medianOf(array_map(static fn(PageFrame $frame): float => $frame->textBottom, $frames)),
            left: $this->medianOf(array_map(static fn(PageFrame $frame): float => $frame->left, $frames)),
            right: $this->medianOf(array_map(static fn(PageFrame $frame): float => $frame->right, $frames)),
            bodyLineHeight: $this->medianOf(array_map(static fn(PageFrame $frame): float => $frame->bodyLineHeight, $frames)),
        );
    }

    /**
     * Pages of one height (within the tolerance) form a group: the A4 pages of one report differ by 1 pixel, a landscape page by
     * 30 %. Every group with enough pages gets a frame of its own.
     *
     * @param list<PageFragments> $pages
     *
     * @return list<int> the group of every page
     */
    private function groupPagesByHeight(array $pages): array
    {
        $heightOfGroup = [];
        $groupOfPage = [];

        foreach ($pages as $page) {
            $group = array_find_key($heightOfGroup, fn(float $height): bool => abs($page->height - $height) <= self::PAGE_HEIGHT_TOLERANCE_SHARE * $height);

            if ($group === null) {
                $group = count($heightOfGroup);
                $heightOfGroup[$group] = $page->height;
            }

            $groupOfPage[] = $group;
        }

        return $groupOfPage;
    }

    /**
     * @param non-empty-list<float> $numbers
     */
    private function medianOf(array $numbers): float
    {
        sort($numbers);
        $middle = intdiv(count($numbers), 2);

        return count($numbers) % 2 === 1 ? $numbers[$middle] : ($numbers[$middle - 1] + $numbers[$middle]) / 2;
    }
}
