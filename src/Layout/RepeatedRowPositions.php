<?php

declare(strict_types=1);

namespace PdfReader\Layout;

/**
 * Finds the rows that stand again and again at the same height on the pages of a document: running headers and footers,
 * whose page number changes from page to page ("12 Geschäftsbericht 2025", "13 Geschäftsbericht 2025").
 *
 * @internal Helper of the text frame analysis, not part of the public API.
 */
final readonly class RepeatedRowPositions
{
    /**
     * @param array<string, list<array{int, float}>> $pageAndTopOfKey the page index and the top of every row, by the text of the row without digits
     */
    private function __construct(private array $pageAndTopOfKey) {}

    /**
     * @param list<list<non-empty-list<TextFragment>>> $rowsOfPage the rows of every page
     */
    public static function ofPages(array $rowsOfPage): self
    {
        $pageAndTopOfKey = [];

        foreach ($rowsOfPage as $pageIndex => $rows) {
            foreach ($rows as $row) {
                $pageAndTopOfKey[self::keyOf($row)][] = [$pageIndex, RowMeasure::topOf($row)];
            }
        }

        return new self($pageAndTopOfKey);
    }

    /**
     * @param non-empty-list<TextFragment> $row a row of one of the pages
     */
    public function isRepeating(array $row): bool
    {
        $top = RowMeasure::topOf($row);
        $tolerance = RowMeasure::bottomOf($row) - $top;
        $pagesAtThisHeight = [];

        foreach ($this->pageAndTopOfKey[self::keyOf($row)] ?? [] as [$pageIndex, $otherTop]) {
            if (abs($otherTop - $top) <= $tolerance) {
                $pagesAtThisHeight[$pageIndex] = true;
            }
        }

        return count($pagesAtThisHeight) >= RunningRows::MIN_PAGES;
    }

    /**
     * The plain key of the text of the row, not the key of `RunningRows`: here the height of the row decides (a row is repeating when
     * its key stands at the same height on at least `RunningRows::MIN_PAGES` pages), so a text drawn twice or with a page number at its end
     * is another row, as it was when this class was written.
     *
     * @param non-empty-list<TextFragment> $row
     */
    private static function keyOf(array $row): string
    {
        return RowMeasure::keyOfText(RowMeasure::textOf($row));
    }
}
