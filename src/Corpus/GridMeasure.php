<?php

declare(strict_types=1);

namespace PdfReader\Corpus;

use PdfReader\Document\BlockKind;
use PdfReader\Document\TableRow;
use PdfReader\Layout\DrawnGrid;
use PdfReader\Layout\PageRules;
use PdfReader\Layout\PdfLayout;
use PdfReader\Layout\SvgDrawingReader;
use PdfReader\Structure\AmountText;
use PdfReader\Structure\DrawnGridRule;
use PdfReader\Structure\FlowBounds;
use PdfReader\Structure\FlowItem;
use PdfReader\Structure\GraphicRegionFilter;
use PdfReader\Structure\StructureDraft;
use PdfReader\Structure\StructureStage;

/**
 * The measure of the drawn grids of a document: where each one stands, how many rows and columns are drawn and whether
 * the stages make a table of it, found by running them one by one. A table of today is one of a stage other than the one
 * that reads the drawn grids; for this one the measure asks its rule why it leaves a grid, and names the table it makes of
 * one. Of a grid that a table of today touches it says what that stage would make of it (TouchedGridMeasure).
 *
 * The worker of the corpus comparison loads this file against git states, for those whose layout has drawn grids only: it
 * takes the layout, the draft and the stages as plain objects. The types named in its comments are those of this checkout.
 *
 * @phpstan-import-type TableOfToday from GridScore
 * @phpstan-import-type TableOfTheGrid from GridScore
 *
 * @phpstan-type Comparison array{isHalfATable: bool, tableCount: int, hasTextInTheTableOfThePageBefore?: true, wouldBe?: array<string, mixed>, wouldBeRefusal?: string}
 * @phpstan-type Findings array{tablesOfToday: array<int, TableOfToday|null>, comparisons: array<int, Comparison>, refusals: array<int, string|null>, tables: array<int, TableOfTheGrid>}
 *
 * @internal Part of the corpus tool, not part of the public API (use CorpusCommand, PdfSource and its loaders).
 */
final class GridMeasure
{
    private const int DECIMALS_OF_POINTS = 2;

    /** What the measure says of a grid that is a table by the rule and got none: grids before it took the text of its cells. */
    private const string TAKEN_BY_ANOTHER_TABLE = 'TextOfAnotherTable';

