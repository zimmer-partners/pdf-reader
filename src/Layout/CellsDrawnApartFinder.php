<?php

declare(strict_types=1);

namespace PdfReader\Layout;

/**
 * Finds the grids among the cells that a page draws one by one, each with a frame or a tint of its own and joined to
 * nothing by an edge. Cells with the same top and bottom are a row, those with the same left and right side a column; two
 * rows and two columns or more that hang together through their cells are a grid (CellsInRowsAndColumns), unless something
 * that can be seen is drawn between the cells: boxes joined by lines or arrows are a diagram, and a cell across several rows
 * or columns has no place in the grid.
 *
 * @internal Helper of the drawn grid finder, not part of the public API.
 */
final class CellsDrawnApartFinder
{
    /** Cells whose sides lie at most this far apart line up. */
    private const LINED_UP_POINTS = 1.5;

    /** What reaches at most this far over the side of a cell is still in it. */
    private const OVER_A_SIDE_POINTS = 1.5;

    /**
     * @param list<DrawingBox> $cells     in points
     * @param list<DrawnEdge>  $edges     all that can be seen on the page, also those of the cells
     * @param int              $maxPlaces rows times columns; a group with more is no grid
     *
     * @return list<DrawnGrid>
     */
    public function find(array $cells, array $edges, DrawnShapes $shapes, int $pageIndex, int $maxPlaces): array
    {
        $groups = array_filter($this->groupCellsThatLineUp($cells), static fn(CellsInRowsAndColumns $group): bool => $group->isInRowsAndColumns($maxPlaces));

        if ($groups === []) {
            return [];
        }

        // The boxes have the shapes of every form but no light ones; the edges are those of lines and rectangles in every colour.
        $edgeBoxes = array_map(static fn(DrawnEdge $edge): DrawingBox => $edge->box(), $edges);
        $drawn = new DrawingBoxIndex([...$shapes->boxes, ...$shapes->lightSlantedLines, ...$edgeBoxes], $shapes->pageHeight);
        $isApart = static fn(CellsInRowsAndColumns $group): bool => !array_any(
            $drawn->findBetween($group->top(), $group->bottom()),
            static fn(DrawingBox $shape): bool => $group->isBetweenTheCells($shape, self::OVER_A_SIDE_POINTS),
        );

        return array_values(array_map(
            static fn(CellsInRowsAndColumns $group): DrawnGrid => $group->buildGrid($pageIndex, $shapes->pageWidth, $shapes->pageHeight),
            array_filter($groups, $isApart),
        ));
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
            if ($position - $first > self::LINED_UP_POINTS) {
                $first = $position;
                ++$number;
            }

            $numbers[$index] = $number;
        }

        ksort($numbers);

        return array_values($numbers);
    }
}
