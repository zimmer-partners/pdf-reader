<?php

declare(strict_types=1);

namespace PdfReader\Layout;

/**
 * Finds the pages whose rotated text needs the word boxes of pdftotext. Every call costs time, so a page is named only
 * when it holds a readable fragment that is far too narrow for its letters (`TextFragment::isFarTooNarrow()`) and is
 * more than furniture that stands in the margin of many pages, such as the tab of a department or the line of a printer.
 * A fragment with a negative width names its page like one without a width: pdftohtml may give one to rotated lines that
 * it joined.
 *
 * @internal Helper of the layout reader, not part of the public API.
 */
final class RotatedTextPages
{
    /**
     * The same text at the same place of the margin is furniture from this number of pages on. Measured on the line of
     * the printer of us-b (175 pages) and the side tabs of bl-afp-2027-2030 and bs-budget-2027.
     */
    private const int MIN_PAGES_OF_REPEATED_FURNITURE = 3;

    /**
     * Furniture stands in this share of the page width at the left or right edge: the side tabs of bl-afp-2027-2030 and
     * bs-budget-2027 and the line of the printer of us-b stand within 0.04. Labels of charts repeat too, but in the
     * middle of the page (bl-afp-2027-2030, pages 18 to 38).
     */
    private const float SHARE_OF_THE_WIDTH_OF_THE_OUTER_MARGIN = 0.1;

    /**
     * @param list<PageFragments> $pages all pages of one document, the texts of their fragments trimmed and not blank
     *
     * @return list<int> the indexes of the pages, ascending
     */
    public static function find(array $pages): array
    {
        $narrowFragmentsOfPage = array_map(self::selectReadableNarrowFragments(...), $pages);
        $furniture = self::findRepeatedFurniture($pages, $narrowFragmentsOfPage);
        $pageIndexes = [];

        foreach ($pages as $pageIndex => $page) {
            $needsWordBoxes = array_any(
                $narrowFragmentsOfPage[$pageIndex],
                static fn(TextFragment $fragment): bool => !self::isFurniture($fragment, $page, $furniture),
            );

            if ($needsWordBoxes) {
                $pageIndexes[] = $pageIndex;
            }
        }

        return $pageIndexes;
    }

    /**
     * @return list<TextFragment>
     */
    private static function selectReadableNarrowFragments(PageFragments $page): array
    {
        return array_values(array_filter(
            $page->fragments,
            static fn(TextFragment $fragment): bool => $fragment->isFarTooNarrow()
                && $fragment->height > PopplerXmlLayoutReader::MAX_UNREADABLE_HEIGHT
                && !self::liesOutside($fragment, $page),
        ));
    }

    /**
     * @param list<PageFragments>      $pages
     * @param list<list<TextFragment>> $narrowFragmentsOfPage by page index
     *
     * @return array<string, non-empty-array<int, true>> the indexes of the pages with the furniture, by its text and place
     */
    private static function findRepeatedFurniture(array $pages, array $narrowFragmentsOfPage): array
    {
        $pagesByTextAndPlace = [];

        foreach ($narrowFragmentsOfPage as $pageIndex => $fragments) {
            foreach ($fragments as $fragment) {
                if (self::isInTheOuterMargin($fragment, $pages[$pageIndex])) {
                    $pagesByTextAndPlace[self::keyOfTextAndPlace($fragment)][$pageIndex] = true;
                }
            }
        }

        return array_filter($pagesByTextAndPlace, static fn(array $pagesWithIt): bool => count($pagesWithIt) >= self::MIN_PAGES_OF_REPEATED_FURNITURE);
    }

    /**
     * @param array<string, non-empty-array<int, true>> $furniture the furniture of the document, by its text and place
     */
    private static function isFurniture(TextFragment $fragment, PageFragments $page, array $furniture): bool
    {
        return self::isInTheOuterMargin($fragment, $page) && isset($furniture[self::keyOfTextAndPlace($fragment)]);
    }

    /**
     * pdftohtml writes whole pixels, so the same place has the same numbers on every page.
     */
    private static function keyOfTextAndPlace(TextFragment $fragment): string
    {
        return $fragment->left . ' ' . $fragment->top . ' ' . $fragment->text;
    }

    private static function isInTheOuterMargin(TextFragment $fragment, PageFragments $page): bool
    {
        $marginWidth = self::SHARE_OF_THE_WIDTH_OF_THE_OUTER_MARGIN * $page->width;

        return $page->width > 0.0 && ($fragment->right <= $marginWidth || $fragment->left >= $page->width - $marginWidth);
    }

    /**
     * On a page without a size nothing lies outside. A fragment without a width that stands on the edge is inside: its
     * place is the base line, and the letters can stand on the side of the page.
     */
    private static function liesOutside(TextFragment $fragment, PageFragments $page): bool
    {
        if ($page->width <= 0.0 || $page->height <= 0.0) {
            return false;
        }

        return $fragment->right < 0.0 || $fragment->left > $page->width || $fragment->top + $fragment->height <= 0.0 || $fragment->top >= $page->height;
    }
}
