<?php

declare(strict_types=1);

namespace PdfReader\Layout;

/**
 * Builds the rows of a page in reading order from the regions that ColumnAnalysis measured: the rows of a region of
 * text columns are cut at the measured column edges (all pieces of the first column come first, then those of the next
 * column), so that no line glues across a gutter. In a region that the evidence leaves unclear, the rows of a band are
 * cut as ColumnBandSplitter cuts them when sentences go on from line to line on both sides of the gutter (texts side
 * by side, read line by line they would be woven into each other); otherwise they stay whole, like the rows of every
 * other region (rows of a table). Of a double-page spread the rows of the left half come before those of the right half.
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

    /** The number of a footnote, several of them ("1, 2" or "1 2"), or asterisks; no decimal number. */
    private const string REFERENCE_PATTERN = '/^(\d{1,2}([,\s]\s?\d{1,2})*|\*{1,3})$/';

    /** A cell of numbers: digits and no letters ("F 2030" is a column heading). */
    private const string VALUE_PATTERN = '/^\P{L}*\d\P{L}*$/u';

    /** A line that starts with a small letter goes on a sentence of the line above it, unless that one has ended. */
    private const string CONTINUATION_PATTERN = '/^\p{Ll}/u';
    private const string SENTENCE_END_PATTERN = '/[.:;!?]$/';

    /** A line that starts no more than this left of the piece above it lies below that piece. */
    private const float SAME_START_TOLERANCE_IN_PIXELS = 4.0;

    /** A right edge that differs by no more than this is the same edge. */
    private const float SAME_EDGE_TOLERANCE_IN_PIXELS = 4.0;

    /**
     * @param list<Region> $regions the regions of the page as ColumnAnalysis returns them
     * @param array<int, true> $droppedFragmentIds object ids of the fragments that are no text of the page (the labels
     *                                             of its margin); the regions were measured with them
     *
     * @return list<non-empty-list<TextFragment>>
     */
    public static function of(PageFragments $page, array $regions, array $droppedFragmentIds = []): array
    {
        $gutterX = self::findGutterOfSpread($regions);

        if ($gutterX === null) {
            return self::ofHalf($page->fragments, $regions, $droppedFragmentIds);
        }

        $isInLeftHalf = static fn(TextFragment $fragment): bool => ($fragment->left + $fragment->right) / 2 < $gutterX;
        $leftRegions = array_values(array_filter($regions, static fn(Region $region): bool => $region->half === 'left'));
        $rightRegions = array_values(array_filter($regions, static fn(Region $region): bool => $region->half !== 'left'));

        return array_merge(
            self::ofHalf(array_values(array_filter($page->fragments, $isInLeftHalf)), $leftRegions, $droppedFragmentIds),
            self::ofHalf(array_values(array_filter($page->fragments, static fn(TextFragment $fragment): bool => !$isInLeftHalf($fragment))), $rightRegions, $droppedFragmentIds),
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
     * @param array<int, true> $droppedFragmentIds
     *
     * @return list<non-empty-list<TextFragment>>
     */
    private static function ofHalf(array $fragments, array $regions, array $droppedFragmentIds): array
    {
        $rowsOfRegions = array_fill(0, count($regions), []);
        $rowsOutsideRegions = [];
        $isKept = static fn(TextFragment $fragment): bool => !isset($droppedFragmentIds[spl_object_id($fragment)]);

        // The regions count the rows of all fragments, so the dropped ones leave their rows only after the grouping.
        foreach (FragmentRows::of($fragments) as $rowIndex => $row) {
            $regionIndex = self::findRegionOf($rowIndex, $regions);
            $row = array_values(array_filter($row, $isKept));

            if ($row === []) {
                continue;
            }

            if ($regionIndex === null) {
                $rowsOutsideRegions[] = $row;
            } else {
                $rowsOfRegions[$regionIndex][] = $row;
            }
        }

        $rows = [];

        foreach ($regions as $index => $region) {
            array_push($rows, ...match ($region->kind) {
                RegionKind::Table => self::markReferences($rowsOfRegions[$index]),
                RegionKind::TextColumns => self::cutAtColumns($rowsOfRegions[$index], $region),
                RegionKind::Unclear => self::cutWhereSentencesGoOn($rowsOfRegions[$index]),
                default => $rowsOfRegions[$index],
            });
        }

        // Rows that lie in no region cannot happen for regions measured from the same fragments; they are kept whole.
        array_push($rows, ...$rowsOutsideRegions);

        return $rows;
    }

    /**
     * Marks the footnote references in the right margin of a table (a small number behind a row): they lie right of the
     * edge where most rows of the table end, and they are no column of the table's values. They stay in their rows.
     * Everything else right of that edge is a cell, for example a column of values that only few rows fill.
     *
     * @param list<non-empty-list<TextFragment>> $rows
     *
     * @return list<non-empty-list<TextFragment>>
     */
    private static function markReferences(array $rows): array
    {
        if ($rows === []) {
            return [];
        }

        $textHeight = self::findMedianOf(array_map(static fn(TextFragment $fragment): float => $fragment->height, array_merge(...$rows)));
        $looksLikeAReference = static fn(TextFragment $fragment): bool => $fragment->right - $fragment->left <= self::MAX_REFERENCE_WIDTH_IN_PIXELS
            && preg_match(self::REFERENCE_PATTERN, $fragment->text) === 1;
        $fragments = array_merge(...$rows);
        // A reference is set smaller than the text, or it stands in a column of references of its own.
        $isSetApart = static fn(TextFragment $fragment): bool => $fragment->height <= self::MAX_REFERENCE_HEIGHT_SHARE * $textHeight
            || self::standsInAColumnOfReferences($fragment, $fragments, $looksLikeAReference);
        $isReference = static fn(TextFragment $fragment): bool => $looksLikeAReference($fragment) && $isSetApart($fragment);
        $rightEdges = [];

        foreach ($rows as $row) {
            // Short values of the text's own size count here: they end where the columns of the table end.
            $others = array_filter($row, static fn(TextFragment $fragment): bool => !$isReference($fragment));

            if ($others !== []) {
                $rightEdges[] = max(array_map(static fn(TextFragment $fragment): float => $fragment->right, $others));
            }
        }

        if ($rightEdges === []) {
            return $rows;
        }

        $bodyRight = self::findMedianOf($rightEdges);

        return array_map(static fn(array $row): array => array_map(
            static fn(TextFragment $fragment): TextFragment => $isReference($fragment) && $fragment->left > $bodyRight + self::MARGIN_GAP_IN_PIXELS
                ? $fragment->asMarginReference()
                : $fragment,
            $row,
        ), $rows);
    }

    /**
     * Whether the fragments that end where this one ends number the notes: no value ends there, and their numbers count
     * on from one to the next (a new table may start again at 1). The values of a last column, however small, repeat and
     * jump.
     *
     * @param list<TextFragment> $fragments the fragments of the table from top to bottom
     * @param \Closure(TextFragment): bool $looksLikeAReference
     */
    private static function standsInAColumnOfReferences(TextFragment $fragment, array $fragments, \Closure $looksLikeAReference): bool
    {
        $numbers = [];

        foreach ($fragments as $other) {
            if (abs($other->right - $fragment->right) > self::SAME_EDGE_TOLERANCE_IN_PIXELS) {
                continue;
            }

            if ($looksLikeAReference($other)) {
                preg_match_all('/\d+/', $other->text, $matches);
                array_push($numbers, ...array_map('intval', $matches[0]));
            } elseif (preg_match(self::VALUE_PATTERN, $other->text) === 1) {
                return false;
            }
        }

        for ($i = 1; $i < count($numbers); ++$i) {
            $startsAgain = $numbers[$i] === 1 && $numbers[$i - 1] > 1;

            if ($numbers[$i] !== $numbers[$i - 1] + 1 && !$startsAgain) {
                return false;
            }
        }

        return count($numbers) > 1 || $numbers === [1];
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
     * @param list<non-empty-list<TextFragment>> $rows
     *
     * @return list<non-empty-list<TextFragment>>
     */
    private static function cutWhereSentencesGoOn(array $rows): array
    {
        return (new ColumnBandSplitter())->split(
            $rows,
            static fn(array $left, array $right): bool => self::holdsASentenceThatGoesOn($left) && self::holdsASentenceThatGoesOn($right),
        );
    }

    /**
     * Whether a sentence goes on from one line to the next: the next line starts with a small letter below a piece of the
     * row above that has not ended its sentence (also indented below it, as under a list item). Rows of values and labels
     * have no such lines.
     *
     * @param list<non-empty-list<TextFragment>> $rows
     */
    private static function holdsASentenceThatGoesOn(array $rows): bool
    {
        for ($index = 1; $index < count($rows); ++$index) {
            foreach ($rows[$index] as $fragment) {
                if (preg_match(self::CONTINUATION_PATTERN, $fragment->text) !== 1) {
                    continue;
                }

                if (array_any($rows[$index - 1], static fn(TextFragment $above): bool => $above->left <= $fragment->left + self::SAME_START_TOLERANCE_IN_PIXELS
                    && $above->right >= $fragment->left
                    && preg_match(self::SENTENCE_END_PATTERN, $above->text) !== 1)) {
                    return true;
                }
            }
        }

        return false;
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
