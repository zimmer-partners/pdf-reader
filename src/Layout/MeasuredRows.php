<?php

declare(strict_types=1);

namespace PdfReader\Layout;

use PdfReader\Structure\AmountText;

/**
 * Builds the rows of a page in reading order from the regions that ColumnAnalysis measured: the rows of a region of
 * text columns are cut at the measured column edges (all pieces of the first column come first, then those of the next
 * column), so that no line glues across a gutter. The rows of a region that the evidence leaves unclear are read by
 * SideBySideTexts (texts side by side one after the other, rows of a table whole); the rows of every other region stay
 * whole. Of a double-page spread the rows of the left half come before those of the right half.
 *
 * @internal Helper of the layout reader, not part of the public API.
 */
final class MeasuredRows
{
    /**
     * A fragment that starts more than this right of the edge where most rows of a table end may be a footnote reference.
     * The values of a column end within 1 to 2 pixels of each other, the references of the finance plan tables start 4
     * pixels and more right of them (bl-afp-2027-2030 page 154: 5 pixels; no proof beyond the corpus).
     */
    private const float MARGIN_GAP_IN_PIXELS = 3.0;

    /**
     * A footnote reference is this narrow or narrower: a number is 4 to 6 pixels wide, two ("1 2") about 20 (zoom 1.5,
     * measured on the budget and finance plan tables of the corpus).
     */
    private const float MAX_REFERENCE_WIDTH_IN_PIXELS = 25.0;

    /** A footnote reference is set at most this high compared with the text of its table (8 to 10 in the budget tables). */
    private const float MAX_REFERENCE_HEIGHT_SHARE = 0.85;

    /**
     * A row has at most this many references in its margin: more single digits in a row are its values, only the
     * rightmost one is the note (bl-afp 2027, page 236: "3 2 8 3 2 4 2" are the figures of six years and the number of a note).
     */
    private const int MAX_REFERENCES_IN_A_ROW = 3;

    /** The number of a footnote, several of them ("1, 2", "1 2" or "1,2"), or asterisks. */
    private const string REFERENCE_PATTERN = '/^(\d{1,2}([,\s]\s?\d{1,2})*|\*{1,3})$/';

    /** A footnote at the foot of a page starts with its number and a text, in one fragment or two. */
    private const string FOOTNOTE_NUMBER_WITH_TEXT_PATTERN = '/^(\d{1,2})\s+[\p{L}«]/u';
    private const string FOOTNOTE_NUMBER_ALONE_PATTERN = '/^\d{1,2}$/';
    private const string FOOTNOTE_TEXT_PATTERN = '/^[\p{L}«]/u';

    /** A right edge that differs by no more than this is the same edge. The number columns of the corpus vary by 0 to 2. */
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
        $keptRows = [];
        $isKept = static fn(TextFragment $fragment): bool => !isset($droppedFragmentIds[spl_object_id($fragment)]);

        // The regions count the rows of all fragments, so the dropped ones leave their rows only after the grouping.
        foreach (FragmentRows::of($fragments) as $rowIndex => $row) {
            $regionIndex = self::findRegionOf($rowIndex, $regions);
            $row = array_values(array_filter($row, $isKept));

            if ($row === []) {
                continue;
            }

            $keptRows[$rowIndex] = $row;

            if ($regionIndex === null) {
                $rowsOutsideRegions[] = $row;
            } else {
                $rowsOfRegions[$regionIndex][] = $row;
            }
        }

        $rows = [];

