<?php

declare(strict_types=1);

namespace PdfReader\Layout;

/**
 * The rows and columns that the edges of one structure draw, and the cells between them. The frame around all edges of
 * the structure closes the open rim: a cell that only the frame closes on some side is not enclosed.
 *
 * @internal Helper of the drawn grid finder, not part of the public API.
 */
final readonly class DrawnGridLattice
{
    /**
     * @param non-empty-list<float>        $columnEdges       in points, ascending
     * @param non-empty-list<float>        $rowEdges          in points, ascending
     * @param array<int, array<int, true>> $edgesBesideAPlace by row and by column edge: whether an edge runs along the row there
     * @param array<int, array<int, true>> $edgesAboveAPlace  by row edge and by column: whether an edge runs along the column there
     * @param list<array{float, float}>    $freeEndsDown      the ends of vertical edges inside a row, on no other edge: x and y
     * @param list<array{float, float}>    $freeEndsAcross    those of horizontal edges inside a column: x and y
     */
    private function __construct(
        public array $columnEdges,
        public array $rowEdges,
        private array $edgesBesideAPlace,
        private array $edgesAboveAPlace,
        public array $freeEndsDown,
        public array $freeEndsAcross,
    ) {}

    /**
     * @param non-empty-list<DrawnEdge> $horizontal         the edges of one structure
     * @param non-empty-list<DrawnEdge> $vertical
     * @param float                     $doubleLineDistance edges side by side at most this far apart are the two lines of a double line
     * @param float                     $meetingDistance    an edge that ends this close to another one reaches it
     * @param int                       $maxPlaces          rows times columns
     *
     * @return ?self null for more places than the limit
     */
    public static function of(array $horizontal, array $vertical, float $doubleLineDistance, float $meetingDistance, int $maxPlaces): ?self
    {
        $columnEdges = self::placesOf($vertical, $horizontal, $doubleLineDistance);
        $rowEdges = self::placesOf($horizontal, $vertical, $doubleLineDistance);

        if ((count($columnEdges) - 1) * (count($rowEdges) - 1) > $maxPlaces) {
            return null;
        }

        $edgesBesideAPlace = [];
        $edgesAboveAPlace = [];

        foreach ($vertical as $edge) {
            $columnEdge = self::nearestPlace($columnEdges, $edge->position);

            foreach (self::stretchesAlong($edge, $rowEdges, $meetingDistance) as $row) {
                $edgesBesideAPlace[$row][$columnEdge] = true;
            }
        }

        foreach ($horizontal as $edge) {
            $rowEdge = self::nearestPlace($rowEdges, $edge->position);

            foreach (self::stretchesAlong($edge, $columnEdges, $meetingDistance) as $column) {
                $edgesAboveAPlace[$rowEdge][$column] = true;
            }
        }

        return new self(
            $columnEdges,
            $rowEdges,
            $edgesBesideAPlace,
            $edgesAboveAPlace,
            array_map(static fn(DrawnEdge $end): array => [$end->position, $end->start], self::findFreeEnds($vertical, $rowEdges, $horizontal, $meetingDistance)),
            array_map(static fn(DrawnEdge $end): array => [$end->start, $end->position], self::findFreeEnds($horizontal, $columnEdges, $vertical, $meetingDistance)),
        );
    }

    /**
     * @return list<DrawnGridCell> by their first row and column; they cover the grid. GridAreaBoxes says how an area is read
     *                             that has other areas in it.
     */
    public function cells(): array
    {
        $areaBoxes = new GridAreaBoxes();

        for ($row = 0; $row < count($this->rowEdges) - 1; ++$row) {
            for ($column = 0; $column < count($this->columnEdges) - 1; ++$column) {
                if (!$areaBoxes->isInAnArea($row, $column)) {
                    $areaBoxes->addAreaOf($this->areaAround($row, $column));
                }
            }
        }

        return array_map($this->cellOf(...), $areaBoxes->findCellBoxes());
    }

    /**
     * @return ?DrawingBox in points; null for edges that enclose no cell or draw more than one
     */
    public function findItsOnlyCell(): ?DrawingBox
    {
        if (count($this->columnEdges) !== 2 || count($this->rowEdges) !== 2 || !$this->isEnclosed(0, 0, 1, 1)) {
            return null;
        }

        return new DrawingBox($this->columnEdges[0], $this->rowEdges[0], $this->columnEdges[1], $this->rowEdges[1]);
    }

    /**
     * The places of the edges of one direction, with the ends of the crossing edges where these reach further.
     *
     * @param non-empty-list<DrawnEdge> $edges
     * @param non-empty-list<DrawnEdge> $crossingEdges
     *
     * @return non-empty-list<float>
     */
    private static function placesOf(array $edges, array $crossingEdges, float $doubleLineDistance): array
    {
        $positions = array_map(static fn(DrawnEdge $edge): float => $edge->position, $edges);
        sort($positions);
        $places = [];
        $sideBySide = [];

        foreach ($positions as $position) {
            if ($sideBySide !== [] && $position - $sideBySide[0] > $doubleLineDistance) {
                $places[] = array_sum($sideBySide) / count($sideBySide);
                $sideBySide = [];
            }

            $sideBySide[] = $position;
        }

        $places[] = array_sum($sideBySide) / count($sideBySide);
        $firstStart = min(array_map(static fn(DrawnEdge $edge): float => $edge->start, $crossingEdges));
        $lastEnd = max(array_map(static fn(DrawnEdge $edge): float => $edge->end, $crossingEdges));

        return [
            ...($firstStart < $places[0] - $doubleLineDistance ? [$firstStart] : []),
            ...$places,
            ...($lastEnd > $places[count($places) - 1] + $doubleLineDistance ? [$lastEnd] : []),
        ];
    }

    /**
     * @param non-empty-list<float> $places
     */
    private static function nearestPlace(array $places, float $position): int
    {
        [$low, $high] = [0, count($places) - 1];

        while ($low < $high) {
            $middle = intdiv($low + $high, 2);
            [$low, $high] = ($places[$middle] + $places[$middle + 1]) / 2 < $position ? [$middle + 1, $high] : [$low, $middle];
        }

        return $low;
    }

    /**
     * @param non-empty-list<float> $places
     *
     * @return list<int> the stretches between two neighbouring places that the edge runs along from end to end
     */
    private static function stretchesAlong(DrawnEdge $edge, array $places, float $meetingDistance): array
    {
        $stretches = [];

        for ($index = 0; $index < count($places) - 1; ++$index) {
            if ($edge->start <= $places[$index] + $meetingDistance && $edge->end >= $places[$index + 1] - $meetingDistance) {
                $stretches[] = $index;
            }
        }

        return $stretches;
    }

    /**
     * The ends of the edges that lie inside a row (or a column) of the grid: neither at the place of a crossing edge nor on one.
     *
     * @param non-empty-list<DrawnEdge> $edges
     * @param non-empty-list<float>     $places        of the crossing edges
     * @param non-empty-list<DrawnEdge> $crossingEdges
     *
     * @return list<DrawnEdge> each as an edge without a length
     */
    private static function findFreeEnds(array $edges, array $places, array $crossingEdges, float $meetingDistance): array
    {
        $ends = array_merge(...array_map(static fn(DrawnEdge $edge): array => [
            new DrawnEdge($edge->isHorizontal, $edge->position, $edge->start, $edge->start),
            new DrawnEdge($edge->isHorizontal, $edge->position, $edge->end, $edge->end),
        ], $edges));

        return array_values(array_filter($ends, static fn(DrawnEdge $end): bool
            => abs($places[self::nearestPlace($places, $end->start)] - $end->start) > $meetingDistance
            && !array_any($crossingEdges, static fn(DrawnEdge $crossing): bool => $end->isMeeting($crossing, $meetingDistance))));
    }

    /**
     * @return non-empty-list<array{int, int}> the places, by row and column, that no edge parts from the given one
     */
    private function areaAround(int $row, int $column): array
    {
        $area = [[$row, $column]];
        $isSeen = [$row => [$column => true]];

        for ($index = 0; $index < count($area); ++$index) {
            [$row, $column] = $area[$index];
            $neighbours = [
                [$row, $column - 1, isset($this->edgesBesideAPlace[$row][$column])],
                [$row, $column + 1, isset($this->edgesBesideAPlace[$row][$column + 1])],
                [$row - 1, $column, isset($this->edgesAboveAPlace[$row][$column])],
                [$row + 1, $column, isset($this->edgesAboveAPlace[$row + 1][$column])],
            ];

            foreach ($neighbours as [$nextRow, $nextColumn, $isParted]) {
                if (!$isParted && !isset($isSeen[$nextRow][$nextColumn]) && isset($this->rowEdges[$nextRow], $this->rowEdges[$nextRow + 1], $this->columnEdges[$nextColumn], $this->columnEdges[$nextColumn + 1])) {
                    $isSeen[$nextRow][$nextColumn] = true;
                    $area[] = [$nextRow, $nextColumn];
                }
            }
        }

        return $area;
    }

    /**
     * @param array{top: int, left: int, bottom: int, right: int} $box the first and last row and column
     */
    private function cellOf(array $box): DrawnGridCell
    {
        $rowCount = $box['bottom'] - $box['top'] + 1;
        $columnCount = $box['right'] - $box['left'] + 1;

        return new DrawnGridCell($box['top'], $box['left'], $rowCount, $columnCount, $this->isEnclosed($box['top'], $box['left'], $rowCount, $columnCount));
    }

    private function isEnclosed(int $firstRow, int $firstColumn, int $rowCount, int $columnCount): bool
    {
        for ($row = $firstRow; $row < $firstRow + $rowCount; ++$row) {
            if (!isset($this->edgesBesideAPlace[$row][$firstColumn], $this->edgesBesideAPlace[$row][$firstColumn + $columnCount])) {
                return false;
            }
        }

        for ($column = $firstColumn; $column < $firstColumn + $columnCount; ++$column) {
            if (!isset($this->edgesAboveAPlace[$firstRow][$column], $this->edgesAboveAPlace[$firstRow + $rowCount][$column])) {
                return false;
            }
        }

        return true;
    }
}
