<?php

declare(strict_types=1);

namespace PdfReader\Layout;

/**
 * Finds the grids among the cells that a page draws one by one, each with a frame or a tint of its own and joined to
 * nothing by an edge. Cells with the same top and bottom are a row, those with the same left and right side a column; two
 * rows and two columns or more that hang together through their cells are a grid (CellsInRowsAndColumns), unless something
 * is drawn between the cells: boxes joined by lines or arrows are a diagram.
 *
 * @internal Helper of the drawn grid finder, not part of the public API.
 */
final class CellsDrawnApartFinder
{
    /** Two sides at most this far apart lie on one line; what reaches no further over a side does not cross it. */
    private const SAME_LINE_POINTS = 1.5;

    /**
     * @param list<DrawingBox> $cells     in points
     * @param int              $maxPlaces rows times columns; a group with more is no grid
     *
     * @return list<DrawnGrid>
     */
    public function find(array $cells, DrawnShapes $shapes, int $pageIndex, int $maxPlaces): array
    {
        $grids = [];

        foreach ($this->groupCellsThatLineUp($cells) as $group) {
            $isBetweenItsCells = static fn(DrawingBox $shape): bool => $group->isBetweenTheCells($shape, self::SAME_LINE_POINTS);

            if ($group->isInRowsAndColumns($maxPlaces) && !array_any($shapes->boxes, $isBetweenItsCells)) {
                $grids[] = $group->buildGrid($pageIndex, $shapes->pageWidth, $shapes->pageHeight);
            }
        }

        return $grids;
    }

    /**
     * @param list<DrawingBox> $cells
     *
     * @return list<CellsInRowsAndColumns> the cells that share a row or a column, also through others
     */
    private function groupCellsThatLineUp(array $cells): array
    {
        $rowOf = $this->nameStretches(array_column($cells, 'top'), array_column($cells, 'bottom'));
        $columnOf = $this->nameStretches(array_column($cells, 'left'), array_column($cells, 'right'));
        $byRow = $this->collectIndexesByName($rowOf);
        $byColumn = $this->collectIndexesByName($columnOf);
        $groups = [];
        $isGrouped = [];

        foreach (array_keys($cells) as $first) {
            $group = [];
            $waiting = isset($isGrouped[$first]) ? [] : [$first];

            while (($index = array_pop($waiting)) !== null) {
                if (!isset($isGrouped[$index])) {
                    $isGrouped[$index] = true;
                    $group[] = ['box' => $cells[$index], 'row' => $rowOf[$index], 'column' => $columnOf[$index]];
                    array_push($waiting, ...$byRow[$rowOf[$index]] ?? [], ...$byColumn[$columnOf[$index]] ?? []);
                    unset($byRow[$rowOf[$index]], $byColumn[$columnOf[$index]]);
                }
            }

            if ($group !== []) {
                $groups[] = CellsInRowsAndColumns::of($group);
            }
        }

        return $groups;
    }

    /**
     * @param list<string> $names
     *
     * @return array<string, non-empty-list<int>>
     */
    private function collectIndexesByName(array $names): array
    {
        $indexes = [];

        foreach ($names as $index => $name) {
            $indexes[$name][] = $index;
        }

        return $indexes;
    }

    /**
     * @param list<float> $starts
     * @param list<float> $ends   at the same indexes
     *
     * @return list<string> the same name for the stretches that start on one line and end on one line
     */
    private function nameStretches(array $starts, array $ends): array
    {
        return array_map(static fn(int $start, int $end): string => $start . '-' . $end, $this->numberLines($starts), $this->numberLines($ends));
    }

    /**
     * @param list<float> $positions
     *
     * @return list<int> the number of the line that each position lies on
     */
    private function numberLines(array $positions): array
    {
        asort($positions);
        $numbers = [];
        $first = -INF;
        $number = 0;

        foreach ($positions as $index => $position) {
            if ($position - $first > self::SAME_LINE_POINTS) {
                $first = $position;
                ++$number;
            }

            $numbers[$index] = $number;
        }

        ksort($numbers);

        return array_values($numbers);
    }
}
