<?php

declare(strict_types=1);

namespace PdfReader\Tests\Unit\Corpus;

use PdfReader\Corpus\GridMeasure;
use PdfReader\Document\TableCell;
use PdfReader\Document\TableRow;
use PdfReader\Document\TextBlock;
use PdfReader\Layout\DrawnGrid;
use PdfReader\Layout\DrawnGridCell;
use PdfReader\Layout\LayoutPage;
use PdfReader\Layout\PageTurn;
use PdfReader\Layout\PdfLayout;
use PdfReader\Layout\TextDirection;
use PdfReader\Profile\Profile;
use PdfReader\Structure\AmountText;
use PdfReader\Structure\DrawnGridTableDetector;
use PdfReader\Structure\FlowBounds;
use PdfReader\Structure\FlowItem;
use PdfReader\Structure\StructureDraft;
use PdfReader\Structure\StructureStage;
use PdfReader\Tests\Support\DrawnPageFixture;
use PHPUnit\Framework\TestCase;

final class GridMeasureTest extends TestCase
{
    public function testGivesPageBoxInPointsAndTheDrawnRowsColumnsAndEnclosedCells(): void
    {
        $measured = $this->measure($this->layout([$this->grid(1)]), []);

        self::assertSame([[
            'page' => 2,
            'box' => [20.0, 40.0, 200.0, 100.0],
            'rows' => 2,
            'columns' => 2,
            'enclosedCells' => 2,
            'tableOfToday' => null,
        ]], $measured);
    }

    public function testNamesTheFirstStageAfterWhichATableStandsOverACell(): void
    {
        // The grid of the first page stays without a table, so every stage runs.
        $measured = $this->measure($this->layout([$this->grid(1), $this->grid(0)]), [
            new AddsNothing(),
            new AddsATable(1, new FlowBounds(70.0, 40.0, 80.0, 100.0), 2, 3),
            new AddsATable(1, new FlowBounds(70.0, 40.0, 80.0, 100.0), 9, 9),
        ]);

        self::assertSame(['stage' => 'AddsATable', 'rows' => 2, 'columns' => 3], $measured[0]['tableOfToday']);
        self::assertNull($measured[1]['tableOfToday']);
    }

    public function testATableThatOnlyOverlapsAPlaceWithoutACellIsNoneOfTheGrid(): void
    {
        // The grid has no cell at its lower right.
        $measured = $this->measure($this->layout([$this->grid(1)]), [new AddsATable(1, new FlowBounds(120.0, 200.0, 140.0, 280.0), 2, 2)]);

        self::assertNull($measured[0]['tableOfToday']);
    }

    public function testATableThatOnlyTouchesACellIsNoneOfTheGrid(): void
    {
        $measured = $this->measure($this->layout([$this->grid(1)]), [new AddsATable(1, new FlowBounds(10.0, 30.0, 60.0, 300.0), 2, 2)]);

        self::assertNull($measured[0]['tableOfToday']);
    }

    public function testATableOfAnotherPageIsNoneOfTheGrid(): void
    {
        $measured = $this->measure($this->layout([$this->grid(1)]), [new AddsATable(0, new FlowBounds(70.0, 40.0, 80.0, 100.0), 2, 2)]);

        self::assertNull($measured[0]['tableOfToday']);
    }

    public function testABlockThatIsNoTableIsNoneOfTheGrid(): void
    {
        $stage = new class implements StructureStage {
            public function apply(StructureDraft $draft): StructureDraft
            {
                return $draft->withItems([FlowItem::ofBlock(TextBlock::paragraph('x'), 1, 900.0, new FlowBounds(70.0, 40.0, 80.0, 100.0))]);
            }
        };

        self::assertNull($this->measure($this->layout([$this->grid(1)]), [$stage])[0]['tableOfToday']);
    }

    public function testOnAPageSetSidewaysTheGridIsTurnedForTheTablesAndKeptAsDrawnInTheBox(): void
    {
        $turn = new PageTurn(TextDirection::QuarterTurnRight, 600.0, 900.0);
        // The turned page is as high as the sheet is wide.
        $layout = $this->layout([$this->grid(1)], [1 => $turn], 600.0);
        [$left, $top, $right, $bottom] = $turn->turnBox(40.0, 70.0, 100.0, 80.0);

        $measured = $this->measure($layout, [new AddsATable(1, new FlowBounds($top, $left, $bottom, $right), 2, 2)]);

        self::assertNotNull($measured[0]['tableOfToday']);
        self::assertSame([20.0, 40.0, 200.0, 100.0], $measured[0]['box']);
    }

