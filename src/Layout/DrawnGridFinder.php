<?php

declare(strict_types=1);

namespace PdfReader\Layout;

/**
 * Finds the grids that a page draws, from its painted shapes alone: the edges that can be seen (DrawnEdgeFinder), those of
 * them that meet as one structure, and the cells they enclose (DrawnGridLattice). A structure of two enclosed cells or more
 * is a grid; those of a single cell are one together where they line up (CellsDrawnApartFinder). It is not asked what
 * stands in a cell, nor how high or wide one is.
 *
 * @internal Helper of the vector graphics reader, not part of the public API.
 */
final class DrawnGridFinder
{
    /** An edge that ends this close to another one meets it. */
    public const MEETING_DISTANCE_POINTS = 2.0;

    /** Edges side by side at most this far apart are the two lines of a double line, with no cell between them. */
    private const DOUBLE_LINE_DISTANCE_POINTS = 3.0;

    /** One enclosed cell alone is a box around something, or one of the cells drawn apart. */
    private const MIN_ENCLOSED_CELLS = 2;

    /**
     * Rows times columns: a structure with more is no grid, so that a page of thousands of lines ends in time. The largest
     * grid of the four corpora (a timetable) has 3481.
     */
    private const MAX_PLACES_PER_GRID = 100_000;

    public function __construct(
        private readonly DrawnEdgeFinder $edgeFinder = new DrawnEdgeFinder(),
        private readonly CellsDrawnApartFinder $cellsDrawnApartFinder = new CellsDrawnApartFinder(),
    ) {}

    /**
     * @return list<DrawnGrid> from top to bottom, those with the same top from left to right
     */
    public function find(DrawnShapes $shapes, int $pageIndex): array
    {
        $edges = $this->edgeFinder->find($shapes);
        $grids = [];
        $cellsDrawnApart = [];

        foreach ($this->structuresOf($edges) as $structure) {
            $lattice = DrawnGridLattice::of($structure['horizontal'], $structure['vertical'], self::DOUBLE_LINE_DISTANCE_POINTS, self::MEETING_DISTANCE_POINTS, self::MAX_PLACES_PER_GRID);
            $grids[] = $lattice === null ? null : $this->gridOf($lattice, $structure, $shapes, $pageIndex);
            $cellsDrawnApart[] = $lattice?->findItsOnlyCell();
        }

        $grids = [...array_filter($grids), ...$this->cellsDrawnApartFinder->find(array_values(array_filter($cellsDrawnApart)), $edges, $shapes, $pageIndex, self::MAX_PLACES_PER_GRID)];
        usort($grids, static fn(DrawnGrid $a, DrawnGrid $b): int => [$a->top(), $a->left()] <=> [$b->top(), $b->left()]);

        return $grids;
    }

    /**
     * @param list<DrawnEdge> $edges
     *
     * @return list<array{horizontal: non-empty-list<DrawnEdge>, vertical: non-empty-list<DrawnEdge>}> the edges that
     *         meet, also through others
     */
    private function structuresOf(array $edges): array
    {
        usort($edges, static fn(DrawnEdge $a, DrawnEdge $b): int => [$b->isHorizontal, $a->position] <=> [$a->isHorizontal, $b->position]);
        $horizontalPositions = array_map(
            static fn(DrawnEdge $edge): float => $edge->position,
            array_filter($edges, static fn(DrawnEdge $edge): bool => $edge->isHorizontal),
        );
        $structureOf = array_keys($edges);

        foreach (array_slice($edges, count($horizontalPositions), preserve_keys: true) as $index => $vertical) {
            $first = $this->findFirstFrom($horizontalPositions, $vertical->start - self::MEETING_DISTANCE_POINTS);
            $end = $vertical->end + self::MEETING_DISTANCE_POINTS;

            for ($other = $first; ($horizontalPositions[$other] ?? INF) <= $end; ++$other) {
                if ($vertical->isMeeting($edges[$other], self::MEETING_DISTANCE_POINTS)) {
                    $structureOf[$this->findRoot($structureOf, $other)] = $this->findRoot($structureOf, $index);
                }
            }
        }

        return $this->groupByStructure($edges, $structureOf);
    }

    /**
     * @param list<DrawnEdge> $edges
     * @param array<int, int> $structureOf as in findRoot()
     *
     * @return list<array{horizontal: non-empty-list<DrawnEdge>, vertical: non-empty-list<DrawnEdge>}> without the edges
     *         that meet no other
     */
    private function groupByStructure(array $edges, array $structureOf): array
    {
        $horizontal = [];
        $vertical = [];

        foreach ($edges as $index => $edge) {
            $structure = $this->findRoot($structureOf, $index);

            if ($edge->isHorizontal) {
                $horizontal[$structure][] = $edge;
            } else {
                $vertical[$structure][] = $edge;
            }
        }

        $structures = [];

        foreach (array_intersect_key($horizontal, $vertical) as $structure => $horizontalEdges) {
            $structures[] = ['horizontal' => $horizontalEdges, 'vertical' => $vertical[$structure]];
        }

        return $structures;
    }

    /**
     * @param array<int, float> $positions a list, ascending
     *
     * @return int the index of the first position that is not before the given one; the length of the list when all are
     */
    private function findFirstFrom(array $positions, float $from): int
    {
        [$low, $high] = [0, count($positions)];

        while ($low < $high) {
            $middle = intdiv($low + $high, 2);
            [$low, $high] = $positions[$middle] < $from ? [$middle + 1, $high] : [$low, $middle];
        }

        return $low;
    }

    /**
     * @param array{horizontal: non-empty-list<DrawnEdge>, vertical: non-empty-list<DrawnEdge>} $structure the edges of the lattice
     */
    private function gridOf(DrawnGridLattice $lattice, array $structure, DrawnShapes $shapes, int $pageIndex): ?DrawnGrid
    {
        $cells = $lattice->cells();
        $enclosedCells = array_filter($cells, static fn(DrawnGridCell $cell): bool => $cell->isEnclosed);

        if ($cells === [] || count($enclosedCells) < self::MIN_ENCLOSED_CELLS) {
            return null;
        }

        $toPixels = static fn(float $points): float => $points * SvgDrawingReader::PIXELS_PER_POINT;

        return new DrawnGrid(
            $pageIndex,
            array_map($toPixels, $lattice->columnEdges),
            array_map($toPixels, $lattice->rowEdges),
            $cells,
            array_any($structure['horizontal'], static fn(DrawnEdge $edge): bool => $edge->hasAFillOnIt),
            array_any($structure['vertical'], static fn(DrawnEdge $edge): bool => $edge->hasAFillOnIt),
            $toPixels($shapes->pageWidth),
            $toPixels($shapes->pageHeight),
            freeEndsDown: array_map(static fn(array $end): array => [$toPixels($end[0]), $toPixels($end[1])], $lattice->freeEndsDown),
            freeEndsAcross: array_map(static fn(array $end): array => [$toPixels($end[0]), $toPixels($end[1])], $lattice->freeEndsAcross),
        );
    }

    /**
     * @param array<int, int> $structureOf the edge each edge is linked to; one that is linked to itself names a structure
     */
    private function findRoot(array &$structureOf, int $index): int
    {
        while ($structureOf[$index] !== $index) {
            $structureOf[$index] = $structureOf[$structureOf[$index]];
            $index = $structureOf[$index];
        }

        return $index;
    }
}
