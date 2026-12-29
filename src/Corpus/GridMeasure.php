<?php

declare(strict_types=1);

namespace PdfReader\Corpus;

use PdfReader\Document\BlockKind;
use PdfReader\Layout\DrawnGrid;
use PdfReader\Layout\PageRules;
use PdfReader\Layout\PdfLayout;
use PdfReader\Layout\SvgDrawingReader;
use PdfReader\Structure\FlowBounds;
use PdfReader\Structure\FlowItem;
use PdfReader\Structure\StructureDraft;
use PdfReader\Structure\StructureStage;

/**
 * The measure of the drawn grids of a document: where each one stands, how many rows and columns are drawn and whether
 * the stages make a table of it, found by running them one by one. A table of today is one of a stage other than the one
 * that reads the drawn grids.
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

    /** The short name of the stage whose tables are not those of today. */
    private const string STAGE_OF_DRAWN_GRIDS = 'DrawnGridTableDetector';

    /** Whether the loaded git state gives its layout drawn grids, so that ofLayout() can measure it. */
    public static function canMeasure(object $layout): bool
    {
        return method_exists($layout, 'withDrawnGrids');
    }

    /**
     * The measured grids as JSON, one grid per line, so that two files can be compared line by line.
     *
     * @param list<array<string, mixed>> $grids as ofLayout() gives them
     */
    public static function json(array $grids): string
    {
        $lines = array_map(static fn(array $grid): string => json_encode($grid, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES), $grids);

        return $lines === [] ? "[]\n" : "[\n" . implode(",\n", $lines) . "\n]\n";
    }

    /**
     * @param PdfLayout                $layout of the loaded git state, with its drawn grids
     * @param StructureDraft           $draft  the draft of that layout
     * @param iterable<StructureStage> $stages of the profile, in their order
     *
     * @return list<array<string, mixed>> per grid of the layout, in its order: page (from 1), box (left, top, right and
     *                                    bottom in points of the sheet), rows, columns, enclosedCells, tableOfToday, and
     *                                    isNotComparable (true) for a grid whose drawing has another size than the page
     */
    public function ofLayout(object $layout, object $draft, iterable $stages): array
    {
        $comparableGrids = array_filter($this->turnGridsWithTheirPages($layout), fn(object $grid): bool => $this->hasTheSizeOfItsPage($grid, $layout));
        $tables = $this->findFirstTables($comparableGrids, $draft, $stages);
        $grids = [];

        foreach ($layout->drawnGrids as $index => $grid) {
            $description = $this->describeGrid($grid, $tables[$index] ?? null);
            $grids[] = isset($comparableGrids[$index]) ? $description : [...$description, 'isNotComparable' => true];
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
     * The comparison that PdfLayout::withVectorRegions() makes: a drawing at another scale than the text is not its page.
     *
     * @param DrawnGrid $grid   turned with its page
     * @param PdfLayout $layout
     */
    private function hasTheSizeOfItsPage(object $grid, object $layout): bool
    {
        $page = $layout->pages[$grid->pageIndex] ?? null;

        return $page !== null && $page->height > 0.0
            && abs($grid->sheetHeight - $page->height) <= PageRules::MAX_SHARE_OF_HEIGHT_DIFFERENCE_TO_THE_TEXT * $page->height;
    }

    /**
     * @param array<int, DrawnGrid>    $grids
     * @param StructureDraft           $draft
     * @param iterable<StructureStage> $stages
     *
     * @return array<int, TableOfToday|null> by the position of the grid; none for a grid that no stage made a table over,
     *                                       null for one that the stage of the drawn grids took first
     */
    private function findFirstTables(array $grids, object $draft, iterable $stages): array
    {
        $tables = [];

        foreach ($stages as $stage) {
            if (count($tables) === count($grids)) {
                break;
            }

            $draft = $stage->apply($draft);

            $name = StageTrace::shortNameOf($stage);
            $tableItems = array_filter($draft->items, static fn(object $item): bool => $item->block?->kind === BlockKind::Table);

            foreach (array_diff_key($grids, $tables) as $index => $grid) {
                $block = $this->findTableOver($grid, $tableItems);

                if ($block !== null) {
                    $tables[$index] = $name === self::STAGE_OF_DRAWN_GRIDS ? null : ['stage' => $name, 'rows' => count($block->rows), 'columns' => count($block->rows[0]->cells)];
                }
            }
        }

        return $tables;
    }

    /**
     * @param DrawnGrid            $grid
     * @param array<int, FlowItem> $tableItems the table blocks of the draft, in its order
     *
     * @return \PdfReader\Document\TextBlock|null the first of them that stands over a cell of the grid
     */
    private function findTableOver(object $grid, array $tableItems): ?object
    {
        foreach ($tableItems as $item) {
            $bounds = $item->bounds();

            if ($item->pageIndex === $grid->pageIndex && $bounds !== null && $this->overlapsACell($grid, $bounds)) {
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
