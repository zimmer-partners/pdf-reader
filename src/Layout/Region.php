<?php

declare(strict_types=1);

namespace PdfReader\Layout;

/**
 * A stretch of a page from top to bottom with the columns measured in it (pixels at the zoom of pdftohtml).
 *
 * @internal Helper of the layout reader, not part of the public API.
 */
final readonly class Region
{
    /**
     * @param list<array{left: float, right: float}> $columns from left to right; one entry for a region of kind Single
     * @param int $firstRow the index of the first row of the region among the rows of its section (the page, or the half of a spread)
     * @param int $rowCount how many rows the region spans
     * @param 'left'|'right'|null $half the half of a double-page spread the region lies in
     * @param float|null $spreadGutterX the x of the gutter that cut the page into halves; null for a page that is no spread
     * @param list<float> $rowBoundaries the heights of drawn rules that separate rows of a region of text cells
     * @param bool $isRuledGrid whether a drawn grid holds the text cells: its columns are those of the grid and its rows end
     *                          where the grid ends
     * @param bool $continuesGridAbove whether it is a box at the top of a page with the column rules of the grid at the end
     *                                 of the page before: a cell cut by the page break goes on in it
     * @param bool $isOnlyContinuation whether the box is no grid of its own: it is a table only when it follows the grid above
     * @param AmountGrid|null $amountGrid the drawn grid of a region of kind AmountGrid
     */
    public function __construct(
        public float $top,
        public float $bottom,
        public array $columns,
        public RegionKind $kind,
        public int $firstRow,
        public int $rowCount,
        public ?string $half = null,
        public ?float $spreadGutterX = null,
        public array $rowBoundaries = [],
        public bool $isRuledGrid = false,
        public bool $continuesGridAbove = false,
        public bool $isOnlyContinuation = false,
        public ?AmountGrid $amountGrid = null,
    ) {}

    public function asContinuationOfTheGridAbove(): self
    {
        return new self($this->top, $this->bottom, $this->columns, $this->kind, $this->firstRow, $this->rowCount, $this->half, $this->spreadGutterX, $this->rowBoundaries, $this->isRuledGrid, true);
    }
}
