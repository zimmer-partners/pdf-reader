<?php

declare(strict_types=1);

namespace PdfReader\Layout;

/**
 * Groups the fragments of a page into rows: the fragments of one visible line have tops that differ by a few pixels.
 *
 * @internal Helper of the layout reader, not part of the public API.
 */
final class FragmentRows
{
    /** Fragments belong to one row when their centers are closer than this share of the smaller height. */
    private const SAME_ROW_TOLERANCE = 0.7;

    /**
     * @param list<TextFragment> $fragments
     *
     * @return list<non-empty-list<TextFragment>> the rows from top to bottom, each from left to right
     */
    public static function of(array $fragments): array
    {
        usort($fragments, static fn(TextFragment $a, TextFragment $b): int => [$a->top, $a->left] <=> [$b->top, $b->left]);

        $rows = [];

        foreach ($fragments as $fragment) {
            $lastRow = array_key_last($rows);

            if ($lastRow !== null && self::belongToOneRow($rows[$lastRow][0], $fragment)) {
                $rows[$lastRow][] = $fragment;
            } else {
                $rows[] = [$fragment];
            }
        }

        return array_map(static function (array $row): array {
            usort($row, static fn(TextFragment $a, TextFragment $b): int => $a->left <=> $b->left);

            return $row;
        }, $rows);
    }

    private static function belongToOneRow(TextFragment $first, TextFragment $other): bool
    {
        $smallerHeight = max(1.0, min($first->height, $other->height));

        return abs($first->centerHeight() - $other->centerHeight()) <= self::SAME_ROW_TOLERANCE * $smallerHeight;
    }
}
