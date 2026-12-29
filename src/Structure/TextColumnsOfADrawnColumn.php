<?php

declare(strict_types=1);

namespace PdfReader\Structure;

use PdfReader\Layout\LayoutLine;

/**
 * The columns that the text shows inside one drawn column of a grid: an amount and its percentage, a label and its number.
 *
 * The sign is a gap at the same place from cell to cell. It parts the column when
 * - every line of a cell stands on both sides of it, in two cells or more. One line of several is no column: the factor
 *   beside a bracket of three lines (arxiv-resnet p5), the first line of an item in a list; and
 * - from the first of these cells on, no line reaches over the place and none stands on its right side only: such lines
 *   are running text, or the wrapped text of a numbered list. A label without a number stands on the left side.
 *
 * What stands above the first of these cells is the header; a label there may stand over several columns.
 *
 * @internal Helper of ColumnsOfTheText, not part of the public API.
 */
final class TextColumnsOfADrawnColumn
{
    private const int MIN_PARTED_CELLS = 2;

    /**
     * @param array<int, non-empty-list<LayoutLine>> $linesOfCells the lines of each cell with text, from top to bottom
     *
     * @return list<float> the places, in pixels, at which the text parts the column; ascending
     */
    public static function edges(array $linesOfCells): array
    {
        $piecesOfCells = array_map(static fn(array $lines): array => array_map(PiecesOfALine::of(...), $lines), array_values($linesOfCells));

        return array_values(array_filter(
            self::findPlacesOfGaps(array_merge(...$piecesOfCells)),
            static fn(float $place): bool => self::isBetweenColumns($place, $piecesOfCells),
        ));
    }

    /**
     * Gaps that share a place are one: its place is the middle of what they share.
     *
     * @param list<PiecesOfALine> $lines
     *
     * @return list<float> ascending
     */
    private static function findPlacesOfGaps(array $lines): array
    {
        $gaps = array_merge(...array_map(static fn(PiecesOfALine $pieces): array => $pieces->gaps(), $lines));
        usort($gaps, static fn(array $a, array $b): int => $a['right'] <=> $b['right']);
        $places = [];

        while ($gaps !== []) {
            ['left' => $start, 'right' => $end] = $gaps[0];
            $others = [];

            foreach ($gaps as $gap) {
                if ($gap['left'] < $end) {
                    $start = max($start, $gap['left']);
                } else {
                    $others[] = $gap;
                }
            }

            $places[] = ($start + $end) / 2;
            $gaps = $others;
        }

        return $places;
    }

    /**
     * @param list<non-empty-list<PiecesOfALine>> $piecesOfCells
     */
    private static function isBetweenColumns(float $place, array $piecesOfCells): bool
    {
        $isParted = static fn(array $lines): bool => array_all($lines, static fn(PiecesOfALine $pieces): bool => $pieces->hasAGapAt($place));
        $partedCells = array_filter($piecesOfCells, $isParted);

        if (count($partedCells) < self::MIN_PARTED_CELLS) {
            return false;
        }

        return array_all(
            array_merge(...array_slice($piecesOfCells, array_key_first($partedCells))),
            static fn(PiecesOfALine $pieces): bool => $pieces->hasAGapAt($place) || $pieces->endsBefore($place),
        );
    }
}
