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
 * - from the first of these cells on, no line reaches over the place, and none stands on its right side beside a line on
 *   its left: such lines are running text, or the wrapped text of a numbered list. A cell may stand on one side as a whole:
 *   a label without a number, a total without a code.
 *
 * The first of these cells begins the body. What stands above it is the header; a label there may stand over several columns.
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
     * @param array<int, non-empty-list<LayoutLine>> $linesOfCells the lines of each cell with text, from top to bottom
     * @param non-empty-list<float>                  $edges        those that edges() finds in these cells
     *
     * @return int the key of the first cell of the body: the first one that the text parts at one of the edges
     */
    public static function findFirstCellOfTheBody(array $linesOfCells, array $edges): int
    {
        $piecesOfCells = array_map(static fn(array $lines): array => array_map(PiecesOfALine::of(...), $lines), $linesOfCells);

        return min(array_map(static fn(float $edge): int => array_key_first(self::findCellsWithAGapInEveryLine($edge, $piecesOfCells)) ?? 0, $edges));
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
        $partedCells = self::findCellsWithAGapInEveryLine($place, $piecesOfCells);

        if (count($partedCells) < self::MIN_PARTED_CELLS) {
            return false;
        }

        return array_all(
            array_slice($piecesOfCells, array_key_first($partedCells)),
            static fn(array $lines): bool => array_all($lines, static fn(PiecesOfALine $pieces): bool => $pieces->hasAGapAt($place) || $pieces->isLeftOf($place))
                || array_all($lines, static fn(PiecesOfALine $pieces): bool => $pieces->isRightOf($place)),
        );
    }

    /**
     * @param array<int, non-empty-list<PiecesOfALine>> $piecesOfCells
     *
     * @return array<int, non-empty-list<PiecesOfALine>> by the same keys
     */
    private static function findCellsWithAGapInEveryLine(float $place, array $piecesOfCells): array
    {
        return array_filter($piecesOfCells, static fn(array $lines): bool => array_all($lines, static fn(PiecesOfALine $pieces): bool => $pieces->hasAGapAt($place)));
    }
}
