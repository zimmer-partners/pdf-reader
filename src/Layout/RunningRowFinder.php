<?php

declare(strict_types=1);

namespace PdfReader\Layout;

/**
 * Finds the running lines of the pages of a document (headers, footers, page numbers): the rows at the edges of a page that run by
 * the identity of their text (`RunningRows`), and a page number (a form of the conventions) in the outermost row: when its text runs
 * on enough pages, or when it is set apart from the text behind it.
 *
 * A page number that stands behind a label (the "403" above the label "Anhang" of bl-afp) is a running line only if it belongs to the
 * sequence of the pages of the document: the printed number minus the page index is the offset of at least
 * `MIN_PAGES_OF_A_SEQUENCE` such numbers (an axis value "700" at the foot of a chart is not).
 *
 * @internal Helper of the text frame analysis, not part of the public API.
 */
final readonly class RunningRowFinder
{
    /** A number behind a label is a page number when this many of them of the document have the same offset from the page index. */
    private const MIN_PAGES_OF_A_SEQUENCE = 3;

    private RunningRows $runningRows;

    /** @var array<int, true> the offsets (printed number minus page index) that at least `MIN_PAGES_OF_A_SEQUENCE` numbers behind a label have */
    private array $offsetsOfTheSequence;

    /**
     * @param list<list<non-empty-list<TextFragment>>> $rowsOfPage the rows of every page from top to bottom
     */
    public function __construct(
        array $rowsOfPage,
        private ?BodyTextStyle $documentStyle,
        private PageNumberForm $pageNumberForm,
    ) {
        $this->runningRows = RunningRows::ofPages($rowsOfPage, $this->isPageNumberAtTheEdge(...));
        $this->offsetsOfTheSequence = $this->findOffsetsOfLabelledPageNumbers($rowsOfPage);
    }

    /**
     * @param list<non-empty-list<TextFragment>> $rows the rows of the page from top to bottom
     *
     * @return list<RunningRowMark>
     */
    public function findOnPage(array $rows, int $pageIndex): array
    {
        if (count($rows) < 2) {
            return [];
        }

        return [
            ...$this->findMarksAtTheEdge($rows, FrameEdge::Top, $pageIndex),
            ...$this->findMarksAtTheEdge($rows, FrameEdge::Bottom, $pageIndex),
        ];
    }

    /**
     * @param list<non-empty-list<TextFragment>> $rows
     * @param list<RunningRowMark> $marks
     *
     * @return list<non-empty-list<TextFragment>> the rows that no mark covers
     */
    public static function cutMarkedRows(array $rows, array $marks): array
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
     * @param list<non-empty-list<TextFragment>> $rows the rows of the page from top to bottom
     *
     * @return list<RunningRowMark> the running rows of the chain from the edge, and a page number near the edge that is not part of it
     */
    private function findMarksAtTheEdge(array $rows, FrameEdge $edge, int $pageIndex): array
    {
        $rowsFromTheEdge = self::fromTheEdge($rows, $edge);
        $runningRowCount = $this->countRunningRowsAt($rows, $edge);
        $marks = array_map(
            fn(array $row): RunningRowMark => $this->markOf($row, $edge, $this->pageNumberForm->isPageNumberRow($row)),
            array_slice($rowsFromTheEdge, 0, $runningRowCount),
        );
        $pageNumber = $this->findPageNumberNearTheEdge($rowsFromTheEdge, $runningRowCount, $edge, $pageIndex);

        return $pageNumber === null ? $marks : [...$marks, $this->markOf($pageNumber, $edge, true)];
    }

    /**
     * @param non-empty-list<TextFragment> $row
     */
    private function markOf(array $row, FrameEdge $edge, bool $isPageNumber): RunningRowMark
    {
        return new RunningRowMark(RowMeasure::topOf($row), RowMeasure::bottomOf($row), $edge, $isPageNumber);
    }

    /**
     * @param list<non-empty-list<TextFragment>> $rows the rows of the page from top to bottom
     *
     * @return int how many of the rows that `RunningRows` counts are rows of running text (with enough letters, no page form); the chain ends at the first that is not
     */
    private function countRunningRowsAt(array $rows, FrameEdge $edge): int
    {
        $rowsFromTheEdge = self::fromTheEdge($rows, $edge);
        $countedRows = $edge === FrameEdge::Top ? $this->runningRows->countRunningRowsAtTop($rows) : $this->runningRows->countRunningRowsAtBottom($rows);
        $count = 0;

        while ($count < $countedRows && (RowMeasure::hasLettersOfRunningText($rowsFromTheEdge[$count]) || $this->pageNumberForm->isPageNumberRow($rowsFromTheEdge[$count]))) {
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
        if (!$this->pageNumberForm->isPageNumberRow($row)) {
            return false;
        }

        return $edge === FrameEdge::Top || !RowMeasure::continuesTheLineAbove($row, $rowBehind, RowMeasure::bottomOf($rowBehind) - RowMeasure::topOf($rowBehind));
    }

    /**
     * A page number that is not part of a running chain: the outermost row (when its text runs on enough pages or it is set apart from
     * the text behind it), or a page number behind a label that belongs to the sequence of the pages.
     *
     * @param list<non-empty-list<TextFragment>> $rowsFromTheEdge
     *
     * @return ?non-empty-list<TextFragment>
     */
    private function findPageNumberNearTheEdge(array $rowsFromTheEdge, int $runningRowCount, FrameEdge $edge, int $pageIndex): ?array
    {
        if ($runningRowCount > 0 && array_any(array_slice($rowsFromTheEdge, 0, $runningRowCount), $this->pageNumberForm->isPageNumberRow(...))) {
            return null;
        }

        for ($place = $runningRowCount; $place < RunningRows::MAX_ROWS && isset($rowsFromTheEdge[$place + 1]); ++$place) {
            $row = $rowsFromTheEdge[$place];

            if ($this->isPageNumberAtTheEdge($row, $rowsFromTheEdge[$place + 1], $edge) && $this->isNumberOfTheSequenceOrSetApart($rowsFromTheEdge, $place, $edge, $pageIndex)) {
                return $row;
            }
        }

        return null;
    }

    /**
     * @param list<non-empty-list<TextFragment>> $rowsFromTheEdge
     */
    private function isNumberOfTheSequenceOrSetApart(array $rowsFromTheEdge, int $place, FrameEdge $edge, int $pageIndex): bool
    {
        $row = $rowsFromTheEdge[$place];

        if ($place === 0) {
            $outermostRowRepeats = $edge === FrameEdge::Top ? $this->runningRows->isRepeatingFirstRow($row) : $this->runningRows->isRepeatingLastRow($row);

            return $outermostRowRepeats || RunningRows::isSetApart($row, $rowsFromTheEdge[1]);
        }

        return $this->isSetLikeAPageNumber($row) && isset($this->offsetsOfTheSequence[$this->offsetOfPageNumber($row, $pageIndex)]);
    }

    /**
     * @param list<list<non-empty-list<TextFragment>>> $rowsOfPage
     *
     * @return array<int, true> the offsets (printed number minus page index) that at least `MIN_PAGES_OF_A_SEQUENCE` numbers behind a label have
     */
    private function findOffsetsOfLabelledPageNumbers(array $rowsOfPage): array
    {
        $countOfOffset = [];

        foreach ($rowsOfPage as $pageIndex => $rows) {
            if (count($rows) < 2) {
                continue;
            }

            $candidates = [
                $this->findPageFormBehindALabel($rows, FrameEdge::Top),
                $this->findPageFormBehindALabel($rows, FrameEdge::Bottom),
            ];

            foreach (array_filter($candidates) as $candidate) {
                $offset = $this->offsetOfPageNumber($candidate, $pageIndex);
                $countOfOffset[$offset] = ($countOfOffset[$offset] ?? 0) + 1;
            }
        }

        return array_map(static fn(): bool => true, array_filter($countOfOffset, static fn(int $count): bool => $count >= self::MIN_PAGES_OF_A_SEQUENCE));
    }

    /**
     * @param list<non-empty-list<TextFragment>> $rows the rows of the page from top to bottom
     *
     * @return ?non-empty-list<TextFragment> the first page form behind the outermost rows that is set like a page number
     */
    private function findPageFormBehindALabel(array $rows, FrameEdge $edge): ?array
    {
        $rowsFromTheEdge = self::fromTheEdge($rows, $edge);

        for ($place = max(1, $this->countRunningRowsAt($rows, $edge)); $place < RunningRows::MAX_ROWS && isset($rowsFromTheEdge[$place + 1]); ++$place) {
            $row = $rowsFromTheEdge[$place];

            if ($this->isPageNumberAtTheEdge($row, $rowsFromTheEdge[$place + 1], $edge) && $this->isSetLikeAPageNumber($row)) {
                return $row;
            }
        }

        return null;
    }

    /**
     * A chapter numeral of 275 px is no page number: a page number is not set larger than a heading.
     *
     * @param non-empty-list<TextFragment> $row
     */
    private function isSetLikeAPageNumber(array $row): bool
    {
        return $this->documentStyle === null || RowMeasure::largestFontSizeOf($row) <= $this->documentStyle->headingSizeInPixels();
    }

    /**
     * @param non-empty-list<TextFragment> $row a row that is a page number
     */
    private function offsetOfPageNumber(array $row, int $pageIndex): int
    {
        return ($this->pageNumberForm->read(RowMeasure::textOf($row))['number'] ?? 0) - $pageIndex;
    }

    /**
     * @param list<non-empty-list<TextFragment>> $rows the rows of the page from top to bottom
     *
     * @return list<non-empty-list<TextFragment>>
     */
    private static function fromTheEdge(array $rows, FrameEdge $edge): array
    {
        return $edge === FrameEdge::Top ? $rows : array_reverse($rows);
    }
}
