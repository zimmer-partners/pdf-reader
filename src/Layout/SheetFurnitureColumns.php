<?php

declare(strict_types=1);

namespace PdfReader\Layout;

/**
 * Says where the upright fragments of a sheet set sideways stand across the turned page.
 *
 * The middle of a fragment keeps its share of the width. Fragments that share a row on the sheet are pushed apart where
 * they would come too close on a narrower page, else two words would be read as one. Fragments that overlap on the sheet or
 * are written together there (a word in small capitals) stay as they are to each other: they move as one block, by the
 * middle of its first fragment. A fragment that would leave the page is moved to its edge, and its neighbours give way
 * only as far as their gaps need it, so a row that fits the page stands wholly on it.
 *
 * Accepted limit: a row that does not fit, even with the smallest gaps, starts at the left edge and runs over the right one.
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
        $blocks = self::groupFragmentsThatStayTogether($row);
        $leftEdges = [];

        foreach (self::findLeftEdgesOfBlocks($blocks, $turn) as $blockIndex => $leftOfBlock) {
            $offset = $leftOfBlock - self::findLeftOf($blocks[$blockIndex]);
            $leftEdges += array_map(static fn(TextFragment $fragment): float => $fragment->left + $offset, $blocks[$blockIndex]);
        }

        return $leftEdges;
    }

    /**
     * Fragments that overlap across the sheet, or that the reader writes together there, move as one block.
     *
     * @param non-empty-array<int, TextFragment> $row
     *
     * @return non-empty-list<non-empty-array<int, TextFragment>> from left to right
     */
    private static function groupFragmentsThatStayTogether(array $row): array
    {
        uasort($row, static fn(TextFragment $a, TextFragment $b): int => $a->left <=> $b->left);

        $firstIndex = array_key_first($row);
        $blocks = [[$firstIndex => $row[$firstIndex]]];
        unset($row[$firstIndex]);

        foreach ($row as $index => $fragment) {
            $lastBlock = array_key_last($blocks);
            $furthest = self::findFurthest($blocks[$lastBlock]);

            if ($fragment->left < $furthest->right || $furthest->isWrittenTogetherWith($fragment)) {
                $blocks[$lastBlock][$index] = $fragment;
            } else {
                $blocks[] = [$index => $fragment];
            }
        }

        return $blocks;
    }

    /**
     * @param non-empty-list<non-empty-array<int, TextFragment>> $blocks
     *
     * @return non-empty-list<float>
     */
    private static function findLeftEdgesOfBlocks(array $blocks, PageTurn $turn): array
    {
        $lastBlock = $blocks[array_key_last($blocks)];
        $lastLeftAllowed = $turn->pageWidth() - (self::findFurthest($lastBlock)->right - self::findLeftOf($lastBlock));
        $distances = self::findSmallestDistances($blocks);
        $shares = array_map(static fn(array $block): float => self::findLeftByTheShareOfTheMiddle($block[array_key_first($block)], $turn), $blocks);

        $leftEdges = self::pushRightFromTheLeftEdge($shares, $distances);
        $leftEdges = self::pushLeftFromTheRightEdge($leftEdges, $distances, $lastLeftAllowed);

        // Changes something only when the row does not fit: then the first block was pushed over the left edge.
        return self::pushRightFromTheLeftEdge($leftEdges, $distances);
    }

    /**
     * @param non-empty-list<non-empty-array<int, TextFragment>> $blocks
     *
     * @return list<float> from the start of each block to the start of the next one
     */
    private static function findSmallestDistances(array $blocks): array
    {
        $distances = [];

        for ($i = 1; $i < count($blocks); $i++) {
            $previous = self::findFurthest($blocks[$i - 1]);
            $gapOnTheSheet = self::findLeftOf($blocks[$i]) - $previous->right;
            $gap = min($gapOnTheSheet, self::MIN_GAP_IN_A_ROW_IN_HEIGHTS * $previous->height);
            $distances[] = $previous->right - self::findLeftOf($blocks[$i - 1]) + $gap;
        }

        return $distances;
    }

    /**
     * @param non-empty-list<float> $leftEdges
     * @param list<float>           $distances
     *
     * @return non-empty-list<float>
     */
    private static function pushRightFromTheLeftEdge(array $leftEdges, array $distances): array
    {
        $smallestLeft = 0.0;
        $pushedEdges = [];

        foreach ($leftEdges as $i => $left) {
            $pushedEdges[] = max($left, $smallestLeft);
            $smallestLeft = $pushedEdges[$i] + ($distances[$i] ?? 0.0);
        }

        return $pushedEdges;
    }

    /**
     * @param non-empty-list<float> $leftEdges
     * @param list<float>           $distances
     *
     * @return non-empty-list<float>
     */
    private static function pushLeftFromTheRightEdge(array $leftEdges, array $distances, float $lastLeftAllowed): array
    {
        $largestLeft = $lastLeftAllowed;
        $pushedEdges = [];

        foreach (array_reverse($leftEdges) as $i => $left) {
            $pushedEdges[] = min($left, $largestLeft);
            $largestLeft = $pushedEdges[$i] - ($distances[count($distances) - 1 - $i] ?? 0.0);
        }

        return array_reverse($pushedEdges);
    }

    /**
     * @param non-empty-array<int, TextFragment> $block
     */
    private static function findLeftOf(array $block): float
    {
        return min(array_map(static fn(TextFragment $fragment): float => $fragment->left, $block));
    }

    /**
     * @param non-empty-array<int, TextFragment> $block
     *
     * @return TextFragment the one that reaches furthest to the right
     */
    private static function findFurthest(array $block): TextFragment
    {
        return array_reduce(
            $block,
            static fn(TextFragment $furthest, TextFragment $fragment): TextFragment => $fragment->right > $furthest->right ? $fragment : $furthest,
            $block[array_key_first($block)],
        );
    }

    private static function findLeftByTheShareOfTheMiddle(TextFragment $fragment, PageTurn $turn): float
    {
        $middle = ($fragment->left + $fragment->right) / 2;

        return $middle / $turn->sheetWidth * $turn->pageWidth() - ($fragment->right - $fragment->left) / 2;
    }
}
