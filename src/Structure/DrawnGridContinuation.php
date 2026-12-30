<?php

declare(strict_types=1);

namespace PdfReader\Structure;

use PdfReader\Layout\DrawnGrid;
use PdfReader\Layout\DrawnGridFinder;
use PdfReader\Layout\LayoutLine;
use PdfReader\Layout\LayoutRun;
use PdfReader\Layout\SvgDrawingReader;

/**
 * Tells whether a cell of a grid goes on over the end of its page: in the grid at the top of the next page, or from the one at
 * the foot of the page before. Both have the same columns, nothing stands between them in the flow, and the text of a cell
 * plainly goes on (TextCellContinuation::goesOn(), as for the tables of text cells).
 *
 * Which rows such a page break cuts apart is not certain: "Total Aufwand" and "davon Personal" are two rows, though the
 * second one begins with a small letter. So the grid becomes no table (DrawnGridRefusal::GoesOnOverAPageBreak).
 *
 * @internal Helper of DrawnGridRule, not part of the public API.
 */
final readonly class DrawnGridContinuation
{
    /**
     * @param array<int, non-empty-list<DrawnGrid>> $gridsByPage by page index
     * @param array<int, non-empty-list<FlowItem>>  $itemsByPage by page index, in the order of the flow
     */
    private function __construct(private array $gridsByPage, private array $itemsByPage) {}

    /**
     * @param array<int, non-empty-list<DrawnGrid>> $gridsByPage all grids of the draft in the positions of the lines, by page index
     */
    public static function in(StructureDraft $draft, array $gridsByPage): self
    {
        $itemsByPage = [];

        foreach ($draft->items as $item) {
            $itemsByPage[$item->pageIndex][] = $item;
        }

        return new self($gridsByPage, $itemsByPage);
    }

    public function isCutByAPageBreak(DrawnGrid $grid): bool
    {
        return array_any($this->gridsByPage[$grid->pageIndex + 1] ?? [], fn(DrawnGrid $next): bool => $this->goesOnIn($grid, $next))
            || array_any($this->gridsByPage[$grid->pageIndex - 1] ?? [], fn(DrawnGrid $before): bool => $this->goesOnIn($before, $grid));
    }

    /**
     * @param DrawnGrid $next on the page below that of the grid
     */
    private function goesOnIn(DrawnGrid $grid, DrawnGrid $next): bool
    {
        if (!self::haveTheSameColumns($grid, $next)) {
            return false;
        }

        $itemsAbove = $this->itemsByPage[$grid->pageIndex] ?? [];
        $itemsBelow = $this->itemsByPage[$next->pageIndex] ?? [];
        $lastLine = $itemsAbove === [] ? null : $itemsAbove[count($itemsAbove) - 1]->line;
        $firstLine = $itemsBelow === [] ? null : $itemsBelow[0]->line;

        if ($lastLine === null || $firstLine === null) {
            return false;
        }

        $lastRow = self::collectLinesOfARow($grid, $itemsAbove, count($grid->rowEdges) - 2);
        $firstRow = self::collectLinesOfARow($next, $itemsBelow, 0);

        return in_array($lastLine, $lastRow['lines'], true)
            && in_array($firstLine, $firstRow['lines'], true)
            && self::hasACellThatGoesOn($lastRow['cells'], $firstRow['cells']);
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
