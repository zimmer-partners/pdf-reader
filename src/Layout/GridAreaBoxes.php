<?php

declare(strict_types=1);

namespace PdfReader\Layout;

/**
 * The rectangles around the areas that the edges of a grid part. An area that is no rectangle has another box drawn in it
 * (a marker that touches a line of its cell, a field in the corner of a column): the rectangle around it holds that box too,
 * and rectangles that overlap are one.
 *
 * @internal Helper of the drawn grid lattice, not part of the public API.
 */
final class GridAreaBoxes
{
    /** @var array<int, array{top: int, left: int, bottom: int, right: int}> by number: the first and last row and column */
    private array $boxes = [];

    /** @var array<int, array<int, int>> by row and column: the number of the box that the area of the place belongs to */
    private array $numberAt = [];

    /**
     * @param non-empty-list<array{int, int}> $places the places of one area, by row and column
     */
    public function addAreaOf(array $places): void
    {
        $rows = array_column($places, 0);
        $columns = array_column($places, 1);
        $number = count($this->boxes);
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
    public function joinOverlapping(): array
    {
        foreach (array_keys($this->boxes) as $number) {
            $this->growOverTheBoxesItReaches($number);
        }

        $boxes = array_values($this->boxes);
        usort($boxes, static fn(array $a, array $b): int => [$a['top'], $a['left']] <=> [$b['top'], $b['left']]);

        return $boxes;
    }

    /**
     * @param int $number also of a box that another one has taken in; there is nothing to do for it
     */
    private function growOverTheBoxesItReaches(int $number): void
    {
        while (isset($this->boxes[$number])) {
            $box = $this->boxes[$number];

            foreach ($this->numbersOfTheOthersIn($box, $number) as $other) {
                $this->boxes[$number] = $this->boxAroundBoth($this->boxes[$number], $this->boxes[$other]);
                unset($this->boxes[$other]);
            }

            for ($row = $box['top']; $row <= $box['bottom']; ++$row) {
                for ($column = $box['left']; $column <= $box['right']; ++$column) {
                    $this->numberAt[$row][$column] = $number;
                }
            }

            if ($this->boxes[$number] === $box) {
                return;
            }
        }
    }

    /**
     * @param array{top: int, left: int, bottom: int, right: int} $box
     *
     * @return list<int>
     */
    private function numbersOfTheOthersIn(array $box, int $number): array
    {
        $isInTheBox = [];

        for ($row = $box['top']; $row <= $box['bottom']; ++$row) {
            for ($column = $box['left']; $column <= $box['right']; ++$column) {
                $isInTheBox[$this->numberAt[$row][$column]] = true;
            }
        }

        unset($isInTheBox[$number]);

        return array_keys(array_intersect_key($isInTheBox, $this->boxes));
    }

    /**
     * @param array{top: int, left: int, bottom: int, right: int} $box
     * @param array{top: int, left: int, bottom: int, right: int} $other
     *
     * @return array{top: int, left: int, bottom: int, right: int}
     */
    private function boxAroundBoth(array $box, array $other): array
    {
        return [
            'top' => min($box['top'], $other['top']),
            'left' => min($box['left'], $other['left']),
            'bottom' => max($box['bottom'], $other['bottom']),
            'right' => max($box['right'], $other['right']),
        ];
    }
}
