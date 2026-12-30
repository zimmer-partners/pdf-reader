<?php

declare(strict_types=1);

namespace PdfReader\Structure;

use PdfReader\Layout\DrawnGrid;
use PdfReader\Layout\DrawnGridFinder;
use PdfReader\Layout\LayoutLine;
use PdfReader\Layout\LayoutRun;
use PdfReader\Layout\SvgDrawingReader;

/**
 * Finds the grid at the top of the next page whose first row is the rest of the last row of a grid: a page break moved it
 * there. Both have the same columns, nothing stands between them in the flow, and a cell plainly goes on
 * (TextCellContinuation::goesOn(), as for the tables of text cells).
 *
 * @internal Helper of DrawnGridTableDetector, not part of the public API.
 */
final readonly class DrawnGridContinuation
{
    /**
     * @param list<DrawnGrid>                      $grids
     * @param array<int, non-empty-list<FlowItem>> $itemsByPage by page index, in the order of the flow
     */
    private function __construct(private array $grids, private array $itemsByPage) {}

    /**
     * @param list<DrawnGrid> $grids all grids of the document in the positions of the lines
     */
    public static function in(StructureDraft $draft, array $grids): self
    {
        $itemsByPage = [];

        foreach ($draft->items as $item) {
            $itemsByPage[$item->pageIndex][] = $item;
        }

        return new self($grids, $itemsByPage);
    }

    public function findBelow(DrawnGrid $grid): ?DrawnGrid
    {
        $itemsAbove = $this->itemsByPage[$grid->pageIndex] ?? [];
        $itemsBelow = $this->itemsByPage[$grid->pageIndex + 1] ?? [];
        $lastItem = $itemsAbove === [] ? null : $itemsAbove[count($itemsAbove) - 1];
        $firstItem = $itemsBelow[0] ?? null;

        if ($lastItem?->line === null || $firstItem?->line === null) {
            return null;
        }

        $lastRow = self::collectLinesOfARow($grid, $itemsAbove, count($grid->rowEdges) - 2);

        if (!in_array($lastItem->line, $lastRow['lines'], true)) {
            return null;
        }

        return array_find($this->grids, function (DrawnGrid $next) use ($grid, $itemsBelow, $firstItem, $lastRow): bool {
            if ($next->pageIndex !== $grid->pageIndex + 1 || !self::haveTheSameColumns($grid, $next)) {
                return false;
            }

            $firstRow = self::collectLinesOfARow($next, $itemsBelow, 0);

            return in_array($firstItem->line, $firstRow['lines'], true) && self::hasACellThatGoesOn($lastRow['cells'], $firstRow['cells']);
        });
    }

    private static function haveTheSameColumns(DrawnGrid $grid, DrawnGrid $next): bool
    {
        $tolerance = DrawnGridFinder::MEETING_DISTANCE_POINTS * SvgDrawingReader::PIXELS_PER_POINT;

        return count($grid->columnEdges) === count($next->columnEdges)
            && array_all($grid->columnEdges, static fn(float $edge, int $index): bool => abs($edge - $next->columnEdges[$index]) <= $tolerance);
    }

    /**
     * @param list<FlowItem> $items
     *
     * @return array{lines: list<LayoutLine>, cells: array<int, non-empty-list<string>>} the lines with text in a cell that
     *         reaches into the row, and their pieces by the first column of the cell
     */
    private static function collectLinesOfARow(DrawnGrid $grid, array $items, int $row): array
    {
        $text = new DrawnGridText($grid);
        $lines = [];
        $cells = [];

        foreach (array_filter(array_map(static fn(FlowItem $item): ?LayoutLine => $item->line, $items)) as $line) {
            foreach ($text->partByCell($line)['cells'] as $position => $runs) {
                $cell = $grid->cells[$position];

                if ($cell->firstRow <= $row && $cell->firstRow + $cell->rowCount > $row) {
                    $lines[] = $line;
                    $cells[$cell->firstColumn][] = implode(' ', array_map(static fn(LayoutRun $run): string => $run->text, $runs));
                }
            }
        }

        return ['lines' => $lines, 'cells' => $cells];
    }

    /**
     * @param array<int, non-empty-list<string>> $cellsAbove the lines by the first column of their cell
     * @param array<int, non-empty-list<string>> $cellsBelow
     */
    private static function hasACellThatGoesOn(array $cellsAbove, array $cellsBelow): bool
    {
        return array_any(
            array_intersect_key($cellsBelow, $cellsAbove),
            static fn(array $lines, int $column): bool => TextCellContinuation::goesOn($cellsAbove[$column][count($cellsAbove[$column]) - 1], $lines[0], count($cellsBelow) === 1),
        );
    }
}
