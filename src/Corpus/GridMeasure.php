<?php

declare(strict_types=1);

namespace PdfReader\Corpus;

use PdfReader\Document\BlockKind;
use PdfReader\Layout\DrawnGrid;
use PdfReader\Layout\DrawnGridCell;
use PdfReader\Layout\PdfLayout;
use PdfReader\Layout\SvgDrawingReader;
use PdfReader\Structure\FlowBounds;
use PdfReader\Structure\StructureDraft;
use PdfReader\Structure\StructureStage;

/**
 * The measure of the drawn grids of a document: where each one stands, how many rows and columns are drawn and whether
 * the stages make a table of it, found by running them one by one.
 *
 * The worker of the corpus comparison loads this file against git states, for those whose layout has drawn grids only: it
 * takes the layout, the draft and the stages as plain objects. The types named in its comments are those of this checkout.
 *
 * @phpstan-import-type TableOfToday from GridScore
 *
 * @internal Part of the corpus tool, not part of the public API (use CorpusCommand, PdfSource and its loaders).
 */
final class GridMeasure
{
    private const int DECIMALS_OF_POINTS = 2;

    /**
     * @param PdfLayout                $layout of the loaded git state, with its drawn grids
     * @param StructureDraft           $draft  the draft of that layout
     * @param iterable<StructureStage> $stages of the profile, in their order
     *
     * @return list<array<string, mixed>> per grid of the layout, in its order: page (from 1), box (left, top, right and
     *                                    bottom in points of the sheet), rows, columns, enclosedCells, tableOfToday
     */
    public function ofLayout(object $layout, object $draft, iterable $stages): array
    {
        $tables = $this->findFirstTables($this->turnGridsWithTheirPages($layout), $draft, $stages);
        $grids = [];

        foreach ($layout->drawnGrids as $index => $grid) {
            $grids[] = $this->describeGrid($grid, $tables[$index] ?? null);
        }

        return $grids;
    }

    /**
     * The grids in the positions of the pages as the stages read them: those of a page set sideways are turned with it.
     *
     * @param PdfLayout $layout
     *
     * @return list<DrawnGrid>
     */
    private function turnGridsWithTheirPages(object $layout): array
    {
        return array_map(static function (object $grid) use ($layout): object {
            $turn = $layout->pageTurns[$grid->pageIndex] ?? null;

            return $turn === null ? $grid : $grid->turnedWith($turn);
        }, $layout->drawnGrids);
    }

    /**
     * @param list<DrawnGrid>          $grids
     * @param StructureDraft           $draft
     * @param iterable<StructureStage> $stages
     *
     * @return array<int, TableOfToday> by the position of the grid; none for a grid that no stage made a table over
     */
    private function findFirstTables(array $grids, object $draft, iterable $stages): array
    {
        $tables = [];

        foreach ($stages as $stage) {
            if (count($tables) === count($grids)) {
                break;
            }

            $draft = $stage->apply($draft);

            foreach (array_diff_key($grids, $tables) as $index => $grid) {
                $block = $this->findTableOver($grid, $draft);

                if ($block !== null) {
                    $tables[$index] = ['stage' => StageTrace::shortNameOf($stage), 'rows' => count($block->rows), 'columns' => count($block->rows[0]->cells)];
                }
            }
        }

        return $tables;
    }

    /**
     * @param DrawnGrid      $grid
     * @param StructureDraft $draft
     *
     * @return \PdfReader\Document\TextBlock|null the first table block of the draft that stands over a cell of the grid
     */
    private function findTableOver(object $grid, object $draft): ?object
    {
        foreach ($draft->items as $item) {
            $bounds = $item->bounds();

            if ($item->pageIndex === $grid->pageIndex && $item->block?->kind === BlockKind::Table && $bounds !== null && $this->overlapsACell($grid, $bounds)) {
                return $item->block;
            }
        }

        return null;
    }

    /**
     * @param DrawnGrid  $grid
     * @param FlowBounds $bounds
     */
    private function overlapsACell(object $grid, object $bounds): bool
    {
        return array_any($grid->cells, static function (object $cell) use ($grid, $bounds): bool {
            $box = $grid->boxOf($cell);

            return $bounds->left < $box['right'] && $bounds->right > $box['left'] && $bounds->top < $box['bottom'] && $bounds->bottom > $box['top'];
        });
    }

    /**
     * @param DrawnGrid         $grid  as it is drawn on the sheet
     * @param TableOfToday|null $table
     *
     * @return array<string, mixed>
     */
    private function describeGrid(object $grid, ?array $table): array
    {
        $inPoints = static fn(float $pixels): float => round($pixels / SvgDrawingReader::PIXELS_PER_POINT, self::DECIMALS_OF_POINTS);

        return [
            'page' => $grid->pageIndex + 1,
            'box' => array_map($inPoints, [$grid->left(), $grid->top(), $grid->right(), $grid->bottom()]),
            'rows' => count($grid->rowEdges) - 1,
            'columns' => count($grid->columnEdges) - 1,
            'enclosedCells' => count(array_filter($grid->cells, static fn(object $cell): bool => $cell->isEnclosed)),
            'tableOfToday' => $table,
        ];
    }
}
