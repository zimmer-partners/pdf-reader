<?php

declare(strict_types=1);

namespace PdfReader\Layout;

/**
 * Says where the upright fragments of a sheet set sideways stand across the turned page.
 *
 * The middle of a fragment keeps its share of the width. Fragments that share a row on the sheet are pushed apart where
 * they would come too close on a narrower page, else two words would be read as one; fragments that overlap on the sheet
 * stay as they are to each other. A row that would end beyond the right edge or start left of the page is moved onto it.
 *
 * Accepted limit: a row wider than the page starts at the left edge and runs over the right one.
 *
 * @internal Helper of SheetFurniture, not part of the public API.
 */
final class SheetFurnitureColumns
{
    /**
     * The gap kept between two fragments of a row, in heights of the one before, unless their gap on the sheet is smaller.
     * Chosen and not measured: well above the 2 px below which the reader writes two fragments together.
     */
    public const float MIN_GAP_IN_A_ROW_IN_HEIGHTS = 1.0;

    /**
     * @param list<TextFragment> $fragments with their place on the sheet
     *
     * @return array<int, float> the left edges on the turned page by the index of the fragment
     */
    public static function findLeftEdges(array $fragments, PageTurn $turn): array
    {
        $leftEdges = [];

        foreach (self::groupByRowOfTheSheet($fragments) as $row) {
            $leftEdges += self::findLeftEdgesOfRow($row, $turn);
        }

        return $leftEdges;
    }

    /**
     * The boxes of a row overlap vertically, each with at least one other box of the row.
     *
     * @param list<TextFragment> $fragments
     *
     * @return list<non-empty-array<int, TextFragment>>
     */
    private static function groupByRowOfTheSheet(array $fragments): array
    {
        uasort($fragments, static fn(TextFragment $a, TextFragment $b): int => $a->top <=> $b->top);

        $rows = [];
        $bottomOfRow = -INF;

        foreach ($fragments as $index => $fragment) {
            $bottom = $fragment->top + $fragment->height;

            if ($rows !== [] && $fragment->top < $bottomOfRow) {
                $rows[array_key_last($rows)][$index] = $fragment;
                $bottomOfRow = max($bottomOfRow, $bottom);
            } else {
                $rows[] = [$index => $fragment];
                $bottomOfRow = $bottom;
            }
        }

        return $rows;
    }

    /**
     * @param non-empty-array<int, TextFragment> $row
     *
     * @return non-empty-array<int, float>
     */
    private static function findLeftEdgesOfRow(array $row, PageTurn $turn): array
    {
        uasort($row, static fn(TextFragment $a, TextFragment $b): int => $a->left <=> $b->left);

        $leftEdges = [];
        $furthest = $row[array_key_first($row)];
        $offset = self::findOffsetOfTheMiddle($furthest, $turn);

        foreach ($row as $index => $fragment) {
            // A fragment that overlaps the furthest one moves exactly as far as that one.
            if ($fragment->left >= $furthest->right) {
                $offset = max(self::findOffsetOfTheMiddle($fragment, $turn), $offset + self::findOffsetToKeepTheGap($furthest, $fragment));
            }

            $leftEdges[$index] = $fragment->left + $offset;
            $furthest = $fragment->right > $furthest->right ? $fragment : $furthest;
        }

        $start = min($leftEdges);
        $width = $furthest->right + $offset - $start;
        $startOnThePage = max(0.0, min($start, $turn->pageWidth() - $width));

        return array_map(static fn(float $left): float => $left + ($startOnThePage - $start), $leftEdges);
    }

    /**
     * How far a fragment may come closer to the one before it, as an offset of 0 or less.
     */
    private static function findOffsetToKeepTheGap(TextFragment $previous, TextFragment $next): float
    {
        $gapOnTheSheet = $next->left - $previous->right;

        return min(0.0, self::MIN_GAP_IN_A_ROW_IN_HEIGHTS * $previous->height - $gapOnTheSheet);
    }

    private static function findOffsetOfTheMiddle(TextFragment $fragment, PageTurn $turn): float
    {
        $middle = ($fragment->left + $fragment->right) / 2;

        return $middle / $turn->sheetWidth * $turn->pageWidth() - $middle;
    }
}
