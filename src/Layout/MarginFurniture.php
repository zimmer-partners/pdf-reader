<?php

declare(strict_types=1);

namespace PdfReader\Layout;

use PdfReader\Completeness\RemovalReason;

/**
 * Names the rotated text that is furniture of the margin: the tab of a department or a chapter, the line of a printer, a
 * turned page number. Only a readable fragment that is far too narrow for its letters and stands in the outer margin of
 * its page can be furniture. It is, when one of these rules holds:
 *
 * 1. The same text stands at the same place on several pages.
 * 2. The same text stands at the same place on both pages of a document of two.
 * 3. Its text is the text of furniture by rule 1 or 2: a tab a few pixels off its usual place.
 * 4. It stands on the base line of furniture by rule 1 or 2, in its size and weight: the tab of a chapter of one page.
 * 5. It is a bare number that rises by one from page to page: a page number.
 *
 * @internal Helper of the layout reader, not part of the public API.
 */
final readonly class MarginFurniture
{
    /**
     * The same text at the same place of the margin is furniture from this number of pages on. Measured on the line of
     * the printer of us-b (175 pages) and the side tabs of bl-afp-2027-2030 and bs-budget-2027. The section labels of
     * 25.0711.01, which a reader misses, stand at one place on two pages of a longer document.
     */
    private const int MIN_PAGES_OF_REPEATED_FURNITURE = 3;

    /** In a document of this number of pages furniture stands on all of them: the line of the printer of us-a. */
    private const int PAGES_OF_A_DOCUMENT_WITH_FURNITURE_ON_EVERY_PAGE = 2;

    /**
     * Furniture stands in this share of the page width at the left or right edge: the side tabs of bl-afp-2027-2030 and
     * bs-budget-2027 and the line of the printer of us-b stand within 0.04. Labels of charts repeat too, but in the
     * middle of the page (bl-afp-2027-2030, pages 18 to 38).
     */
    private const float SHARE_OF_THE_WIDTH_OF_THE_OUTER_MARGIN = 0.1;

    /**
     * Numbers in the margins of this many pages in a row that rise by one are page numbers. Measured on the turned
     * numbers 5 to 36 of bl-afp-2027-2030, pages 405 to 436, which stand at two places in turn.
     */
    private const int MIN_PAGES_OF_A_RUN_OF_NUMBERS = 3;

    private const string BARE_NUMBER_PATTERN = '/^[0-9]+$/D';

    /**
     * @param list<array<int, RemovalReason>> $reasonsOfPages by page index and the index of the fragment
     */
    private function __construct(private array $reasonsOfPages) {}

    /**
     * @param list<PageFragments> $pages all pages of one document with all their fragments, the texts trimmed and not blank
     */
    public static function find(array $pages): self
    {
        $marginFragmentsOfPages = array_map(self::selectNarrowFragmentsOfTheOuterMargin(...), $pages);
        $repeatedFragments = self::findRepeatedFragments($marginFragmentsOfPages);
        $furnitureTexts = array_flip(array_column($repeatedFragments, 'text'));
        $furnitureBaseLines = array_flip(array_map(self::keyOfBaseLineAndFont(...), $repeatedFragments));
        $pagesOfRunsOfNumbers = self::findPagesOfRunsOfNumbers($marginFragmentsOfPages);
        $reasonsOfPages = [];

        foreach ($marginFragmentsOfPages as $pageIndex => $fragments) {
            $reasonsOfPages[] = array_filter(array_map(
                static fn(TextFragment $fragment): ?RemovalReason => match (true) {
                    isset($furnitureTexts[$fragment->text]),
                    isset($furnitureBaseLines[self::keyOfBaseLineAndFont($fragment)]) => RemovalReason::MarginFurniture,
                    self::isInARunOfNumbers($fragment, $pageIndex, $pagesOfRunsOfNumbers) => RemovalReason::PageNumber,
                    default => null,
                },
                $fragments,
            ));
        }

        return new self($reasonsOfPages);
    }

    /**
     * @return array<int, RemovalReason> why a fragment is no reading text, by its index in `PageFragments::$fragments`
     */
    public function reasonsOfPage(int $pageIndex): array
    {
        return $this->reasonsOfPages[$pageIndex] ?? [];
    }

    /**
     * @return array<int, TextFragment> by their index on the page
     */
    private static function selectNarrowFragmentsOfTheOuterMargin(PageFragments $page): array
    {
        return array_filter(
            $page->selectReadableNarrowFragments(),
            static fn(TextFragment $fragment): bool => self::isInTheOuterMargin($fragment, $page),
        );
    }

    private static function isInTheOuterMargin(TextFragment $fragment, PageFragments $page): bool
    {
        $marginWidth = self::SHARE_OF_THE_WIDTH_OF_THE_OUTER_MARGIN * $page->width;

        return $page->width > 0.0 && ($fragment->right <= $marginWidth || $fragment->left >= $page->width - $marginWidth);
    }

    /**
     * Rules 1 and 2.
     *
     * @param list<array<int, TextFragment>> $marginFragmentsOfPages
     *
     * @return list<TextFragment> the furniture on each page it stands on
     */
    private static function findRepeatedFragments(array $marginFragmentsOfPages): array
    {
        $fragmentsByTextAndPlace = [];

        foreach ($marginFragmentsOfPages as $pageIndex => $fragments) {
            foreach ($fragments as $fragment) {
                $fragmentsByTextAndPlace[self::keyOfTextAndPlace($fragment)][$pageIndex] = $fragment;
            }
        }

        $minPages = count($marginFragmentsOfPages) === self::PAGES_OF_A_DOCUMENT_WITH_FURNITURE_ON_EVERY_PAGE
            ? self::PAGES_OF_A_DOCUMENT_WITH_FURNITURE_ON_EVERY_PAGE
            : self::MIN_PAGES_OF_REPEATED_FURNITURE;
        $repeatedFragments = array_filter($fragmentsByTextAndPlace, static fn(array $fragmentOfPage): bool => count($fragmentOfPage) >= $minPages);
        $fragmentsOfEachFurniture = array_values(array_map(array_values(...), $repeatedFragments));

        return array_merge(...$fragmentsOfEachFurniture);
    }

    /**
     * Rule 5. Numbers that rise by one from page to page keep their distance to the index of the page.
     *
     * @param list<array<int, TextFragment>> $marginFragmentsOfPages
     *
     * @return array<int, array<int, true>> the indexes of the pages in a run, by the distance of its numbers to them
     */
    private static function findPagesOfRunsOfNumbers(array $marginFragmentsOfPages): array
    {
        $pagesByDistance = [];

        foreach ($marginFragmentsOfPages as $pageIndex => $fragments) {
            foreach (array_filter($fragments, self::isBareNumber(...)) as $fragment) {
                $pagesByDistance[self::distanceOfNumberToPageIndex($fragment, $pageIndex)][$pageIndex] = true;
            }
        }

        return array_map(self::selectPagesOfLongRuns(...), $pagesByDistance);
    }

    /**
     * @param array<int, true> $pages by page index, ascending
     *
     * @return array<int, true> the pages that stand in a row of enough pages
     */
    private static function selectPagesOfLongRuns(array $pages): array
    {
        $runs = [];
        $previousPageIndex = null;

        foreach (array_keys($pages) as $pageIndex) {
            if ($previousPageIndex === null || $pageIndex !== $previousPageIndex + 1) {
                $runs[] = [];
            }

            $runs[array_key_last($runs)][$pageIndex] = true;
            $previousPageIndex = $pageIndex;
        }

        $longRuns = array_filter($runs, static fn(array $run): bool => count($run) >= self::MIN_PAGES_OF_A_RUN_OF_NUMBERS);

        return array_replace([], ...$longRuns);
    }

    /**
     * @param array<int, array<int, true>> $pagesOfRunsOfNumbers the indexes of the pages in a run, by the distance of its numbers to them
     */
    private static function isInARunOfNumbers(TextFragment $fragment, int $pageIndex, array $pagesOfRunsOfNumbers): bool
    {
        return self::isBareNumber($fragment)
            && isset($pagesOfRunsOfNumbers[self::distanceOfNumberToPageIndex($fragment, $pageIndex)][$pageIndex]);
    }

    private static function isBareNumber(TextFragment $fragment): bool
    {
        return preg_match(self::BARE_NUMBER_PATTERN, $fragment->text) === 1;
    }

    private static function distanceOfNumberToPageIndex(TextFragment $fragment, int $pageIndex): int
    {
        return (int) $fragment->text - $pageIndex;
    }

    /**
     * pdftohtml writes whole pixels, so the same place has the same numbers on every page.
     */
    private static function keyOfTextAndPlace(TextFragment $fragment): string
    {
        return $fragment->left . ' ' . $fragment->top . ' ' . $fragment->text;
    }

    private static function keyOfBaseLineAndFont(TextFragment $fragment): string
    {
        return $fragment->left . ' ' . $fragment->fontSize . ' ' . ($fragment->bold ? 'bold' : 'regular');
    }
}
