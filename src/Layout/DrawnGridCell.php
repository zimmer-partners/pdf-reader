<?php

declare(strict_types=1);

namespace PdfReader\Layout;

/**
 * One cell of a DrawnGrid: the row and the column it starts in, counted from 0 between the edges of its grid, and how
 * many rows and columns it reaches over.
 *
 * @internal Given by the drawn grid finder, not part of the public API.
 */
final readonly class DrawnGridCell
{
    /**
     * @param bool $isEnclosed false for a cell of the open rim: the lines around it run on past the enclosed cells of the
     *                         grid, but none closes it on every side
     */
    public function __construct(
        public int $firstRow,
        public int $firstColumn,
        public int $rowCount,
        public int $columnCount,
        public bool $isEnclosed,
    ) {}
}
