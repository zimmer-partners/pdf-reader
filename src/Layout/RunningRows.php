<?php

declare(strict_types=1);

namespace PdfReader\Layout;

/**
 * Finds the running lines of a document by the identity of their text: the first or the last row of a page whose text (digits
 * ignored, case ignored) is the first (or the last) row of enough pages. A running line is page furniture wherever it stands
 * and however it is set: a letterhead that stands lower on the first page than on the others, a header set like the text, a
 * page number in the form of the conventions.
 *
 * Only the outermost row of a page is a candidate. The rows behind it (a second line of a header, the column heads of a table)
 * are left to the position based reading of the text frame analysis.
 *
 * @internal Helper of the text frame analysis, not part of the public API.
 */
final readonly class RunningRows
{
    /** A text counts as running when it is an edge row of at least this many pages (the same limit as `RepeatedLines`). */
    public const MIN_PAGES = 3;

    /** and of at least this share of all pages, because a document merged from several PDFs carries the header of its first part only (the same limit as `RepeatedLines`). */
    public const MIN_SHARE_OF_PAGES = 0.25;

    /**
     * A running line at the edge of a page is set apart from the text behind it when the gap is larger than this many of its own heights
     * (a letterhead 110 pixels above the address), or when it is set smaller (a header of 14 pixels above a table head of 17).
     */
    private const MAX_GAP_TO_THE_EDGE_ROW_IN_OWN_HEIGHTS = 1.5;

    /**
     * @param array<string, true> $keysOfRepeatingFirstRows
     * @param array<string, true> $keysOfRepeatingLastRows
     * @param array<string, true> $keysOfRunningFirstRows
     * @param array<string, true> $keysOfRunningLastRows
     */
    private function __construct(
        private array $keysOfRepeatingFirstRows,
        private array $keysOfRepeatingLastRows,
        private array $keysOfRunningFirstRows,
        private array $keysOfRunningLastRows,
    ) {}

    /**
     * @param list<list<non-empty-list<TextFragment>>> $rowsOfPage the rows of every page from top to bottom
     */
    public static function ofPages(array $rowsOfPage): self
    {
        $minimumPages = max(self::MIN_PAGES, (int) ceil(self::MIN_SHARE_OF_PAGES * count($rowsOfPage)));
        $pagesOfFirstRows = [];
        $pagesOfLastRows = [];
        $apartPagesOfFirstRows = [];
        $apartPagesOfLastRows = [];

        foreach ($rowsOfPage as $pageIndex => $rows) {
            if (count($rows) < 2) {
                continue;
            }

            $first = $rows[0];
            $last = $rows[array_key_last($rows)];
            $pagesOfFirstRows[self::keyOf($first)][$pageIndex] = true;
            $pagesOfLastRows[self::keyOf($last)][$pageIndex] = true;

            if (self::isSetApart($first, $rows[1])) {
                $apartPagesOfFirstRows[self::keyOf($first)][$pageIndex] = true;
            }

            if (self::isSetApart($last, $rows[array_key_last($rows) - 1])) {
                $apartPagesOfLastRows[self::keyOf($last)][$pageIndex] = true;
            }
        }

        return new self(
            self::keysWithEnoughPages($pagesOfFirstRows, $minimumPages, null),
            self::keysWithEnoughPages($pagesOfLastRows, $minimumPages, null),
            self::keysWithEnoughPages($pagesOfFirstRows, $minimumPages, $apartPagesOfFirstRows),
            self::keysWithEnoughPages($pagesOfLastRows, $minimumPages, $apartPagesOfLastRows),
        );
    }

    /**
     * Whether the text of the row is the text of the first row of enough pages, however it stands to the text behind it.
     *
     * @param non-empty-list<TextFragment> $row the first row of a page
     */
    public function isRepeatingFirstRow(array $row): bool
    {
        return isset($this->keysOfRepeatingFirstRows[self::keyOf($row)]);
    }

    /**
     * @param non-empty-list<TextFragment> $row the last row of a page
     */
    public function isRepeatingLastRow(array $row): bool
    {
        return isset($this->keysOfRepeatingLastRows[self::keyOf($row)]);
    }

    /**
     * Whether the text of the row is the text of the first row of enough pages and is set apart from the text behind it on most of them.
     *
     * @param non-empty-list<TextFragment> $row the first row of a page
     */
    public function isRunningFirstRow(array $row): bool
    {
        return isset($this->keysOfRunningFirstRows[self::keyOf($row)]);
    }

    /**
     * @param non-empty-list<TextFragment> $row the last row of a page
     */
    public function isRunningLastRow(array $row): bool
    {
        return isset($this->keysOfRunningLastRows[self::keyOf($row)]);
    }

    /**
     * A row is set apart from the row behind it when a gap of more than one and a half of its own heights separates them or when it
     * is set smaller. A heading that is the first row of every page and is followed closely by text of its size is part of the text
     * (the table title of zh budget p4 to p11), not a running line.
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
     * @param array<string, array<int, true>> $pagesOfKey
     * @param array<string, array<int, true>> $apartPagesOfKey if not empty, the key also needs at least half of its pages set apart
     *
     * @return array<string, true>
     */
    private static function keysWithEnoughPages(array $pagesOfKey, int $minimumPages, ?array $apartPagesOfKey): array
    {
        $keys = [];

        foreach ($pagesOfKey as $key => $pages) {
            $isSetApartOnMostPages = $apartPagesOfKey === null || 2 * count($apartPagesOfKey[$key] ?? []) >= count($pages);

            if (count($pages) >= $minimumPages && $isSetApartOnMostPages) {
                $keys[$key] = true;
            }
        }

        return $keys;
    }

    /**
     * @param non-empty-list<TextFragment> $row
     */
    private static function keyOf(array $row): string
    {
        return self::keyOfText(RowMeasure::textOf($row));
    }
}