    private const array NO_FINDINGS = ['tablesOfToday' => [], 'comparisons' => [], 'refusals' => [], 'tables' => []];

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
     *                                    bottom in points of the sheet), rows, columns, enclosedCells, tableOfToday;
     *                                    where the profile reads drawn grids, refusal (a case of DrawnGridRefusal or
     *                                    "TextOfAnotherTable", null for a grid that is a table) and table (rows, columns, spannedCells) for a
     *                                    grid the stage made a table; for a grid with a tableOfToday, and for one whose
     *                                    text stands in the table of the page before, what
     *                                    TouchedGridMeasure::describeGrid() says; isOfCellsDrawnApart (true) for a grid
     *                                    whose cells do not touch; and isNotComparable (true) for a grid whose drawing
     *                                    has another size than the page
     */
    public function ofLayout(object $layout, object $draft, iterable $stages): array
    {
        $comparableGrids = array_filter($this->turnGridsWithTheirPages($layout), fn(object $grid): bool => $this->hasTheSizeOfItsPage($grid, $layout));
        $findings = $comparableGrids === [] ? self::NO_FINDINGS : $this->runStages($comparableGrids, $draft, $stages);
        $grids = [];

        foreach ($layout->drawnGrids as $index => $grid) {
            $description = $this->describeGrid($grid, $findings['tablesOfToday'][$index] ?? null);
            $description += array_key_exists($index, $findings['refusals']) ? ['refusal' => $findings['refusals'][$index]] : [];
            $description += isset($findings['tables'][$index]) ? ['table' => $findings['tables'][$index]] : [];
            // Git states before the cells drawn apart have no such property.
            $description += ($grid->isOfCellsDrawnApart ?? false) ? ['isOfCellsDrawnApart' => true] : [];
            $description += $findings['comparisons'][$index] ?? [];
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
     * @return Findings by the position of the grid: the first table over it (none for a grid that no stage made a table over,
     *                  null for one that the stage of the drawn grids took first), and the refusal and the table of that stage
     */
    private function runStages(array $grids, object $draft, iterable $stages): array
    {
        $findings = self::NO_FINDINGS;
        $draftOfTheLayout = $draft;

        foreach ($stages as $stage) {
            $name = StageTrace::shortNameOf($stage);
            $draftBefore = $draft;
            $draft = $stage->apply($draft);
            $tableItems = self::findTableItems($draft);

            if ($name === self::STAGE_OF_DRAWN_GRIDS) {
                $findings = [...$findings, ...$this->judgeStageOfDrawnGrids($grids, $draftBefore, $tableItems)];
                $findings['comparisons'] = $this->compareWithToday($grids, $findings, $draftOfTheLayout, $draftBefore);
            }

            foreach (array_diff_key($grids, $findings['tablesOfToday']) as $index => $grid) {
                $block = $this->findTablesOver($grid, $tableItems)[0] ?? null;

                if ($block !== null) {
                    $findings['tablesOfToday'][$index] = $name === self::STAGE_OF_DRAWN_GRIDS ? null : ['stage' => $name, 'rows' => count($block->rows), 'columns' => count($block->rows[0]->cells)];
                }
            }
        }

        return $findings;
    }

    /**
     * @param array<int, DrawnGrid> $grids
     * @param StructureDraft        $draft      as the stage gets it
     * @param array<int, FlowItem>  $tableItems right after it
     *
     * @return array{refusals: array<int, string|null>, tables: array<int, TableOfTheGrid>}
     */
    private function judgeStageOfDrawnGrids(array $grids, object $draft, array $tableItems): array
    {
        $refusals = $this->askForRefusals($grids, $draft);
        $tables = $this->findTablesOfTheGrids($grids, $tableItems);
        $withoutATable = array_diff_key(array_filter($refusals, is_null(...)), $tables);

        return ['refusals' => array_replace($refusals, array_fill_keys(array_keys($withoutATable), self::TAKEN_BY_ANOTHER_TABLE)), 'tables' => $tables];
    }

    /**
     * @param StructureDraft $draft
     *
     * @return array<int, FlowItem>
     */
    private static function findTableItems(object $draft): array
    {
        return array_filter($draft->items, static fn(object $item): bool => $item->block?->kind === BlockKind::Table);
    }

    /**
     * @param array<int, DrawnGrid> $grids
     * @param Findings              $findings         up to the stage of the drawn grids, with its refusals
     * @param StructureDraft        $draftOfTheLayout before any stage
     * @param StructureDraft        $draft            as the stage of the drawn grids gets it
     *
     * @return array<int, Comparison> of the grids with a table of today, and of those that the stage leaves because their
     *                                text stands in the table of the page before
     */
    private function compareWithToday(array $grids, array $findings, object $draftOfTheLayout, object $draft): array
    {
        $gridsToCompare = array_intersect_key($grids, $findings['tablesOfToday'] + array_filter($findings['refusals'], is_string(...)));

        if ($gridsToCompare === []) {
            return [];
        }

        $measure = new TouchedGridMeasure($draftOfTheLayout, $draft);
        $tableItems = self::findTableItems($draft);
        $comparisons = array_map(fn(object $grid): array => $measure->describeGrid($grid, $this->findTablesOver($grid, $tableItems)), $gridsToCompare);

        return array_filter($comparisons, static fn(array $comparison): bool => $comparison['tableCount'] > 0 || isset($comparison['hasTextInTheTableOfThePageBefore']));
    }

    /**
     * @param array<int, DrawnGrid> $grids
     * @param StructureDraft        $draft as the stage of the drawn grids gets it
     *
     * @return array<int, string|null>
     */
    private function askForRefusals(array $grids, object $draft): array
    {
        $draft = GraphicRegionFilter::judgeRegionsUnlessAlreadyJudged($draft, new AmountText());
        $rule = new DrawnGridRule();

        return array_map(static fn(object $grid): ?string => $rule->refusal($grid, $draft)?->name, $grids);
    }

    /**
     * @param array<int, DrawnGrid> $grids
     * @param array<int, FlowItem>  $tableItems right after the stage of the drawn grids, whose tables have the box of their grid
     *
     * @return array<int, TableOfTheGrid>
     */
    private function findTablesOfTheGrids(array $grids, array $tableItems): array
    {
        $tables = [];

        foreach ($grids as $index => $grid) {
            $boxOfTheGrid = [$grid->pageIndex, $grid->top(), $grid->left(), $grid->bottom(), $grid->right()];

            foreach ($tableItems as $item) {
                $bounds = $item->bounds();

                if ($bounds !== null && [$item->pageIndex, $bounds->top, $bounds->left, $bounds->bottom, $bounds->right] === $boxOfTheGrid) {
                    $tables[$index] = self::describeTable($item->block->rows ?? []);
                }
            }
        }

        return $tables;
    }

    /**
     * @param list<TableRow> $rows
     *
     * @return TableOfTheGrid
     */
    public static function describeTable(array $rows): array
    {
        $cells = array_merge(...array_map(static fn(object $row): array => $row->cells, $rows));

        return [
            'rows' => count($rows),
            'columns' => count($rows[0]->cells ?? []),
            'spannedCells' => count(array_filter($cells, static fn(object $cell): bool => $cell->rowspan > 1 || $cell->colspan > 1)),
        ];
    }

    /**
     * @param DrawnGrid            $grid
     * @param array<int, FlowItem> $tableItems the table blocks of the draft, in its order
     *
     * @return list<\PdfReader\Document\TextBlock> those that stand over a cell of the grid
     */
    private function findTablesOver(object $grid, array $tableItems): array
    {
        $tables = [];

        foreach ($tableItems as $item) {
            $bounds = $item->bounds();

            if ($item->block !== null && $item->pageIndex === $grid->pageIndex && $bounds !== null && $this->overlapsACell($grid, $bounds)) {
                $tables[] = $item->block;
            }
        }

        return $tables;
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
