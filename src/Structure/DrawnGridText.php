<?php

declare(strict_types=1);

namespace PdfReader\Structure;

use PdfReader\Layout\DrawnGrid;
use PdfReader\Layout\DrawnGridCell;
use PdfReader\Layout\LayoutLine;
use PdfReader\Layout\LayoutRun;

/**
 * Tells which cell of a drawn grid holds a piece of text: the one its centre lies in. The height of a piece is that of its
 * line (the runs do not keep their own). A run that reaches over the side of a cell is the text of two cells that pdftohtml
 * wrote as one piece; it is cut there first (RunAcrossCells).
 *
 * A number whose place is estimated may stand in a wrong cell; NumbersInTheirCells puts it into its own one before.
 *
 * @internal Helper of the structure stages, not part of the public API.
 */
final readonly class DrawnGridText
{
    /** @var array<int, array<int, int>> by row and column of the grid, the position of the cell that lies there */
    private array $cellPositions;

    /**
     * @var array<int, list<float>> by row of the grid, the sides of its cells from left to right, without the frame: it parts
     *                              no two cells, so a label that begins on it is one piece of text
     */
    private array $sides;

    /**
     * @param DrawnGrid $grid in the positions of the page (turned with it)
     */
    public function __construct(private DrawnGrid $grid)
    {
        $cellPositions = [];
        $sideColumns = [];

        foreach ($grid->cells as $position => $cell) {
            for ($row = $cell->firstRow; $row < $cell->firstRow + $cell->rowCount; ++$row) {
                $sideColumns[$row][$cell->firstColumn] = true;
                $sideColumns[$row][$cell->firstColumn + $cell->columnCount] = true;

                for ($column = $cell->firstColumn; $column < $cell->firstColumn + $cell->columnCount; ++$column) {
                    $cellPositions[$row][$column] = $position;
                }
            }
        }

        $frame = [0 => true, array_key_last($grid->columnEdges) => true];
        $this->cellPositions = $cellPositions;
        $this->sides = array_map(static fn(array $columns): array => array_values(array_intersect_key($grid->columnEdges, array_diff_key($columns, $frame))), $sideColumns);
    }

    /**
     * @return array{cells: array<int, non-empty-list<LayoutRun>>, outside: list<LayoutRun>} the pieces of the line by the
     *         position of their cell in the grid, and those outside the frame; from left to right
     */
    public function partByCell(LayoutLine $line): array
    {
        $row = $this->findStretchAt($line->top + $line->height / 2, $this->grid->rowEdges);

        if ($row === null) {
            return ['cells' => [], 'outside' => $line->runs];
        }

        $parted = ['cells' => [], 'outside' => []];

        foreach ($line->runs as $run) {
            foreach ($this->cutAtTheSidesOfCells($run, $row) as $piece) {
                $column = $this->findStretchAt(($piece->left + $piece->right) / 2, $this->grid->columnEdges);
                $position = $this->cellPositions[$row][$column ?? -1] ?? null;

                if ($position === null) {
                    $parted['outside'][] = $piece;
                } else {
                    $parted['cells'][$position][] = $piece;
                }
            }
        }

        return $parted;
    }

    /**
     * @return int|null the position of the cell that shares the left side of the cell at the height of the line
     */
    public function findCellAtTheLeft(int $position, LayoutLine $line): ?int
    {
        $row = $this->findStretchAt($line->top + $line->height / 2, $this->grid->rowEdges);

        return $this->cellPositions[$row ?? -1][$this->grid->cells[$position]->firstColumn - 1] ?? null;
    }

    /**
     * Whether a side of a cell lies in a text of the line where nothing tells which words stand on which side of it
     * (RunAcrossCells::hasAnUnclearSide()).
     */
    public function hasAnUnclearSideInTheLine(LayoutLine $line): bool
    {
        $row = $this->findStretchAt($line->top + $line->height / 2, $this->grid->rowEdges);

        return $row !== null && array_any($line->runs, function (LayoutRun $run) use ($row): bool {
            $sides = $this->findSidesUnder($run, $row);

            return $sides !== [] && RunAcrossCells::of($run)->hasAnUnclearSide($sides);
        });
    }

    /**
     * Whether a text of a cell goes on outside the frame with a word or more. A letter or a mark over the frame is none: the
     * places of the words are estimated.
     */
    public function hasATextOverTheFrameInTheLine(LayoutLine $line): bool
    {
        $frame = [$this->grid->left(), $this->grid->right()];

        return array_any(array_merge(...array_values($this->partByCell($line)['cells'])), static fn(LayoutRun $run): bool => count(RunAcrossCells::of($run)->cutAt($frame)) > 1);
    }

    /**
     * @return list<int> the positions of the cells that share the right side of the cell
     */
    public function findCellsRightOf(DrawnGridCell $cell): array
    {
        $positions = [];

        for ($row = $cell->firstRow; $row < $cell->firstRow + $cell->rowCount; ++$row) {
            $positions[] = $this->cellPositions[$row][$cell->firstColumn + $cell->columnCount] ?? null;
        }

        return array_values(array_unique(array_filter($positions, is_int(...))));
    }

    /**
     * @param non-empty-list<float> $edges ascending
     *
     * @return int|null the row or the column between two edges that holds the position
     */
    private function findStretchAt(float $position, array $edges): ?int
    {
        if ($position < $edges[0]) {
            return null;
        }

        foreach ($edges as $index => $edge) {
            if ($edge >= $position) {
                return max(0, $index - 1);
            }
        }

        return null;
    }

    /**
     * @return non-empty-list<LayoutRun>
     */
    private function cutAtTheSidesOfCells(LayoutRun $run, int $row): array
    {
        $sides = $this->findSidesUnder($run, $row);

        return $sides === [] ? [$run] : RunAcrossCells::of($run)->cutAt($sides);
    }

    /**
     * @return list<float> the sides of cells that the run lies over, from left to right
     */
    private function findSidesUnder(LayoutRun $run, int $row): array
    {
        return array_values(array_filter($this->sides[$row] ?? [], static fn(float $side): bool => $side > $run->left && $side < $run->right));
    }
}