        foreach ($regions as $index => $region) {
            array_push($rows, ...match ($region->kind) {
                RegionKind::Table, RegionKind::AmountGrid => self::markReferences($rowsOfRegions[$index], self::findFootnoteNumbersBelow($region, $keptRows)),
                RegionKind::TextColumns => self::cutAtColumns($rowsOfRegions[$index], $region),
                RegionKind::Unclear => SideBySideTexts::order($rowsOfRegions[$index]),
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
     * @param array<int, true> $footnoteNumbers the numbers of the footnotes below the table
     *
     * @return list<non-empty-list<TextFragment>>
     */
    private static function markReferences(array $rows, array $footnoteNumbers): array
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
            || self::standsInAColumnOfReferences($fragment, $fragments, $looksLikeAReference, $footnoteNumbers);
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

        $isInTheMargin = static fn(TextFragment $fragment): bool => $isReference($fragment) && $fragment->left > $bodyRight + self::MARGIN_GAP_IN_PIXELS;

        return array_map(static function (array $row) use ($isInTheMargin): array {
            $inTheMargin = array_filter($row, $isInTheMargin);
            // More than a few are figures; only the rightmost, the column of the notes, stays a reference.
            $references = count($inTheMargin) > self::MAX_REFERENCES_IN_A_ROW
                ? [max(array_map(static fn(TextFragment $fragment): float => $fragment->left, $inTheMargin))]
                : array_map(static fn(TextFragment $fragment): float => $fragment->left, $inTheMargin);

            return array_map(static fn(TextFragment $fragment): TextFragment => $isInTheMargin($fragment) && in_array($fragment->left, $references, true) ? $fragment->asMarginReference() : $fragment, $row);
        }, $rows);
    }

    /**
     * Whether the fragments that end where this one ends number the notes: no value ends there, and reading down, every
     * number is one seen before, the next one, or 1 (a new table starts again). A single number is a reference only with
     * a footnote of that number below the table. The values of a last column jump.
     *
     * @param list<TextFragment> $fragments the fragments of the table from top to bottom
     * @param \Closure(TextFragment): bool $looksLikeAReference
     * @param array<int, true> $footnoteNumbers the numbers of the footnotes below the table
     */
    private static function standsInAColumnOfReferences(TextFragment $fragment, array $fragments, \Closure $looksLikeAReference, array $footnoteNumbers): bool
    {
        $numbers = [];

        foreach ($fragments as $other) {
            if (abs($other->right - $fragment->right) > self::SAME_EDGE_TOLERANCE_IN_PIXELS) {
                continue;
            }

            if ($looksLikeAReference($other)) {
                preg_match_all('/\d+/', $other->text, $matches);
                array_push($numbers, ...array_map('intval', $matches[0]));
            } elseif (AmountText::isNumberWithoutLetters($other->text)) {
                return false;
            }
        }

        if (count($numbers) < 2) {
            return $numbers !== [] && isset($footnoteNumbers[$numbers[0]]);
        }

        return self::countsOnOrRepeats($numbers);
    }

    /**
     * @param non-empty-list<int> $numbers from top to bottom
     */
    private static function countsOnOrRepeats(array $numbers): bool
    {
        $seen = [];
        $highest = $numbers[0] - 1;

        foreach ($numbers as $number) {
            if ($number < 1 || (!isset($seen[$number]) && $number !== 1 && $number !== $highest + 1)) {
                return false;
            }

            $seen[$number] = true;
            $highest = max($highest, $number);
        }

        return true;
    }

    /**
     * @param array<int, non-empty-list<TextFragment>> $rows the rows of the page by their index
     *
     * @return array<int, true> the numbers that start a footnote below the region
     */
    private static function findFootnoteNumbersBelow(Region $region, array $rows): array
    {
        $numbers = [];

        foreach ($rows as $index => $row) {
            if ($index < $region->firstRow + $region->rowCount) {
                continue;
            }

            $first = trim($row[0]->text);

            if (preg_match(self::FOOTNOTE_NUMBER_WITH_TEXT_PATTERN, $first, $match) === 1) {
                $numbers[(int) $match[1]] = true;
            } elseif (isset($row[1]) && preg_match(self::FOOTNOTE_NUMBER_ALONE_PATTERN, $first) === 1 && preg_match(self::FOOTNOTE_TEXT_PATTERN, trim($row[1]->text)) === 1) {
                $numbers[(int) $first] = true;
            }
        }

        return $numbers;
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
