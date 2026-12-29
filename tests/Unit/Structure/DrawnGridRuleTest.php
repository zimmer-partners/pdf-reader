<?php

declare(strict_types=1);

namespace PdfReader\Tests\Unit\Structure;

use PdfReader\Document\TableCell;
use PdfReader\Document\TableRow;
use PdfReader\Document\TextBlock;
use PdfReader\Layout\DrawnGrid;
use PdfReader\Layout\DrawnGridCell;
use PdfReader\Layout\Region;
use PdfReader\Layout\RegionKind;
use PdfReader\Layout\VectorRegion;
use PdfReader\Structure\DrawnGridRefusal;
use PdfReader\Structure\DrawnGridRule;
use PdfReader\Structure\FlowBounds;
use PdfReader\Structure\FlowItem;
use PdfReader\Structure\StructureDraft;
use PdfReader\Tests\Support\DrawnPageFixture;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * One real page per condition (tests/fixtures/SOURCES.md). No grid of the corpora is refused for the double page or for the
 * text of a graphic alone: there the page is real, and the half of the page or the graphic is added.
 */
final class DrawnGridRuleTest extends TestCase
{
    /**
     * @return iterable<string, array{string, int, int}>
     */
    public static function provideTables(): iterable
    {
        yield 'a full grid' => ['ag-zofingen-er', 15, 0];
        yield 'a header cell over five columns' => ['bt-drs-19-25160', 8, 0];
        yield 'columns closer than the text cells of today' => ['jorf-20230930-p000', 121, 0];
        yield 'double lines' => ['thinkpython', 225, 0];
        yield 'the bars of a project plan inside its rows' => ['bl-afp-2027-2030', 173, 0];
    }

    #[DataProvider('provideTables')]
    public function testAGridWithTextSideBySideIsATable(string $document, int $page, int $number): void
    {
        $draft = DrawnPageFixture::draft($document, $page);

        self::assertNull(new DrawnGridRule()->refusalBeforeTheTables($draft->drawnGrids[$number], $draft));
        self::assertNull(new DrawnGridRule()->refusal($draft->drawnGrids[$number], $draft));
    }

    public function testTheBarsOfAProjectPlanLieOnItsLinesDown(): void
    {
        $plan = DrawnPageFixture::grid('bl-afp-2027-2030', 173);

        self::assertTrue($plan->hasAFillOnALineDown);
        self::assertFalse($plan->hasAFillOnALineAcross);
    }

    public function testBoxesJoinedByArrowsHoldTextSideBySideInOpenCellsOnly(): void
    {
        self::assertSame(DrawnGridRefusal::NoTextSideBySide, $this->refusalOf('thinkpython', 130));

        $draft = DrawnPageFixture::draft('thinkpython', 200);
        $grid = $draft->drawnGrids[0];

        self::assertSame(DrawnGridRefusal::NoTextSideBySide, new DrawnGridRule()->refusalBeforeTheTables($grid, $draft));

        $enclosedCells = array_map(static fn(DrawnGridCell $cell): DrawnGridCell => new DrawnGridCell($cell->firstRow, $cell->firstColumn, $cell->rowCount, $cell->columnCount, true), $grid->cells);
        $ifEveryCellWereEnclosed = new DrawnGrid($grid->pageIndex, $grid->columnEdges, $grid->rowEdges, $enclosedCells, false, false, $grid->sheetWidth, $grid->sheetHeight);
        self::assertNull(new DrawnGridRule()->refusalBeforeTheTables($ifEveryCellWereEnclosed, $draft));
    }

    public function testAGridWithTextInOneColumnOnlyIsNoTable(): void
    {
        $draft = DrawnPageFixture::draft('jorf-20230930-p000', 117);

        self::assertCount(2, $draft->drawnGrids[1]->columnEdges);
        self::assertSame(DrawnGridRefusal::NoTextSideBySide, new DrawnGridRule()->refusalBeforeTheTables($draft->drawnGrids[1], $draft));
    }

