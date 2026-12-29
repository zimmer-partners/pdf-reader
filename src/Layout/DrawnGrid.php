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
     * @param bool                          $hasAFillOnALine whether a filled rectangle lies on a line of the grid, across it and
     *                                                   shorter than it: a bar of a chart on its grid lines
     * @param bool                          $isOfCellsDrawnApart whether the cells do not touch, each with a frame or tint of its own
     */
    public function __construct(
        public int $pageIndex,
        public array $columnEdges,
        public array $rowEdges,
        public array $cells,
        public bool $hasAFillOnALine,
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
}
