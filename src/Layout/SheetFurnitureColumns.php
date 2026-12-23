<?php

declare(strict_types=1);

namespace PdfReader\Layout;

/**
 * Says where the upright fragments of a sheet set sideways stand across the turned page.
 *
 * The middle of a fragment keeps its share of the width. Fragments that share a row on the sheet keep at least their gap
 * there, else two words would be read as one on a narrower page; fragments that overlap on the sheet stay as they are to
 * each other. A row that would end beyond the right edge or start left of the page is moved onto it.
 *
 * Accepted limit: a row wider than the page starts at the left edge and runs over the right one. As the gaps never
 * shrink, that also holds for a row whose fragments stand in the two outer corners of a wide sheet.
 *
 * @internal Helper of SheetFurniture, not part of the public API.
 */
final class SheetFurnitureColumns
{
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
     * A gap is kept when a fragment moves at least as far to the right as the ones before it, an overlap when it moves
     * exactly as far.
     *
     * @param non-empty-array<int, TextFragment> $row
     *
     * @return non-empty-array<int, float>
     */
    private static function findLeftEdgesOfRow(array $row, PageTurn $turn): array
    {
        uasort($row, static fn(TextFragment $a, TextFragment $b): int => $a->left <=> $b->left);

        $leftEdges = [];
        $offset = -INF;
        $rightOnTheSheet = -INF;
        $rightOnThePage = -INF;

        foreach ($row as $index => $fragment) {
            if ($fragment->left >= $rightOnTheSheet) {
                $offset = max($offset, self::findOffsetOfTheMiddle($fragment, $turn));
            }

            $leftEdges[$index] = $fragment->left + $offset;
            $rightOnTheSheet = max($rightOnTheSheet, $fragment->right);
            $rightOnThePage = max($rightOnThePage, $fragment->right + $offset);
        }

        $start = min($leftEdges);
        $startOnThePage = max(0.0, min($start, $turn->pageWidth() - ($rightOnThePage - $start)));

        return array_map(static fn(float $left): float => $left + ($startOnThePage - $start), $leftEdges);
    }

    private static function findOffsetOfTheMiddle(TextFragment $fragment, PageTurn $turn): float
    {
        $middle = ($fragment->left + $fragment->right) / 2;

        return $middle / $turn->sheetWidth * $turn->pageWidth() - $middle;
    }
}
