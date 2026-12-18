<?php

declare(strict_types=1);

namespace PdfReader\Layout;

/**
 * Finds the running lines of a document by the identity of their text: the rows at the top or at the bottom of a page whose text
 * (digits ignored, case ignored) stands at the same place counted from the edge (the first row, the second, the third) on enough
 * pages, up to a row that is set apart from the text behind it. A running line is page furniture wherever it stands and however it
 * is set: a letterhead that stands lower on the first page than on the others, a header set like the text, a header of two lines.
 *
 * The chain of repeating rows from the edge ends at the last row that is set apart from the row behind it (a gap, or a smaller
 * font): a table head that repeats under a header is no part of the header (23.5237.03: the header of 14 px, the column heads of
 * 17 px), a heading that is followed closely by text of its size is no header at all (the table title of zh budget p4 to p11).
 *
 * @internal Helper of the text frame analysis, not part of the public API.
 */
final readonly class RunningRows
{
    /** A text counts as running when it stands at the same edge place of at least this many pages (the same limit as `RepeatedLines`). */
    public const MIN_PAGES = 3;

    /** and of at least this share of all pages, because a document merged from several PDFs carries the header of its first part only (the same limit as `RepeatedLines`). */
    public const MIN_SHARE_OF_PAGES = 0.25;

    /** A running header or footer has at most this many rows ("Grosser Rat" and the name of the commission, or a title and a number); more is text that stands at the same place on many pages (a form). */
    public const MAX_ROWS = 3;

    /** A repeating text is running when it belongs to the chain of running rows (it stands apart from the text behind it) on at least this share of its pages. */
    private const MIN_SHARE_OF_PAGES_WHERE_APART_FROM_THE_TEXT = 0.5;

    /**
     * A running line at the edge of a page is set apart from the text behind it when the gap is larger than this many of its own heights
     * (a letterhead 110 pixels above the address), or when it is set smaller (a header of 14 pixels above a table head of 17).
     */
    private const MAX_GAP_TO_THE_EDGE_ROW_IN_OWN_HEIGHTS = 1.5;

    /**
     * @param array<string, true> $runningTopKeys the keys of the rows at the top that run
     * @param array<string, true> $runningBottomKeys the keys of the rows at the bottom that run
     * @param array<string, true> $repeatingFirstKeys the keys of the first rows that stand on enough pages
     * @param array<string, true> $repeatingLastKeys the keys of the last rows that stand on enough pages
     * @param \Closure(non-empty-list<TextFragment>, non-empty-list<TextFragment>, FrameEdge): bool $isPageNumber
     */
    private function __construct(
        private array $runningTopKeys,
        private array $runningBottomKeys,
        private array $repeatingFirstKeys,
        private array $repeatingLastKeys,
        private \Closure $isPageNumber,
    ) {}

    /**
     * @param list<list<non-empty-list<TextFragment>>> $rowsOfPage the rows of every page from top to bottom
     * @param \Closure(non-empty-list<TextFragment>, non-empty-list<TextFragment>, FrameEdge): bool $isPageNumber whether the row (the row behind it, towards the text) is a page number at this edge: a page number is part of a chain of running rows when it is the outermost row or follows a running text row, whatever its gap to the text (a footer "403" above the label "Anhang"); a number behind a page number is no page number (the chapter numeral under the page number of a chapter opener)
     */
    public static function ofPages(array $rowsOfPage, \Closure $isPageNumber): self
    {
        $minimumPages = max(self::MIN_PAGES, (int) ceil(self::MIN_SHARE_OF_PAGES * count($rowsOfPage)));
        $top = self::measureEdge($rowsOfPage, FrameEdge::Top, $minimumPages, $isPageNumber);
        $bottom = self::measureEdge($rowsOfPage, FrameEdge::Bottom, $minimumPages, $isPageNumber);

        return new self($top['running'], $bottom['running'], $top['repeating'], $bottom['repeating'], $isPageNumber);
    }

    /**
     * How many rows from the top of the page are running lines.
     *
     * @param list<non-empty-list<TextFragment>> $rows the rows of the page from top to bottom
     */
    public function countRunningRowsAtTop(array $rows): int
    {
        return $this->countRunningRows($rows, $this->runningTopKeys, FrameEdge::Top);
    }

    /**
     * @param list<non-empty-list<TextFragment>> $rows the rows of the page from top to bottom
     */
    public function countRunningRowsAtBottom(array $rows): int
    {
        return $this->countRunningRows(array_reverse($rows), $this->runningBottomKeys, FrameEdge::Bottom);
    }

    /**
     * Whether the text of the row is the text of the first row of enough pages, however it stands to the text behind it.
     *
     * @param non-empty-list<TextFragment> $row the first row of a page
     */
    public function isRepeatingFirstRow(array $row): bool
    {
        return isset($this->repeatingFirstKeys[self::keyOfRow($row)]);
    }

    /**
     * @param non-empty-list<TextFragment> $row the last row of a page
     */
    public function isRepeatingLastRow(array $row): bool
    {
        return isset($this->repeatingLastKeys[self::keyOfRow($row)]);
    }

    /**
     * A row is set apart from the row behind it when a gap of more than one and a half of its own heights separates them or when it
     * is set smaller.
     *
     * @param non-empty-list<TextFragment> $edgeRow
     * @param non-empty-list<TextFragment> $rowBehind the row behind the edge row, towards the text
     */
    public static function isSetApart(array $edgeRow, array $rowBehind): bool
    {
        $height = RowMeasure::bottomOf($edgeRow) - RowMeasure::topOf($edgeRow);
        $gap = RowMeasure::topOf($rowBehind) >= RowMeasure::bottomOf($edgeRow)
            ? RowMeasure::topOf($rowBehind) - RowMeasure::bottomOf($edgeRow)
            : RowMeasure::topOf($edgeRow) - RowMeasure::bottomOf($rowBehind);

        return $gap > self::MAX_GAP_TO_THE_EDGE_ROW_IN_OWN_HEIGHTS * $height
            || RowMeasure::largestFontSizeOf($edgeRow) < RowMeasure::largestFontSizeOf($rowBehind);
    }

    /**
     * Lines that differ only in digits and case have the same key; a line drawn twice side by side ("Budgetentwurf 2027Budgetentwurf
     * 2027", the two layers of a heading) has the key of one copy; the page numbers at the start and the end ("44 Finanzen ... 45" on a spread, "44 Finanzen" on a single page) are no part of the key.
     */
    public static function keyOfText(string $text): string
    {
        $key = RowMeasure::keyOfText($text);
        // Applied twice, because each step uncovers the other: "0 title0 title 0" (a spread) has no second copy before its numbers at the
        // ends are gone, and "0 title 0" (the same line drawn twice, `bvb` p26 and p27) has no number at its end before the copy is gone.
        $key = self::withoutNumbersAtTheEnds(self::withoutSecondCopy($key));

        return self::withoutNumbersAtTheEnds(self::withoutSecondCopy($key));
    }

    private static function withoutSecondCopy(string $key): string
    {
        return preg_match('/^(.{2,}?)\s?\1$/us', $key, $match) === 1 ? $match[1] : $key;
    }

    private static function withoutNumbersAtTheEnds(string $key): string
    {
        $stripped = trim((string) preg_replace('/^0\s*|\s*0$/u', '', $key));

        return preg_match('/\p{L}/u', $stripped) === 1 ? $stripped : $key;
    }

    /**
     * @param list<non-empty-list<TextFragment>> $rowsFromTheEdge
     * @param array<string, true> $runningKeys
     */
    private function countRunningRows(array $rowsFromTheEdge, array $runningKeys, FrameEdge $edge): int
    {
        return new RunningRowChain($runningKeys, $this->isPageNumber, $edge)->countRunningRows($rowsFromTheEdge);
    }

    /**
     * @param list<list<non-empty-list<TextFragment>>> $rowsFromTheEdgeOfPage
     *
     * @return array<string, true>
     */
    private static function collectKeysOfFirstRowsOnEnoughPages(array $rowsFromTheEdgeOfPage, int $minimumPages): array
    {
        $countOfKey = [];

        foreach ($rowsFromTheEdgeOfPage as $rows) {
            if (isset($rows[0])) {
                $key = self::keyOfRow($rows[0]);
                $countOfKey[$key] = ($countOfKey[$key] ?? 0) + 1;
            }
        }

        return array_map(static fn(): bool => true, array_filter($countOfKey, static fn(int $count): bool => $count >= $minimumPages));
    }

    /**
     * The keys of the first rows from the edge (as many as a running header or footer may have, each with a row behind it) and the
     * pages they stand on. A page counts once for a key, wherever in this range it stands: a header drawn twice (two layers of the
     * same page) stands in two places.
     *
     * @param list<list<non-empty-list<TextFragment>>> $rowsFromTheEdgeOfPage
     *
     * @return array<string, array<int, true>>
     */
    private static function collectPagesOfKeyAtTheEdge(array $rowsFromTheEdgeOfPage): array
    {
        $pagesOfKey = [];

        foreach ($rowsFromTheEdgeOfPage as $pageIndex => $rows) {
            for ($place = 0; $place < self::MAX_ROWS && isset($rows[$place + 1]); ++$place) {
                $pagesOfKey[self::keyOfRow($rows[$place])][$pageIndex] = true;
            }
        }

        return $pagesOfKey;
    }

    /**
     * The keys of the first rows from the edge that run, and the keys of the first rows that stand on enough pages.
     *
     * @param list<list<non-empty-list<TextFragment>>> $rowsOfPage
     * @param \Closure(non-empty-list<TextFragment>, non-empty-list<TextFragment>, FrameEdge): bool $isPageNumber
     *
     * @return array{running: array<string, true>, repeating: array<string, true>}
     */
    private static function measureEdge(array $rowsOfPage, FrameEdge $edge, int $minimumPages, \Closure $isPageNumber): array
    {
        $rowsFromTheEdgeOfPage = array_map(static fn(array $rows): array => $edge === FrameEdge::Top ? $rows : array_reverse($rows), $rowsOfPage);
        $repeatingKeys = array_filter(
            self::collectPagesOfKeyAtTheEdge($rowsFromTheEdgeOfPage),
            static fn(array $pages): bool => count($pages) >= $minimumPages,
        );
        $apartPagesOfKey = self::collectPagesWhereTheKeyIsInTheChain($rowsFromTheEdgeOfPage, new RunningRowChain($repeatingKeys, $isPageNumber, $edge));
        $running = [];

        foreach ($repeatingKeys as $key => $pages) {
            if (count($apartPagesOfKey[$key] ?? []) >= self::MIN_SHARE_OF_PAGES_WHERE_APART_FROM_THE_TEXT * count($pages)) {
                $running[$key] = true;
            }
        }

        return ['running' => $running, 'repeating' => self::collectKeysOfFirstRowsOnEnoughPages($rowsFromTheEdgeOfPage, $minimumPages)];
    }

    /**
     * @param list<list<non-empty-list<TextFragment>>> $rowsFromTheEdgeOfPage
     *
     * @return array<string, array<int, true>> by key, the pages where it belongs to the chain
     */
    private static function collectPagesWhereTheKeyIsInTheChain(array $rowsFromTheEdgeOfPage, RunningRowChain $chain): array
    {
        $apartPagesOfKey = [];

        foreach ($rowsFromTheEdgeOfPage as $pageIndex => $rows) {
            foreach ($chain->keysOfTextRowsSetApart($rows) as $key) {
                $apartPagesOfKey[$key][$pageIndex] = true;
            }
        }

        return $apartPagesOfKey;
    }

    /**
     * @param non-empty-list<TextFragment> $row
     */
    public static function keyOfRow(array $row): string
    {
        return self::keyOfText(RowMeasure::textOf($row));
    }
}
