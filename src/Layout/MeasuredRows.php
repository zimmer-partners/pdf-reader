<?php

declare(strict_types=1);

namespace PdfReader\Layout;

/**
 * Builds the rows of a page in reading order from the regions that ColumnAnalysis measured: the rows of a region of
 * text columns are cut at the measured column edges (all pieces of the first column come first, then those of the next
 * column), so that no line glues across a gutter; the rows of every other region stay whole. Of a double-page spread
 * the rows of the left half come before those of the right half.
 *
 * @internal Helper of the layout reader, not part of the public API.
 */
final class MeasuredRows
{
    /** A fragment that starts more than this right of the edge where most rows of a table end is a note in the margin. */
    private const float MARGIN_GAP = 6.0;

    /**
     * @param list<Region> $regions the regions of the page as ColumnAnalysis returns them
     *
     * @return list<non-empty-list<TextFragment>>
     */
    public static function of(PageFragments $page, array $regions): array
    {
        $gutterX = self::findGutterOfSpread($regions);

        if ($gutterX === null) {
            return self::ofHalf($page->fragments, $regions);
        }

        $isInLeftHalf = static fn(TextFragment $fragment): bool => ($fragment->left + $fragment->right) / 2 < $gutterX;
        $leftRegions = array_values(array_filter($regions, static fn(Region $region): bool => $region->half === 'left'));
        $rightRegions = array_values(array_filter($regions, static fn(Region $region): bool => $region->half !== 'left'));

        return array_merge(
            self::ofHalf(array_values(array_filter($page->fragments, $isInLeftHalf)), $leftRegions),
            self::ofHalf(array_values(array_filter($page->fragments, static fn(TextFragment $fragment): bool => !$isInLeftHalf($fragment))), $rightRegions),
        );
    }

    /**
     * The x between the two halves of a spread: halfway between the rightmost edge of the left regions and the leftmost
     * edge of the right regions. Null for a page that is no spread.
     *
     * @param list<Region> $regions
     */
    private static function findGutterOfSpread(array $regions): ?float
    {
        $rightEdges = [];
        $leftEdges = [];

        foreach ($regions as $region) {
            foreach ($region->columns as $column) {
                if ($region->half === 'left') {
                    $rightEdges[] = $column['right'];
                } elseif ($region->half === 'right') {
                    $leftEdges[] = $column['left'];
                }
            }
        }

        if ($rightEdges === [] || $leftEdges === []) {
            return null;
        }

        return (max($rightEdges) + min($leftEdges)) / 2;
    }

    /**
     * @param list<TextFragment> $fragments
     * @param list<Region> $regions
     *
     * @return list<non-empty-list<TextFragment>>
     */
    private static function ofHalf(array $fragments, array $regions): array
    {
        $rowsOfRegions = array_fill(0, count($regions), []);
        $rowsOutsideRegions = [];

        foreach (FragmentRows::of($fragments) as $row) {
            $regionIndex = self::findRegionOf($row, $regions);

            if ($regionIndex === null) {
                $rowsOutsideRegions[] = $row;
            } else {
                $rowsOfRegions[$regionIndex][] = $row;
            }
        }

        $rows = [];
        $marginRows = [];

        foreach ($regions as $index => $region) {
            if ($region->kind === RegionKind::Table) {
                [$bodyRows, $margins] = self::cutOffMargins($rowsOfRegions[$index]);
                array_push($rows, ...$bodyRows);
                array_push($marginRows, ...$margins);
                continue;
            }

            array_push($rows, ...($region->kind === RegionKind::TextColumns ? self::cutAtColumns($rowsOfRegions[$index], $region) : $rowsOfRegions[$index]));
        }

        // The notes in the margins of the tables come after all rows of the page half, so that they never cut a table.
        array_push($rows, ...$marginRows);

        // Rows that lie in no region cannot happen for regions measured from the same fragments; they are kept whole.
        array_push($rows, ...$rowsOutsideRegions);

        return $rows;
    }

    /**
     * The notes in the right margin of a table (a footnote number behind a row, a tab of the department) leave their
     * rows: they lie right of the edge where most rows of the table end, and no tab or number there may spoil the
     * columns of the rows of the table.
     *
     * @param list<non-empty-list<TextFragment>> $rows
     *
     * @return array{list<non-empty-list<TextFragment>>, list<non-empty-list<TextFragment>>} the rows of the table and the pieces of the margin
     */
    private static function cutOffMargins(array $rows): array
    {
        if ($rows === []) {
            return [[], []];
        }

        $rightEdges = array_map(static fn(array $row): float => max(array_map(static fn(TextFragment $fragment): float => $fragment->right, $row)), $rows);
        sort($rightEdges);
        $bodyRight = $rightEdges[intdiv(count($rightEdges), 2)];
        $bodyRows = [];
        $marginRows = [];

        foreach ($rows as $row) {
            $body = array_values(array_filter($row, static fn(TextFragment $fragment): bool => $fragment->left <= $bodyRight + self::MARGIN_GAP));
            $margin = array_values(array_filter($row, static fn(TextFragment $fragment): bool => $fragment->left > $bodyRight + self::MARGIN_GAP));

            if ($body === [] || $margin === []) {
                $bodyRows[] = $row;
                continue;
            }

            $bodyRows[] = $body;
            $marginRows[] = $margin;
        }

        return [$bodyRows, $marginRows];
    }

    /**
     * @param non-empty-list<TextFragment> $row
     * @param list<Region> $regions
     */
    private static function findRegionOf(array $row, array $regions): ?int
    {
        $top = min(array_map(static fn(TextFragment $fragment): float => $fragment->top, $row));

        foreach ($regions as $index => $region) {
            if ($top >= $region->top && $top <= $region->bottom) {
                return $index;
            }
        }

        return null;
    }

    /**
     * @param list<non-empty-list<TextFragment>> $rows
     *
     * @return list<non-empty-list<TextFragment>>
     */
    private static function cutAtColumns(array $rows, Region $region): array
    {
        $rowsOfColumns = array_fill(0, count($region->columns), []);

        foreach ($rows as $row) {
            $piecesOfColumns = [];

            foreach ($row as $fragment) {
                $piecesOfColumns[self::findColumnOf($fragment, $region)][] = $fragment;
            }

            foreach ($piecesOfColumns as $columnIndex => $pieces) {
                $rowsOfColumns[$columnIndex][] = $pieces;
            }
        }

        return array_merge(...$rowsOfColumns);
    }

    /**
     * A fragment belongs to the last column whose left edge it reaches (every fragment of a column starts at or right
     * of the left edge that was measured from it).
     */
    private static function findColumnOf(TextFragment $fragment, Region $region): int
    {
        $index = 0;

        foreach ($region->columns as $columnIndex => $column) {
            if ($fragment->left >= $column['left']) {
                $index = $columnIndex;
            }
        }

        return $index;
    }
}
