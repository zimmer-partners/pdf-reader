<?php

declare(strict_types=1);

namespace PdfReader\Structure;

use PdfReader\Layout\DrawnGrid;
use PdfReader\Layout\DrawnGridCell;
use PdfReader\Layout\LayoutLine;

/**
 * Tells whether a drawn grid gives a single row of text and nothing around it says that this row is a table: the frame
 * around the title and the number of a motion, a scale of ratings, the tinted titles of a table whose rows have no border
 * and are still text (24.0790.01, page 115). As a table such a row would stand alone, and the title of the document would be
 * a cell. Two signs make it one:
 *
 * - the grid draws another row under or over it with the same columns, which is empty: the titles of a form or of a file to
 *   be filled in (jorf-20230930-p000, page 126);
 * - a stage before has made a table directly below it, no wider than the grid: the row holds its titles (24.0790.01, page 144).
 *
 * @internal Helper of DrawnGridRule, not part of the public API.
 */
final readonly class SingleRowGrid
{
    private const int MIN_EMPTY_CELLS_SIDE_BY_SIDE = 2;

    /**
     * @param DrawnGrid        $grid       in the positions of the lines
     * @param list<LayoutLine> $lines      those of its page that no table has taken
     * @param list<FlowBounds> $tableBoxes of its page
     */
    public static function isNoTable(DrawnGrid $grid, array $lines, array $tableBoxes): bool
    {
        $text = new DrawnGridText($grid);
        $linesInCells = array_values(array_filter($lines, static fn(LayoutLine $line): bool => $text->partByCell($line)['cells'] !== []));

        return $linesInCells !== []
            && count(DrawnGridRows::of($grid, $linesInCells) ?? []) === 1
            && !self::hasAnEmptyRowOfTheSameColumns($grid, $text, $linesInCells)
            && !array_any($tableBoxes, static fn(FlowBounds $box): bool => self::isDirectlyBelow($box, $grid, max(array_column($linesInCells, 'height'))));
    }

    /**
     * @param non-empty-list<LayoutLine> $linesInCells
     */
    private static function hasAnEmptyRowOfTheSameColumns(DrawnGrid $grid, DrawnGridText $text, array $linesInCells): bool
    {
        $columnsOf = static fn(DrawnGridCell $cell): string => $cell->firstColumn . '+' . $cell->columnCount;
        $cellsWithText = array_intersect_key($grid->cells, array_replace(...array_map(static fn(LayoutLine $line): array => $text->partByCell($line)['cells'], $linesInCells)));
        $columnsWithText = array_map($columnsOf, $cellsWithText);
        $emptyCellsByRow = [];

        foreach (array_diff_key($grid->cells, $cellsWithText) as $cell) {
            if ($cell->isEnclosed && in_array($columnsOf($cell), $columnsWithText, true)) {
                $emptyCellsByRow[$cell->firstRow] = ($emptyCellsByRow[$cell->firstRow] ?? 0) + 1;
            }
        }

        return $emptyCellsByRow !== [] && max($emptyCellsByRow) >= self::MIN_EMPTY_CELLS_SIDE_BY_SIDE;
    }

    /**
     * Whether less than a line of text fits between the grid and the box, which lies within the sides of the grid.
     */
    private static function isDirectlyBelow(FlowBounds $box, DrawnGrid $grid, float $lineHeight): bool
    {
        return $box->bottom > $grid->bottom() && $box->top - $grid->bottom() < $lineHeight && $box->left >= $grid->left() && $box->right <= $grid->right();
    }
}