    public function testOnlyTheTablesOfAStageAreAskedForTheirBounds(): void
    {
        $stage = new class implements StructureStage {
            public function apply(StructureDraft $draft): StructureDraft
            {
                $paragraph = FlowItem::ofBlock(TextBlock::paragraph('x'), 1, 900.0, new FlowBounds(70.0, 40.0, 80.0, 100.0));
                $table = FlowItem::ofBlock(TextBlock::table([new TableRow([new TableCell('x')])]), 1, 900.0, new FlowBounds(70.0, 40.0, 80.0, 100.0));

                return $draft->withItems([$paragraph, FlowItem::ofBlock(TextBlock::paragraph('y'), 1, 900.0), $table]);
            }
        };

        $measured = $this->measure($this->layout([$this->grid(1)]), [$stage]);

        self::assertSame(1, $measured[0]['tableOfToday']['rows'] ?? null);
    }

    public function testAGridWhoseSheetHasAnotherSizeThanThePageIsNotCompared(): void
    {
        // 2 % of the page height of 900 pixels are 18.
        $layout = $this->layout([$this->grid(1, 918.0), $this->grid(1, 919.0)]);

        $measured = $this->measure($layout, [new AddsATable(1, new FlowBounds(70.0, 40.0, 80.0, 100.0), 2, 2)]);

        self::assertNotNull($measured[0]['tableOfToday']);
        self::assertArrayNotHasKey('isNotComparable', $measured[0]);
        self::assertNull($measured[1]['tableOfToday']);
        self::assertTrue($measured[1]['isNotComparable'] ?? false);
    }

    public function testMarksAGridOfCellsDrawnApart(): void
    {
        $measured = $this->measure(DrawnPageFixture::layout('de-kindergeld-form', 1), []);

        self::assertSame([true, false, false], array_map(static fn(array $grid): bool => $grid['isOfCellsDrawnApart'] ?? false, $measured));
        self::assertArrayNotHasKey('isOfCellsDrawnApart', $measured[1]);
    }

    public function testATableOfTheStageForDrawnGridsIsNoTableOfTodayAndSettlesTheGrid(): void
    {
        require_once __DIR__ . '/DrawnGridTableDetectorStandIn.php';

        $measured = $this->measure($this->layout([$this->grid(1), $this->grid(0)]), [
            new \PdfReader\Tests\Unit\Corpus\StandIn\DrawnGridTableDetector(new AddsATable(1, new FlowBounds(70.0, 40.0, 80.0, 100.0), 2, 2)),
            new AddsATable(1, new FlowBounds(70.0, 40.0, 80.0, 100.0), 9, 9),
        ]);

        self::assertNull($measured[0]['tableOfToday']);
    }

    public function testNamesTheTableOrTheRefusalOfTheStageForDrawnGrids(): void
    {
        // Page 121 of jorf-20230930-p000: the third grid has one column, the first a label beside three rows (three times).
        $layout = DrawnPageFixture::layout('jorf-20230930-p000', 121);

        $measured = $this->measure($layout, Profile::standard()->stages);

        self::assertSame([null, 'NoTextSideBySide', null, null, 'NoTextSideBySide', null], array_column($measured, 'refusal'));
        self::assertSame(['rows' => 10, 'columns' => 4, 'spannedCells' => 3], $measured[0]['table'] ?? null);
        self::assertArrayNotHasKey('table', $measured[1]);
        self::assertSame([null], array_unique(array_column($measured, 'tableOfToday')));
    }

