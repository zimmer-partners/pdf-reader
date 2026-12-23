<?php

declare(strict_types=1);

namespace PdfReader\Layout;

use PdfReader\Document\FootnoteMarker;
use PdfReader\Structure\AmountGridHeaderLines;

/**
 * What the drawing must show so that a box of one row belongs to the grid of amounts above it, as its row of totals: the
 * box is closed, it is the next row of the page below the grid, and its vertical rules stand on the borders of the grid.
 * AmountGridRows::appendTotalRow() then decides by the lines whether the row is one of the table.
 *
 * @internal Helper of the layout reader, not part of the public API.
 */
final class RowOfTotalsBox
{
    /**
     * @param list<Region> $grids those found before: the tallest rules come first, so a grid comes before its box
     */
    public static function isBelowAGrid(Region $box, array $grids, MergedRules $rules, PageFragments $page): bool
    {
        // A box of one row is no grid that another box could follow: it says nothing about its columns.
        $gridAbove = array_find($grids, static fn(Region $grid): bool => $grid->rowCount > 1 && $grid->firstRow + $grid->rowCount === $box->firstRow);

        return $gridAbove !== null
            && $box->rowCount === 1
            && self::isClosed($box)
            && self::standsOnTheBordersOf($gridAbove, $box, $rules)
            && !self::holdsOnlyYears(self::findTextsIn($box, $rules, $page));
    }

    private static function isClosed(Region $box): bool
    {
        $centre = self::centreOf($box);

        return array_any($box->rowBoundaries, static fn(float $height): bool => $height < $centre)
            && array_any($box->rowBoundaries, static fn(float $height): bool => $height > $centre);
    }

    /**
     * The rules beside the box do not matter, wherever they run.
     */
    private static function standsOnTheBordersOf(Region $grid, Region $box, MergedRules $rules): bool
    {
        $centre = self::centreOf($box);
        $edgesOfTheBox = self::findEdges($box, $rules);
        $bordersOfTheGrid = self::findEdges($grid, $rules);

        foreach ($rules->verticals as $vertical) {
            $x = $vertical['position'];
            $isInTheBox = $x >= $edgesOfTheBox[0] - GridGeometry::RULE_TOLERANCE_IN_PIXELS
                && $x <= $edgesOfTheBox[count($edgesOfTheBox) - 1] + GridGeometry::RULE_TOLERANCE_IN_PIXELS
                && array_any($vertical['stretches'], static fn(array $stretch): bool => $stretch[0] <= $centre && $stretch[1] >= $centre);

            if ($isInTheBox && !array_any($bordersOfTheGrid, static fn(float $border): bool => abs($border - $x) <= GridGeometry::RULE_TOLERANCE_IN_PIXELS)) {
                return false;
            }
        }

        return true;
    }

    /**
     * The left edge is where the rules across all columns start: the first column knows only where its text starts.
     *
     * @return non-empty-list<float> the edges of the columns, from left to right
     */
    private static function findEdges(Region $grid, MergedRules $rules): array
    {
        $rightOfTheFirstColumn = $grid->columns[0]['right'];
        $starts = [$grid->columns[0]['left']];

        foreach ($rules->horizontals as $horizontal) {
            foreach (in_array($horizontal['position'], $grid->rowBoundaries, true) ? $horizontal['stretches'] : [] as [$from, $to]) {
                if ($from < $rightOfTheFirstColumn && $to >= $rightOfTheFirstColumn - GridGeometry::RULE_TOLERANCE_IN_PIXELS) {
                    $starts[] = $from;
                }
            }
        }

        return [min($starts), ...array_column($grid->columns, 'right')];
    }

    /**
     * @return list<TextFragment> without what stands beside the box at its height
     */
    private static function findTextsIn(Region $box, MergedRules $rules, PageFragments $page): array
    {
        $edges = self::findEdges($box, $rules);

        return array_values(array_filter(
            FragmentRows::of($page->fragments)[$box->firstRow],
            static fn(TextFragment $fragment): bool => GridGeometry::findColumnAt(($fragment->left + $fragment->right) / 2, $edges) !== null,
        ));
    }

    /**
     * Years alone are the header of a next table. Known weakness: a genuine row of totals whose values all look like years
     * is refused.
     *
     * @param list<TextFragment> $row
     */
    private static function holdsOnlyYears(array $row): bool
    {
        $words = [];

        foreach ($row as $fragment) {
            $wordsOfTheText = preg_split('/\s+/u', FootnoteMarker::strip($fragment->text), -1, PREG_SPLIT_NO_EMPTY) ?: [];

            if (array_all($wordsOfTheText, AmountPages::isValue(...))) {
                array_push($words, ...$wordsOfTheText);
            }
        }

        return $words !== [] && array_all($words, AmountGridHeaderLines::isYear(...));
    }

    private static function centreOf(Region $box): float
    {
        return ($box->top + $box->bottom) / 2;
    }
}
