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
     * @param array<string, true> $keysOfRunningFirstRows
     * @param array<string, true> $keysOfRunningLastRows
     */
    private function __construct(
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

        foreach ($rowsOfPage as $pageIndex => $rows) {
            if ($rows === []) {
                continue;
            }

            $pagesOfFirstRows[self::keyOf($rows[0])][$pageIndex] = true;
            $pagesOfLastRows[self::keyOf($rows[array_key_last($rows)])][$pageIndex] = true;
        }

        return new self(self::keysWithEnoughPages($pagesOfFirstRows, $minimumPages), self::keysWithEnoughPages($pagesOfLastRows, $minimumPages));
    }

    /**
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
     * Lines that differ only in digits and case have the same key.
     */
    public static function keyOfText(string $text): string
    {
        return (string) preg_replace('/\d+/u', '0', mb_strtolower($text));
    }

    /**
     * @param array<string, array<int, true>> $pagesOfKey
     *
     * @return array<string, true>
     */
    private static function keysWithEnoughPages(array $pagesOfKey, int $minimumPages): array
    {
        $keys = [];

        foreach ($pagesOfKey as $key => $pages) {
            if (count($pages) >= $minimumPages) {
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