    public function testNamesAGridWhoseTextStandsInTheTableOfAnotherOne(): void
    {
        $stages = [new DrawnGridTableDetector(new AmountText())];
        $inACell = $this->measure(DrawnPageFixture::layout('gr-25.2044.01', 37), $stages);
        self::assertSame([null, 'InACellOfATable'], array_column($inACell, 'refusal'));

        $layout = DrawnPageFixture::layout('ag-zofingen-er', 15);
        $grid = $layout->drawnGrids[0];
        $firstRows = new DrawnGrid(0, $grid->columnEdges, array_slice($grid->rowEdges, 0, 4), array_slice($grid->cells, 0, 18), false, false, $grid->sheetWidth, $grid->sheetHeight);
        $underAnotherOne = $this->measure($layout->withDrawnGrids([$grid, $firstRows]), $stages);
        self::assertSame([null, 'TextOfAnotherTable'], array_column($underAnotherOne, 'refusal'));
    }

    public function testAProfileWithoutTheStageForDrawnGridsHasNoRefusals(): void
    {
        $layout = DrawnPageFixture::layout('jorf-20230930-p000', 121);
        $stages = array_filter(Profile::standard()->stages, static fn(StructureStage $stage): bool => !$stage instanceof DrawnGridTableDetector);

        self::assertArrayNotHasKey('refusal', $this->measure($layout, array_values($stages))[0]);
    }

    public function testMeasuresOnlyALayoutThatHasDrawnGrids(): void
    {
        $layoutOfAnOlderState = new class {
            public function withVectorRegions(): self
            {
                return $this;
            }
        };

        self::assertTrue(GridMeasure::canMeasure($this->layout([])));
        self::assertFalse(GridMeasure::canMeasure($layoutOfAnOlderState));
    }

    public function testWritesOneGridPerLine(): void
    {
        self::assertSame(
            "[\n{\"page\":1,\"box\":[1.5,2]},\n{\"page\":2,\"box\":[]}\n]\n",
            GridMeasure::json([['page' => 1, 'box' => [1.5, 2.0]], ['page' => 2, 'box' => []]]),
        );
        self::assertSame("[]\n", GridMeasure::json([]));
    }

    public function testRunsNoStageForALayoutWithoutGrids(): void
    {
        $stage = new class implements StructureStage {
            public function apply(StructureDraft $draft): StructureDraft
            {
                throw new \LogicException('must not run');
            }
        };

        self::assertSame([], $this->measure($this->layout([]), [$stage]));
    }

    /**
     * @param list<StructureStage> $stages
     *
     * @return list<array<string, mixed>>
     */
    private function measure(PdfLayout $layout, array $stages): array
    {
        return (new GridMeasure())->ofLayout($layout, StructureDraft::fromLayout($layout), $stages);
    }

    /**
     * @param list<DrawnGrid>      $grids
     * @param array<int, PageTurn> $pageTurns
     */
    private function layout(array $grids, array $pageTurns = [], float $secondPageHeight = 900.0): PdfLayout
    {
        return (new PdfLayout([new LayoutPage(900.0, []), new LayoutPage($secondPageHeight, [])], pageTurns: $pageTurns))->withDrawnGrids($grids);
    }

    /** Two columns and two rows on the sheet from (30, 60) to (300, 150) pixels; no cell at the lower right. */
    private function grid(int $pageIndex, float $sheetHeight = 900.0): DrawnGrid
    {
        return new DrawnGrid($pageIndex, [30.0, 150.0, 300.0], [60.0, 90.0, 150.0], [
            new DrawnGridCell(0, 0, 1, 1, true),
            new DrawnGridCell(0, 1, 1, 1, true),
            new DrawnGridCell(1, 0, 1, 1, false),
        ], false, false, 600.0, $sheetHeight);
    }
}

final class AddsNothing implements StructureStage
{
    public function apply(StructureDraft $draft): StructureDraft
    {
        return $draft;
    }
}

final class AddsATable implements StructureStage
{
    public function __construct(
        private readonly int $pageIndex,
        private readonly FlowBounds $bounds,
        private readonly int $rows,
        private readonly int $columns,
    ) {}

    public function apply(StructureDraft $draft): StructureDraft
    {
        $rows = array_fill(0, $this->rows, new TableRow(array_fill(0, $this->columns, new TableCell('x'))));
        $table = FlowItem::ofBlock(TextBlock::table($rows), $this->pageIndex, 900.0, $this->bounds);

        // In front, so that a later table is the first of the draft.
        return $draft->withItems([$table, ...$draft->items]);
    }
}
