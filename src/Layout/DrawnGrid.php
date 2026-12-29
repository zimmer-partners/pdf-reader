<?php

declare(strict_types=1);

namespace PdfReader\Layout;

/**
 * A grid that the drawing of a page shows: lines, or borders between areas of different colours, that enclose cells side
 * by side or one below the other. Found by DrawnGridFinder from the drawing alone; whether it is a table is asked later.
 *
 * The positions are pdftohtml pixels (zoom 1.5) of the sheet, like those of a PlacedImage; the size of the sheet is given
 * in the same pixels. An edge is the place of a line; the outermost edges may be the ends of the lines instead, where the
 * grid draws no frame (the open rim). A place in the grid that no cell holds is possible: an area that is no rectangle.
 *
 * @internal Given by the vector graphics reader, not part of the public API.
 */
final readonly class DrawnGrid
{
    /**
     * @param int                           $pageIndex   from 0
     * @param non-empty-list<float>         $columnEdges ascending; one more than the columns
     * @param non-empty-list<float>         $rowEdges    ascending; one more than the rows
     * @param non-empty-list<DrawnGridCell> $cells       from top to bottom and from left to right by their first row and
     *                                                   column; no two overlap
     * @param bool                          $hasAFillOnALineAcross whether a filled rectangle that was painted after a horizontal
     *                                                   line of the grid reaches over it and is shorter than it: a standing
     *                                                   bar of a chart on its grid lines
     * @param bool                          $hasAFillOnALineDown the same for a vertical line: a lying bar of a chart, but
     *                                                   also the bars of a project plan inside its rows
     * @param bool                          $isOfCellsDrawnApart whether the cells do not touch, each with a frame or tint of its own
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
        public bool $isOfCellsDrawnApart = false,
    ) {}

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
        usort($cells, static fn(DrawnGridCell $a, DrawnGridCell $b): int => [$a->firstRow, $a->firstColumn] <=> [$b->firstRow, $b->firstColumn]);

        return new self($this->pageIndex, $columnEdges, $rowEdges, $cells, $this->hasAFillOnALineDown, $this->hasAFillOnALineAcross, $this->sheetHeight, $this->sheetWidth, $this->isOfCellsDrawnApart);
    }
}
