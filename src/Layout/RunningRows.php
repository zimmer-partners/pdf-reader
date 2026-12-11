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
    private const MAX_ROWS = 3;

    /**
     * A running line at the edge of a page is set apart from the text behind it when the gap is larger than this many of its own heights
     * (a letterhead 110 pixels above the address), or when it is set smaller (a header of 14 pixels above a table head of 17).
     */
    private const MAX_GAP_TO_THE_EDGE_ROW_IN_OWN_HEIGHTS = 1.5;

    /**
     * @param array<int, array<string, true>> $runningKeysAtTop by the place counted from the top, the keys of running rows
     * @param array<int, array<string, true>> $runningKeysAtBottom by the place counted from the bottom
     * @param array<string, true> $repeatingFirstKeys the keys of the first rows that stand on enough pages
     * @param array<string, true> $repeatingLastKeys the keys of the last rows that stand on enough pages
     */
    private function __construct(
        private array $runningKeysAtTop,
        private array $runningKeysAtBottom,
        private array $repeatingFirstKeys,
        private array $repeatingLastKeys,
    ) {}

    /**
     * @param list<list<non-empty-list<TextFragment>>> $rowsOfPage the rows of every page from top to bottom
     */
    public static function ofPages(array $rowsOfPage): self
    {
        $minimumPages = max(self::MIN_PAGES, (int) ceil(self::MIN_SHARE_OF_PAGES * count($rowsOfPage)));
        $edgeRowsOfPage = array_map(static fn(array $rows): array => ['top' => $rows, 'bottom' => array_reverse($rows)], $rowsOfPage);
        $running = [];
        $repeating = [];

        foreach (['top', 'bottom'] as $edge) {
            $pagesOfKeyAtPlace = self::collectPagesOfKeyAtPlace($edgeRowsOfPage, $edge);
            $repeatingKeysAtPlace = array_map(static fn(array $pagesOfKey): array => array_map(static fn(array $pages): bool => count($pages) >= $minimumPages, $pagesOfKey), $pagesOfKeyAtPlace);
            $apartPagesOfKeyAtPlace = self::collectApartPagesOfKeyAtPlace($edgeRowsOfPage, $edge, $repeatingKeysAtPlace);

            $running[$edge] = [];
            foreach ($pagesOfKeyAtPlace as $place => $pagesOfKey) {
                foreach ($pagesOfKey as $key => $pages) {
                    if (count($pages) >= $minimumPages && 2 * count($apartPagesOfKeyAtPlace[$place][$key] ?? []) >= count($pages)) {
                        $running[$edge][$place][$key] = true;
                    }
                }
            }

            $repeating[$edge] = [];
            foreach ($pagesOfKeyAtPlace[0] ?? [] as $key => $pages) {
                if (count($pages) >= $minimumPages) {
                    $repeating[$edge][$key] = true;
                }
            }
        }

        return new self($running['top'], $running['bottom'], $repeating['top'], $repeating['bottom']);
    }

    /**
     * How many rows from the top of the page are running lines.
     *
     * @param list<non-empty-list<TextFragment>> $rows the rows of the page from top to bottom
     */
    public function countRunningRowsAtTop(array $rows): int
    {
        return $this->countRunningRows($rows, $this->runningKeysAtTop);
    }

    /**
     * @param list<non-empty-list<TextFragment>> $rows the rows of the page from top to bottom
     */
    public function countRunningRowsAtBottom(array $rows): int
    {
        return $this->countRunningRows(array_reverse($rows), $this->runningKeysAtBottom);
    }

    /**
     * Whether the text of the row is the text of the first row of enough pages, however it stands to the text behind it.
     *
     * @param non-empty-list<TextFragment> $row the first row of a page
     */
    public function isRepeatingFirstRow(array $row): bool
    {
        return isset($this->repeatingFirstKeys[self::keyOf($row)]);
    }

    /**
     * @param non-empty-list<TextFragment> $row the last row of a page
     */
    public function isRepeatingLastRow(array $row): bool
    {
        return isset($this->repeatingLastKeys[self::keyOf($row)]);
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
     * Lines that differ only in digits and case have the same key.
     */
    public static function keyOfText(string $text): string
    {
        return (string) preg_replace('/\d+/u', '0', mb_strtolower($text));
    }

    /**
     * @param list<non-empty-list<TextFragment>> $rowsFromTheEdge
     * @param array<int, array<string, true>> $runningKeysAtPlace
     */
    private function countRunningRows(array $rowsFromTheEdge, array $runningKeysAtPlace): int
    {
        $count = 0;

        while ($count < self::MAX_ROWS && isset($rowsFromTheEdge[$count + 1]) && isset($runningKeysAtPlace[$count][self::keyOf($rowsFromTheEdge[$count])])) {
            ++$count;
        }

        return $count;
    }

    /**
     * @param list<array{top: list<non-empty-list<TextFragment>>, bottom: list<non-empty-list<TextFragment>>}> $edgeRowsOfPage
     *
     * @return array<int, array<string, array<int, true>>> by the place counted from the edge and the key, the pages
     */
    private static function collectPagesOfKeyAtPlace(array $edgeRowsOfPage, string $edge): array
    {
        $pagesOfKeyAtPlace = [];

        foreach ($edgeRowsOfPage as $pageIndex => $edgeRows) {
            $rows = $edgeRows[$edge];

            for ($place = 0; $place < self::MAX_ROWS && isset($rows[$place + 1]); ++$place) {
                $pagesOfKeyAtPlace[$place][self::keyOf($rows[$place])][$pageIndex] = true;
            }
        }

        return $pagesOfKeyAtPlace;
    }

    /**
     * On every page the chain of repeating rows from the edge runs as far as the last row that is set apart from the row behind
     * it; the rows of the chain count as set apart.
     *
     * @param list<array{top: list<non-empty-list<TextFragment>>, bottom: list<non-empty-list<TextFragment>>}> $edgeRowsOfPage
     * @param array<int, array<string, bool>> $repeatingKeysAtPlace
     *
     * @return array<int, array<string, array<int, true>>> by the place and the key, the pages where the row belongs to the chain
     */
    private static function collectApartPagesOfKeyAtPlace(array $edgeRowsOfPage, string $edge, array $repeatingKeysAtPlace): array
    {
        $apartPagesOfKeyAtPlace = [];

        foreach ($edgeRowsOfPage as $pageIndex => $edgeRows) {
            $rows = $edgeRows[$edge];
            $chainLength = 0;

            for ($place = 0; $place < self::MAX_ROWS && isset($rows[$place + 1]) && ($repeatingKeysAtPlace[$place][self::keyOf($rows[$place])] ?? false); ++$place) {
                if (self::isSetApart($rows[$place], $rows[$place + 1])) {
                    $chainLength = $place + 1;
                }
            }

            for ($place = 0; $place < $chainLength; ++$place) {
                $apartPagesOfKeyAtPlace[$place][self::keyOf($rows[$place])][$pageIndex] = true;
            }
        }

        return $apartPagesOfKeyAtPlace;
    }

    /**
     * @param non-empty-list<TextFragment> $row
     */
    private static function keyOf(array $row): string
    {
        return self::keyOfText(RowMeasure::textOf($row));
    }
}
