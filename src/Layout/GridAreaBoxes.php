<?php

declare(strict_types=1);

namespace PdfReader\Layout;

/**
 * The rectangles that the areas between the edges of a grid are read as. An area that is no rectangle has other areas in
 * the rectangle around it, and what these are decides how it is read:
 *
 * - A box in a cell (a marker that touches a line of its cell, a field in the corner of a column) is a part of the cell:
 *   the rectangle holds both. So are several of them under each other, one for each line of the cell. Two such rectangles
 *   that overlap are one.
 * - Cells inside a common frame stand side by side. They stay cells, and the area around them is cut at every line of the
 *   grid, so that a text in it still has a cell.
 *
 * @internal Helper of the drawn grid lattice, not part of the public API.
 */
final class GridAreaBoxes
{
    /** @var array<int, non-empty-list<array{int, int}>> by number: the places of the area by row and column */
    private array $areas = [];

    /** @var array<int, array{top: int, left: int, bottom: int, right: int}> by number: the first and last row and column */
    private array $boxes = [];

    /** @var array<int, array<int, int>> by row and column: the number of the area that the place belongs to */
    private array $numberAt = [];

    /**
     * @param non-empty-list<array{int, int}> $places the places of one area, by row and column
     */
    public function addAreaOf(array $places): void
    {
        $rows = array_column($places, 0);
        $columns = array_column($places, 1);
        $number = count($this->areas);
        $this->areas[$number] = $places;
        $this->boxes[$number] = ['top' => min($rows), 'left' => min($columns), 'bottom' => max($rows), 'right' => max($columns)];

        foreach ($places as [$row, $column]) {
            $this->numberAt[$row][$column] = $number;
        }
    }

    public function isInAnArea(int $row, int $column): bool
    {
        return isset($this->numberAt[$row][$column]);
    }

    /**
     * To be asked when every place of the grid is in an area.
     *
     * @return list<array{top: int, left: int, bottom: int, right: int}> from top to bottom and from left to right; together
     *                                                                   they cover the grid, and none overlaps another
     */
    public function findCellBoxes(): array
    {
        $joinedBoxes = [];
        $joinedBoxOf = []; // by the number of an area: the index of the joined box that holds it

        foreach (array_keys($this->areas) as $number) {
            $box = isset($joinedBoxOf[$number]) || $this->isARectangle($number) ? null : $this->joinWithTheBoxesInIt($number);

            if ($box !== null) {
                [$box, $numbers] = $this->joinWithEarlierBoxes($box, $joinedBoxes, $joinedBoxOf);
                $joinedBoxes = array_diff_key($joinedBoxes, array_flip(array_intersect_key($joinedBoxOf, $numbers)));
                $joinedBoxes[$number] = $box;
                $joinedBoxOf = array_fill_keys(array_keys($numbers), $number) + $joinedBoxOf;
            }
        }

        $boxes = array_values($joinedBoxes);

        foreach (array_diff_key($this->areas, $joinedBoxOf) as $number => $places) {
            array_push($boxes, ...$this->isARectangle($number) ? [$this->boxes[$number]] : array_map(self::boxOfThePlace(...), $places));
        }

        usort($boxes, static fn(array $a, array $b): int => [$a['top'], $a['left']] <=> [$b['top'], $b['left']]);

        return $boxes;
    }

    private function isARectangle(int $number): bool
    {
        $box = $this->boxes[$number];

        return count($this->areas[$number]) === ($box['bottom'] - $box['top'] + 1) * ($box['right'] - $box['left'] + 1);
    }

    /**
     * @param array{int, int} $place
     *
     * @return array{top: int, left: int, bottom: int, right: int}
     */
    private static function boxOfThePlace(array $place): array
    {
        return ['top' => $place[0], 'left' => $place[1], 'bottom' => $place[0], 'right' => $place[1]];
    }

    /**
     * The rectangle around the area and all areas that it reaches, until it reaches no other one.
     *
     * @return array{top: int, left: int, bottom: int, right: int}|null null when the areas in it are cells
     */
    private function joinWithTheBoxesInIt(int $number): ?array
    {
        $box = $this->boxes[$number];

        do {
            $before = $box;
            $others = array_diff_key(array_intersect_key($this->boxes, $this->findNumbersIn($box)), [$number => true]);

            if (self::standSideBySide($others)) {
                return null;
            }

            $box = self::boxAround([$box, ...$others]);
        } while ($box !== $before);

        return $box;
    }

    /**
     * Two joined rectangles overlap when both hold the same area. The rectangle around them holds all areas that it reaches.
     *
     * @param array{top: int, left: int, bottom: int, right: int}             $box
     * @param array<int, array{top: int, left: int, bottom: int, right: int}> $earlierBoxes
     * @param array<int, int>                                                 $earlierBoxOf by the number of an area: the
     *                                                                                      index of the box that holds it
     *
     * @return array{array{top: int, left: int, bottom: int, right: int}, array<int, true>} the box and the areas in it
     */
    private function joinWithEarlierBoxes(array $box, array $earlierBoxes, array $earlierBoxOf): array
    {
        do {
            $before = $box;
            $numbers = $this->findNumbersIn($box);
            $reachedBoxes = array_intersect_key($earlierBoxes, array_flip(array_intersect_key($earlierBoxOf, $numbers)));

            if ($reachedBoxes !== []) {
                $box = self::boxAround([$box, ...$reachedBoxes, ...array_intersect_key($this->boxes, $numbers)]);
            }
        } while ($box !== $before);

        return [$box, $numbers];
    }

    /**
     * @param array{top: int, left: int, bottom: int, right: int} $box
     *
     * @return array<int, true>
     */
    private function findNumbersIn(array $box): array
    {
        $numbers = [];

        for ($row = $box['top']; $row <= $box['bottom']; ++$row) {
            for ($column = $box['left']; $column <= $box['right']; ++$column) {
                $numbers[$this->numberAt[$row][$column]] = true;
            }
        }

        return $numbers;
    }

    /**
     * Whether two of the boxes share a row.
     *
     * @param array<int, array{top: int, left: int, bottom: int, right: int}> $boxes
     */
    private static function standSideBySide(array $boxes): bool
    {
        $isTaken = [];

        foreach ($boxes as $box) {
            for ($row = $box['top']; $row <= $box['bottom']; ++$row) {
                if (isset($isTaken[$row])) {
                    return true;
                }

                $isTaken[$row] = true;
            }
        }

        return false;
    }

    /**
     * @param non-empty-array<array{top: int, left: int, bottom: int, right: int}> $boxes
     *
     * @return array{top: int, left: int, bottom: int, right: int}
     */
    private static function boxAround(array $boxes): array
    {
        return [
            'top' => min(array_column($boxes, 'top')),
            'left' => min(array_column($boxes, 'left')),
            'bottom' => max(array_column($boxes, 'bottom')),
            'right' => max(array_column($boxes, 'right')),
        ];
    }
}
