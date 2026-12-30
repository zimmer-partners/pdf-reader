<?php

declare(strict_types=1);

namespace PdfReader\Layout;

/**
 * A grid that the drawing of a page shows: lines, or borders between areas of different colours, that enclose cells side
 * by side or one below the other. Found by DrawnGridFinder from the drawing alone; whether it is a table is asked later.
 *
 * The positions are pdftohtml pixels (zoom 1.5) of the sheet, like those of a PlacedImage; the size of the sheet is given
 * in the same pixels. An edge is the place of a line; the outermost edges may be the ends of the lines instead, where the
 * grid draws no frame (the open rim). The cells cover the grid.
 *
 * @internal Given by the vector graphics reader, not part of the public API.
 */
final readonly class DrawnGrid
{
    /** Whether the cells do not touch, each with a frame or a tint of its own. */
    public bool $isOfCellsDrawnApart;

    /**
     * @param int                           $pageIndex   from 0
     * @param non-empty-list<float>         $columnEdges ascending; one more than the columns
     * @param non-empty-list<float>         $rowEdges    ascending; one more than the rows
     * @param non-empty-list<DrawnGridCell> $cells       from top to bottom and from left to right by their first row and
     *                                                   column; no two overlap, and every place is in one
     * @param bool                          $hasAFillOnALineAcross whether a filled rectangle that was painted after a horizontal
     *                                                   line of the grid reaches over it and is shorter than it: a standing
     *                                                   bar of a chart on its grid lines
     * @param bool                          $hasAFillOnALineDown the same for a vertical line: a lying bar of a chart, but
     *                                                   also the bars of a project plan inside its rows
     * @param list<array{float, float}>     $gapsBetweenColumns left and right side of each gap between cells drawn apart,
     *                                                   each with a frame or a tint of its own; an edge runs through every gap
     * @param list<array{float, float}>     $gapsBetweenRows top and bottom of each
     * @param list<array{float, float}>     $freeEndsDown x and y of each end of a line down that lies inside a row, on no
     *                                                   other line; the line is no side of a cell in that row
     * @param list<array{float, float}>     $freeEndsAcross the same for the lines across, inside a column
     */
    public function __construct(
        public int $pageIndex,
        public array $columnEdges,
        public array $rowEdges,
        public array $cells,
        public bool $hasAFillOnALineAcross,
        public bool $hasAFillOnALineDown,
        public float $sheetWidth,
        public float $sheetHeight,
        private array $gapsBetweenColumns = [],
        private array $gapsBetweenRows = [],
        public array $freeEndsDown = [],
        public array $freeEndsAcross = [],
    ) {
        $this->isOfCellsDrawnApart = $gapsBetweenColumns !== [] || $gapsBetweenRows !== [];
    }

    public function top(): float
    {
        return $this->rowEdges[0];
    }

    public function left(): float
    {
        return $this->columnEdges[0];
    }

    public function bottom(): float
    {
        return $this->rowEdges[count($this->rowEdges) - 1];
    }

    public function right(): float
    {
        return $this->columnEdges[count($this->columnEdges) - 1];
    }

    /**
     * @return array{top: float, left: float, bottom: float, right: float}
     */
    public function boxOf(DrawnGridCell $cell): array
    {
        return [
            'top' => $this->rowEdges[$cell->firstRow],
            'left' => $this->columnEdges[$cell->firstColumn],
            'bottom' => $this->rowEdges[$cell->firstRow + $cell->rowCount],
            'right' => $this->columnEdges[$cell->firstColumn + $cell->columnCount],
        ];
    }

    /**
     * Whether the place is in a gap between cells that are drawn apart.
     */
    public function isInAGap(float $x, float $y): bool
    {
        return array_any($this->gapsBetweenColumns, static fn(array $gap): bool => $x > $gap[0] && $x < $gap[1])
            || array_any($this->gapsBetweenRows, static fn(array $gap): bool => $y > $gap[0] && $y < $gap[1]);
    }

    /**
     * The grid with a higher last row: the rest of the row stood on the next page.
     */
    public function withBottomAt(float $bottom): self
    {
        return $this->withPlaces($this->columnEdges, [...array_slice($this->rowEdges, 0, -1), $bottom], $this->cells);
    }

    /**
     * The grid with further row edges inside some of its rows. A cell of such a row alone is cut there into one cell per
     * new row; a cell over several rows reaches over the new ones too.
     *
     * @param array<int, non-empty-list<float>> $edgesInRows the new edges by the row they lie in, ascending
     */
    public function withEdgesInRows(array $edgesInRows): self
    {
        [$rowEdges, $newIndexes] = self::insertEdges($this->rowEdges, $edgesInRows);
        $cells = array_merge(...array_map(
            static fn(DrawnGridCell $cell): array => self::placeInNewRows($cell, $newIndexes[$cell->firstRow], $newIndexes[$cell->firstRow + $cell->rowCount]),
            $this->cells,
        ));
        usort($cells, self::compareByPlace(...));

        return $this->withPlaces($this->columnEdges, $rowEdges, $cells);
    }

    /**
     * The grid with further column edges inside some of its columns. A cell of such a column reaches over the new ones.
     *
     * @param array<int, non-empty-list<float>> $edgesInColumns the new edges by the column they lie in, ascending
     */
    public function withEdgesInColumns(array $edgesInColumns): self
    {
        [$columnEdges, $newIndexes] = self::insertEdges($this->columnEdges, $edgesInColumns);
        $cells = array_map(static function (DrawnGridCell $cell) use ($newIndexes): DrawnGridCell {
            $firstColumn = $newIndexes[$cell->firstColumn];

            return new DrawnGridCell($cell->firstRow, $firstColumn, $cell->rowCount, $newIndexes[$cell->firstColumn + $cell->columnCount] - $firstColumn, $cell->isEnclosed);
        }, $this->cells);

        return $this->withPlaces($columnEdges, $this->rowEdges, $cells);
    }

    /**
     * The grid with one cell per column in the place of some of its cells.
     *
     * @param list<int> $positions of the cells to cut
     */
    public function withCellsCutAtTheColumns(array $positions): self
    {
        $isCut = array_fill_keys($positions, true);
        $cells = array_merge(...array_map(
            static fn(DrawnGridCell $cell, int $position): array => isset($isCut[$position]) ? self::cutIntoColumns($cell) : [$cell],
            $this->cells,
            array_keys($this->cells),
        ));
        usort($cells, self::compareByPlace(...));

        return $this->withPlaces($this->columnEdges, $this->rowEdges, $cells);
    }

    /**
     * The grid on the page that is turned upright: its rows become columns and its columns rows. A line across
     * becomes a line down and the reverse.
     */
    public function turnedWith(PageTurn $turn): self
    {
        $columnEdges = array_map(static fn(float $y): float => $turn->turnBox(0.0, $y, 0.0, $y)[0], $this->rowEdges);
        $rowEdges = array_map(static fn(float $x): float => $turn->turnBox($x, 0.0, $x, 0.0)[1], $this->columnEdges);
        $isColumnOrderReversed = $columnEdges[0] > $columnEdges[count($columnEdges) - 1];
        $isRowOrderReversed = $rowEdges[0] > $rowEdges[count($rowEdges) - 1];
        $cells = array_map(fn(DrawnGridCell $cell): DrawnGridCell => new DrawnGridCell(
            $isRowOrderReversed ? count($this->columnEdges) - 1 - $cell->firstColumn - $cell->columnCount : $cell->firstColumn,
            $isColumnOrderReversed ? count($this->rowEdges) - 1 - $cell->firstRow - $cell->rowCount : $cell->firstRow,
            $cell->columnCount,
            $cell->rowCount,
            $cell->isEnclosed,
        ), $this->cells);
        sort($columnEdges);
        sort($rowEdges);
        usort($cells, self::compareByPlace(...));

        $gapsBetweenColumns = array_map(static fn(array $gap): array => self::inOrder($turn->turnBox(0.0, $gap[0], 0.0, $gap[0])[0], $turn->turnBox(0.0, $gap[1], 0.0, $gap[1])[0]), $this->gapsBetweenRows);
        $gapsBetweenRows = array_map(static fn(array $gap): array => self::inOrder($turn->turnBox($gap[0], 0.0, $gap[0], 0.0)[1], $turn->turnBox($gap[1], 0.0, $gap[1], 0.0)[1]), $this->gapsBetweenColumns);

        $turnPlace = static fn(array $place): array => array_slice($turn->turnBox($place[0], $place[1], $place[0], $place[1]), 0, 2);

        return new self($this->pageIndex, $columnEdges, $rowEdges, $cells, $this->hasAFillOnALineDown, $this->hasAFillOnALineAcross, $this->sheetHeight, $this->sheetWidth, $gapsBetweenColumns, $gapsBetweenRows, array_map($turnPlace, $this->freeEndsAcross), array_map($turnPlace, $this->freeEndsDown));
    }

    /**
     * @param non-empty-list<float>         $columnEdges
     * @param non-empty-list<float>         $rowEdges
     * @param non-empty-list<DrawnGridCell> $cells
     */
    private function withPlaces(array $columnEdges, array $rowEdges, array $cells): self
    {
        return new self($this->pageIndex, $columnEdges, $rowEdges, $cells, $this->hasAFillOnALineAcross, $this->hasAFillOnALineDown, $this->sheetWidth, $this->sheetHeight, $this->gapsBetweenColumns, $this->gapsBetweenRows, $this->freeEndsDown, $this->freeEndsAcross);
    }

    /**
     * @return array{float, float}
     */
    private static function inOrder(float $one, float $other): array
    {
        return [min($one, $other), max($one, $other)];
    }

    /**
     * @param non-empty-list<float>             $edges
     * @param array<int, non-empty-list<float>> $newEdges by the row or column they lie in
     *
     * @return array{non-empty-list<float>, non-empty-array<int, int>} all edges, and the new index of each old one
     */
    private static function insertEdges(array $edges, array $newEdges): array
    {
        $allEdges = [];
        $newIndexes = [];

        foreach ($edges as $index => $edge) {
            $newIndexes[$index] = count($allEdges);
            array_push($allEdges, $edge, ...$newEdges[$index] ?? []);
        }

        return [$allEdges, $newIndexes];
    }

    /**
     * @return non-empty-list<DrawnGridCell> one cell per new row for a cell of a single row, else the cell with its new rows
     */
    private static function placeInNewRows(DrawnGridCell $cell, int $firstRow, int $endRow): array
    {
        if ($cell->rowCount > 1) {
            return [new DrawnGridCell($firstRow, $cell->firstColumn, $endRow - $firstRow, $cell->columnCount, $cell->isEnclosed)];
        }

        return array_map(
            static fn(int $row): DrawnGridCell => new DrawnGridCell($row, $cell->firstColumn, 1, $cell->columnCount, $cell->isEnclosed),
            range($firstRow, $endRow - 1),
        );
    }

    /**
     * @return non-empty-list<DrawnGridCell>
     */
    private static function cutIntoColumns(DrawnGridCell $cell): array
    {
        return array_map(
            static fn(int $column): DrawnGridCell => new DrawnGridCell($cell->firstRow, $column, $cell->rowCount, 1, $cell->isEnclosed),
            range($cell->firstColumn, $cell->firstColumn + $cell->columnCount - 1),
        );
    }

    private static function compareByPlace(DrawnGridCell $a, DrawnGridCell $b): int
    {
        return [$a->firstRow, $a->firstColumn] <=> [$b->firstRow, $b->firstColumn];
    }
}
