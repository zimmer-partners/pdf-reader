<?php

declare(strict_types=1);

namespace PdfReader\Tests\Support;

use PdfReader\Layout\DrawnGrid;
use PdfReader\Layout\DrawnGridCell;

/**
 * A full drawn grid on the first page of LayoutBuilder, for lines whose text no page of the corpora has in a grid.
 */
final class MadeUpGrid
{
    /**
     * @param non-empty-list<float> $columnEdges
     * @param non-empty-list<float> $rowEdges
     * @param bool                  $isEnclosed whether every cell is closed on all sides; the grid is refused when none is
     */
    public static function of(array $columnEdges, array $rowEdges, bool $isEnclosed = true, int $pageIndex = 0): DrawnGrid
    {
        $cells = [];

        for ($row = 0; $row < count($rowEdges) - 1; ++$row) {
            for ($column = 0; $column < count($columnEdges) - 1; ++$column) {
                $cells[] = new DrawnGridCell($row, $column, 1, 1, $isEnclosed);
            }
        }

        return $cells === []
            ? throw new \InvalidArgumentException('A grid has two edges or more in each direction.')
            : new DrawnGrid($pageIndex, $columnEdges, $rowEdges, $cells, false, false, 892.0, LayoutBuilder::PAGE_HEIGHT);
    }
}