    public function testTheBarsOfAChartStandOnItsGridLines(): void
    {
        // The labels of its bars stand in enclosed cells side by side.
        self::assertSame(DrawnGridRefusal::FillOnALine, $this->refusalOf('gr-26.5190.01', 30));
    }

    public function testAMapInACellIsAGraphic(): void
    {
        self::assertSame(DrawnGridRefusal::HoldsAGraphic, $this->refusalOf('gr-25.0711.01', 17));
    }

    public function testTheGridOfADoublePageIsLeft(): void
    {
        $draft = DrawnPageFixture::draft('ag-zofingen-er', 15);
        $half = new Region(0.0, 1200.0, [], RegionKind::Unclear, 0, 0, half: 'left');

        $doublePage = new StructureDraft($draft->items, [], columnRegions: [[$half]], regionsJudgedAsGraphics: []);

        self::assertSame(DrawnGridRefusal::Spread, new DrawnGridRule()->refusalBeforeTheTables($draft->drawnGrids[0], $doublePage));
    }

    public function testTheTextOfAGraphicIsNoTextOfAGrid(): void
    {
        $draft = DrawnPageFixture::draft('ag-zofingen-er', 15);
        $grid = $draft->drawnGrids[0];
        $graphic = new VectorRegion(0, $grid->top(), $grid->left(), $grid->bottom(), $grid->right(), 1, $grid->sheetHeight);
        $elsewhere = new VectorRegion(1, $grid->top(), $grid->left(), $grid->bottom(), $grid->right(), 1, $grid->sheetHeight);

        self::assertSame(DrawnGridRefusal::TextOfAGraphic, new DrawnGridRule()->refusalBeforeTheTables($grid, $draft->withRegionsJudgedAsGraphics([$graphic])));
        self::assertNull(new DrawnGridRule()->refusalBeforeTheTables($grid, $draft->withRegionsJudgedAsGraphics([$elsewhere])));
    }

    public function testATableOverOneCellKeepsTheWholeGrid(): void
    {
        $draft = DrawnPageFixture::draft('bl-afp-2027-2030', 211);
        $plan = $draft->drawnGrids[1];
        $cell = $plan->boxOf($plan->cells[array_key_last($plan->cells)]);
        $overACell = $this->withTable($draft, new FlowBounds($cell['top'] + 1.0, $cell['left'] + 1.0, $cell['bottom'] + 20.0, $cell['right'] + 20.0));
        $besideTheGrid = $this->withTable($draft, new FlowBounds($plan->bottom(), $plan->left(), $plan->bottom() + 50.0, $plan->right()));

        self::assertSame(DrawnGridRefusal::TouchedByATable, new DrawnGridRule()->refusal($plan, $overACell));
        self::assertNull(new DrawnGridRule()->refusalBeforeTheTables($plan, $overACell), 'the stages before the tables do not ask for them');
        self::assertNull(new DrawnGridRule()->refusal($plan, $besideTheGrid), 'a table that ends where the grid begins does not touch it');
    }

    public function testOneRuleAnswersForEveryDraftItIsAskedWith(): void
    {
        $draft = DrawnPageFixture::draft('ag-zofingen-er', 15);
        $rule = new DrawnGridRule();

        self::assertNull($rule->refusalBeforeTheTables($draft->drawnGrids[0], $draft));
        self::assertSame(DrawnGridRefusal::NoTextSideBySide, $rule->refusalBeforeTheTables($draft->drawnGrids[0], $draft->withItems([])));
    }

    private function refusalOf(string $document, int $page): ?DrawnGridRefusal
    {
        $draft = DrawnPageFixture::draft($document, $page);

        return new DrawnGridRule()->refusalBeforeTheTables($draft->drawnGrids[0], $draft);
    }

    private function withTable(StructureDraft $draft, FlowBounds $bounds): StructureDraft
    {
        $table = FlowItem::ofBlock(TextBlock::table([new TableRow([new TableCell('A'), new TableCell('B')])]), 0, $draft->items[0]->pageHeight, $bounds);

        return $draft->withItems([...$draft->items, $table]);
    }
}
