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
    /** A fragment that starts more than this right of the edge where most rows of a table end may be a footnote reference. */
    private const float MARGIN_GAP_IN_PIXELS = 6.0;

    /** A footnote reference is this narrow or narrower: a number is 4 pixels wide, two ("1 2") about 20 (zoom 1.5). */
    private const float MAX_REFERENCE_WIDTH_IN_PIXELS = 25.0;

    /** A footnote reference is set at most this high compared with the text of its table (8 to 10 in the budget tables). */
    private const float MAX_REFERENCE_HEIGHT_SHARE = 0.85;

    /** The number of a footnote, several of them, or asterisks. */
    private const string REFERENCE_PATTERN = '/^(\d{1,2}([,.]?\s?\d{1,2})*|\*{1,3})$/';

    /**
     * @param list<Region> $regions the regions of the page as ColumnAnalysis returns them
     * @param array<int, true> $droppedFragmentIds object ids of the fragments that are no text of the page (the labels
     *                                             of its margin); the regions were measured with them
     *
     * @return list<non-empty-list<TextFragment>>
     */
    public static function of(PageFragments $page, array $regions, array $droppedFragmentIds = []): array
    {
        $rows = self::ofPage($page, $regions);

        if ($droppedFragmentIds === []) {
            return $rows;
        }

        $isKept = static fn(TextFragment $fragment): bool => !isset($droppedFragmentIds[spl_object_id($fragment)]);
        $keptRows = array_map(static fn(array $row): array => array_values(array_filter($row, $isKept)), $rows);

        return array_values(array_filter($keptRows, static fn(array $row): bool => $row !== []));
    }

    /**
     * @param list<Region> $regions
     *
     * @return list<non-empty-list<TextFragment>>
     */
    private static function ofPage(PageFragments $page, array $regions): array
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
     * The x of the gutter that ColumnAnalysis cut the page at (the same that cut the rows of its regions); null for a
     * page that is no spread.
     *
     * @param list<Region> $regions
     */
    private static function findGutterOfSpread(array $regions): ?float
    {
        foreach ($regions as $region) {
            if ($region->spreadGutterX !== null) {
                return $region->spreadGutterX;
            }
        }

        return null;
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

        foreach (FragmentRows::of($fragments) as $rowIndex => $row) {
            $regionIndex = self::findRegionOf($rowIndex, $regions);

            if ($regionIndex === null) {
                $rowsOutsideRegions[] = $row;
            } else {
                $rowsOfRegions[$regionIndex][] = $row;
            }
        }

        $rows = [];
        $referenceRows = [];

        foreach ($regions as $index => $region) {
            if ($region->kind === RegionKind::Table) {
                [$bodyRows, $references] = self::cutOffReferences($rowsOfRegions[$index]);
                array_push($rows, ...$bodyRows);
                array_push($referenceRows, ...$references);
                continue;
            }

            array_push($rows, ...($region->kind === RegionKind::TextColumns ? self::cutAtColumns($rowsOfRegions[$index], $region) : $rowsOfRegions[$index]));
        }

        // The references of the tables come after all rows of the page half, so that they never cut a table.
        array_push($rows, ...$referenceRows);

        // Rows that lie in no region cannot happen for regions measured from the same fragments; they are kept whole.
        array_push($rows, ...$rowsOutsideRegions);

        return $rows;
    }

    /**
     * The footnote references in the right margin of a table (a small number behind a row) leave their rows: they lie
     * right of the edge where most rows of the table end, and they would spoil the columns of the rows of the table.
     * Everything else right of that edge is a cell, for example a column of values that only few rows fill.
     *
     * @param list<non-empty-list<TextFragment>> $rows
     *
     * @return array{list<non-empty-list<TextFragment>>, list<non-empty-list<TextFragment>>} the rows of the table and the references
     */
    private static function cutOffReferences(array $rows): array
    {
        if ($rows === []) {
            return [[], []];
        }

        $bodyRight = self::findMedianOf(array_map(static fn(array $row): float => max(array_map(static fn(TextFragment $fragment): float => $fragment->right, $row)), $rows));
        $textHeight = self::findMedianOf(array_map(static fn(TextFragment $fragment): float => $fragment->height, array_merge(...$rows)));
        $bodyRows = [];
        $referenceRows = [];

        $isReference = static fn(TextFragment $fragment): bool => $fragment->left > $bodyRight + self::MARGIN_GAP_IN_PIXELS
            && $fragment->right - $fragment->left <= self::MAX_REFERENCE_WIDTH_IN_PIXELS
            && $fragment->height <= self::MAX_REFERENCE_HEIGHT_SHARE * $textHeight
            && preg_match(self::REFERENCE_PATTERN, $fragment->text) === 1;

        foreach ($rows as $row) {
            $body = array_values(array_filter($row, static fn(TextFragment $fragment): bool => !$isReference($fragment)));
            $references = array_values(array_filter($row, $isReference));

            if ($body === [] || $references === []) {
                $bodyRows[] = $row;
                continue;
            }

            $bodyRows[] = $body;
            $referenceRows[] = $references;
        }

        return [$bodyRows, $referenceRows];
    }

    /**
     * @param non-empty-list<float> $values
     */
    private static function findMedianOf(array $values): float
    {
        sort($values);

        return $values[intdiv(count($values), 2)];
    }

    /**
     * @param list<Region> $regions
     */
    private static function findRegionOf(int $rowIndex, array $regions): ?int
    {
        foreach ($regions as $index => $region) {
            if ($rowIndex >= $region->firstRow && $rowIndex < $region->firstRow + $region->rowCount) {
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
