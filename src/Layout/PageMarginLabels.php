<?php

declare(strict_types=1);

namespace PdfReader\Layout;

/**
 * Finds the labels that stand in the outer side margin of the pages, such as the tab of a department: a short word at
 * the very left or right edge of a page that stands at the same place more than once (on other pages, too, or drawn
 * twice over itself). It is page furniture like a running header, not text of the page, and it lies at the height of
 * rows of a table, which it must not join. A number that only stands near the edge, such as the number of a tram line
 * in the first column of a table, stands at another place each time.
 *
 * @internal Helper of the layout reader, not part of the public API.
 */
final class PageMarginLabels
{
    /** A label starts right of this share of the page width, or ends left of the rest of it (a budget tab starts at 0.98). */
    private const OUTER_MARGIN_START_SHARE = 0.96;

    /** Positions that differ by no more than this are the same place (the tab of a department differs by 3). */
    private const SAME_PLACE_TOLERANCE_IN_PIXELS = 6.0;

    private const LABEL_PATTERN = '/^[\p{L}\d]{1,4}$/u';

    private const MIN_FRAGMENTS_WITH_THE_LABEL = 2;

    /**
     * @param list<PageFragments> $pages the pages of one document
     *
     * @return array<int, true> the object ids of the fragments that are labels of the margin
     */
    public static function findIdsOfRecurringLabels(array $pages): array
    {
        $fragmentsByLabel = [];

        foreach ($pages as $page) {
            foreach ($page->fragments as $fragment) {
                $label = self::findLabelInTheMargin($fragment, $page->width);

                if ($label !== null) {
                    $fragmentsByLabel[$label][] = $fragment;
                }
            }
        }

        $ids = [];

        foreach ($fragmentsByLabel as $fragments) {
            foreach ($fragments as $fragment) {
                if ($fragment->isDrawnTwice || self::countAtTheSamePlace($fragment, $fragments) >= self::MIN_FRAGMENTS_WITH_THE_LABEL) {
                    $ids[spl_object_id($fragment)] = true;
                }
            }
        }

        return $ids;
    }

    /**
     * @param list<TextFragment> $fragments
     */
    private static function countAtTheSamePlace(TextFragment $fragment, array $fragments): int
    {
        return count(array_filter(
            $fragments,
            static fn(TextFragment $other): bool => abs($other->left - $fragment->left) <= self::SAME_PLACE_TOLERANCE_IN_PIXELS
                && abs($other->top - $fragment->top) <= self::SAME_PLACE_TOLERANCE_IN_PIXELS,
        ));
    }

    /**
     * @return ?string the side of the page and the text of the label, null when the fragment is none
     */
    private static function findLabelInTheMargin(TextFragment $fragment, float $pageWidth): ?string
    {
        if (preg_match(self::LABEL_PATTERN, $fragment->text) !== 1 || $pageWidth <= 0.0) {
            return null;
        }

        if ($fragment->left >= self::OUTER_MARGIN_START_SHARE * $pageWidth) {
            return 'right ' . $fragment->text;
        }

        return $fragment->right <= (1.0 - self::OUTER_MARGIN_START_SHARE) * $pageWidth ? 'left ' . $fragment->text : null;
    }
}
