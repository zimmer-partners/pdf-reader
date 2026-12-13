<?php

declare(strict_types=1);

namespace PdfReader\Layout;

/**
 * Finds the labels that stand in the outer side margin of the pages, such as the tab of a department: a short word at
 * the very left or right edge of a page that stands there on other pages, too. It is page furniture like a running
 * header, not text of the page, and it lies at the height of rows of a table, which it must not join.
 *
 * @internal Helper of the layout reader, not part of the public API.
 */
final class PageMarginLabels
{
    /** A label starts right of this share of the page width, or ends left of the rest of it (a budget tab starts at 0.98). */
    private const OUTER_MARGIN_START_SHARE = 0.96;

    private const LABEL_PATTERN = '/^[\p{L}\d]{1,4}$/u';

    private const MIN_PAGES_WITH_THE_LABEL = 2;

    /**
     * @param list<PageFragments> $pages the pages of one document
     *
     * @return array<int, true> the object ids of the fragments that are labels of the margin
     */
    public static function findIdsOfRecurringLabels(array $pages): array
    {
        $idsByLabel = [];
        $pagesByLabel = [];

        foreach ($pages as $pageIndex => $page) {
            foreach ($page->fragments as $fragment) {
                $label = self::findLabelInTheMargin($fragment, $page->width);

                if ($label !== null) {
                    $idsByLabel[$label][] = spl_object_id($fragment);
                    $pagesByLabel[$label][$pageIndex] = true;
                }
            }
        }

        $ids = [];

        foreach ($idsByLabel as $label => $idsOfLabel) {
            if (count($pagesByLabel[$label]) >= self::MIN_PAGES_WITH_THE_LABEL) {
                $ids += array_fill_keys($idsOfLabel, true);
            }
        }

        return $ids;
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
