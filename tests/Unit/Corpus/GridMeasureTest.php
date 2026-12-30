<?php

declare(strict_types=1);

namespace PdfReader\Tests\Unit\Corpus;

use PdfReader\Corpus\GridMeasure;
use PdfReader\Document\TableCell;
use PdfReader\Document\TableRow;
use PdfReader\Document\TextBlock;
use PdfReader\Layout\DrawnGrid;
use PdfReader\Layout\DrawnGridCell;
use PdfReader\Layout\LayoutLine;
use PdfReader\Layout\LayoutPage;
use PdfReader\Layout\PageTurn;
use PdfReader\Layout\PdfLayout;
use PdfReader\Layout\TextDirection;
use PdfReader\Profile\Profile;
use PdfReader\Structure\AmountText;
use PdfReader\Structure\DrawnGridTableDetector;
use PdfReader\Structure\DrawnGridText;
use PdfReader\Structure\FlowBounds;
use PdfReader\Structure\FlowItem;
use PdfReader\Structure\StructureDraft;
use PdfReader\Structure\StructureStage;
use PdfReader\Tests\Support\DrawnPageFixture;
use PHPUnit\Framework\Attributes\DataProvider;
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

    public function testSaysWhatTheStageForDrawnGridsWouldMakeOfAGridThatATableOfTodayTouches(): void
    {
        // Two columns of lines under a header row without lines between them; today they are one row.
        $measured = $this->measure(DrawnPageFixture::layout('thinkpython', 225), Profile::standard()->stages);

        self::assertSame(['stage' => 'TextCellTableDetector', 'rows' => 2, 'columns' => 2], $measured[0]['tableOfToday']);
        self::assertFalse($measured[0]['isHalfATable'] ?? null);
        self::assertSame([
            'rows' => 8, 'columns' => 2, 'spannedCells' => 0, 'sameWords' => true, 'wordsOnlyInTheGrid' => [], 'wordsOnlyInTheTables' => [],
        ], $measured[0]['wouldBe'] ?? null);
    }

    public function testNamesAGridOfWhichATableOfTodayHoldsOnlyAPart(): void
    {
        // The table of today is made of a piece of the header blocks.
        $measured = $this->measure(DrawnPageFixture::layout('gr-26.1326.01', 28), Profile::standard()->stages);

        self::assertSame([3, 2], [$measured[0]['tableOfToday']['rows'] ?? null, $measured[0]['tableOfToday']['columns'] ?? null]);
        self::assertTrue($measured[0]['isHalfATable'] ?? null);
        self::assertSame([11, 8, false], [$measured[0]['wouldBe']['rows'] ?? null, $measured[0]['wouldBe']['columns'] ?? null, $measured[0]['wouldBe']['sameWords'] ?? null]);
    }

    public function testNamesWhyTheStageForDrawnGridsWouldLeaveAGridThatATableOfTodayTouches(): void
    {
        // Two boxes one above the other: one drawn column.
        $grid = $this->measure(DrawnPageFixture::layout('ch-sz-stipendium-form', 3), Profile::standard()->stages)[5];

        self::assertSame('TableDetector', $grid['tableOfToday']['stage'] ?? null);
        self::assertSame('NoTextSideBySide', $grid['wouldBeRefusal'] ?? null);
        self::assertArrayNotHasKey('wouldBe', $grid);
    }

    public function testAGridInACellOfAGridThatWouldBeATableStaysTheTextOfThatCell(): void
    {
        $layout = DrawnPageFixture::layout('gr-25.2044.01', 37);
        $inner = new DrawnGridText($layout->drawnGrids[1]);
        $line = array_find($layout->pages[0]->lines, static fn(LayoutLine $line): bool => $inner->partByCell($line)['cells'] !== []);
        self::assertNotNull($line);

        $measured = $this->measure($layout, [new ReadsALineAsATable($line), new DrawnGridTableDetector(new AmountText())]);

        self::assertArrayHasKey('wouldBe', $measured[0]);
        self::assertSame('InACellOfATable', $measured[1]['wouldBeRefusal'] ?? null);
    }

    public function testComparesOnlyTheGridsThatATableOfTodayTouches(): void
    {
        $measured = $this->measure(DrawnPageFixture::layout('jorf-20230930-p000', 121), Profile::standard()->stages);

        self::assertSame([], array_column($measured, 'wouldBe'));
        self::assertSame([], array_column($measured, 'isHalfATable'));
    }

    public function testTheWordsAreThoseOfAllTablesOfTodayOverTheGrid(): void
    {
        $layout = DrawnPageFixture::layout('thinkpython', 225);
        $grid = $layout->drawnGrids[0];
        $lines = array_values(array_filter($layout->pages[0]->lines, static fn(LayoutLine $line): bool => $line->top > $grid->top() && $line->top < $grid->bottom()));
        $firstLine = new ReadsALineAsATable($lines[0]);
        $otherLines = array_map(static fn(LayoutLine $line): StructureStage => new ReadsALineAsATable($line), array_slice($lines, 1));
        $stage = new DrawnGridTableDetector(new AmountText());

        $all = $this->measure($layout, [$firstLine, ...$otherLines, $stage])[0];
        self::assertSame([false, true], [$all['isHalfATable'] ?? null, $all['wouldBe']['sameWords'] ?? null]);

        $half = $this->measure($layout, [$firstLine, $stage])[0];
        self::assertSame([true, false], [$half['isHalfATable'] ?? null, $half['wouldBe']['sameWords'] ?? null]);
        self::assertNotSame([], $half['wouldBe']['wordsOnlyInTheGrid'] ?? null);
        self::assertSame([], $half['wouldBe']['wordsOnlyInTheTables'] ?? null);
    }

    public function testNamesTheWordsOfTheTablesOfTodayThatStandOutsideTheGrid(): void
    {
        $layout = DrawnPageFixture::layout('thinkpython', 225);
        $grid = $layout->drawnGrids[0];
        $stages = [
            new ReadsALineAsATable($layout->pages[0]->lines[0], new FlowBounds($grid->top(), $grid->left(), $grid->bottom(), $grid->right())),
            new DrawnGridTableDetector(new AmountText()),
        ];

        $words = $this->measure($layout, $stages)[0]['wouldBe']['wordsOnlyInTheTables'] ?? [];

        // The running header "B.1. Order of growth 203": the grid holds the other words too.
        self::assertSame(['B', '203'], $words);
    }

    public function testATableOfTodayThatAlsoHoldsTheCaptionHasOtherWords(): void
    {
        $wouldBe = $this->measure(DrawnPageFixture::layoutAfterALine('arxiv-resnet', 7), Profile::standard()->stages)[0]['wouldBe'] ?? null;

        self::assertSame([false, []], [$wouldBe['sameWords'] ?? null, $wouldBe['wordsOnlyInTheGrid'] ?? null]);
        self::assertContains('bottleneck', $wouldBe['wordsOnlyInTheTables'] ?? []);
    }

    public function testTheMarkOfANoteIsReadAsItIsPrinted(): void
    {
        $layout = DrawnPageFixture::layout('thinkpython', 225);
        $grid = $layout->drawnGrids[0];
        $box = new FlowBounds($grid->top(), $grid->left(), $grid->bottom(), $grid->right());
        $stage = new class ($box) implements StructureStage {
            public function __construct(private readonly FlowBounds $box) {}

            public function apply(StructureDraft $draft): StructureDraft
            {
                $table = TextBlock::table([new TableRow([new TableCell("Marked\u{E000}7\u{E001}")])]);
                $note = TextBlock::footnote(7, '1', 'the seventh note of the document');

                return $draft->withItems([...$draft->items, FlowItem::ofBlock($table, 0, 900.0, $this->box), FlowItem::ofBlock($note, 0)]);
            }
        };

        $measured = $this->measure($layout, [$stage, new DrawnGridTableDetector(new AmountText())]);

        self::assertSame(['Marked1'], $measured[0]['wouldBe']['wordsOnlyInTheTables'] ?? null);
    }

    /**
     * @return iterable<string, array{int, \Closure(string): string, \Closure(string): string, bool}>
     */
    public static function placesOfTheFirstLine(): iterable
    {
        $same = static fn(string $text): string => $text;
        $none = static fn(string $text): string => '';
        $withoutSpacesAndHyphens = static fn(string $text): string => str_replace([' ', '-'], '', $text) . 'er';

        yield 'in the table of the page before' => [0, $same, $none, true];
        yield 'there without the gaps and the hyphen at the end of the line' => [0, $withoutSpacesAndHyphens, $none, true];
        yield 'in the tables of both pages' => [0, $same, $same, false];
        yield 'in no table of the pages' => [0, $none, $none, false];
        yield 'in a table of its own page' => [1, $same, $none, false];
    }

    /**
     * @param \Closure(string): string $textOfTheFirstLine  in the table that takes the line
     * @param \Closure(string): string $repeatedInTheOther  what the table of the other lines holds of it
     */
    #[DataProvider('placesOfTheFirstLine')]
    public function testNamesAGridWithTextInTheTableOfThePageBefore(int $pageIndex, \Closure $textOfTheFirstLine, \Closure $repeatedInTheOther, bool $isThere): void
    {
        // The upper grid of page 17: one box per column that goes on from page 16.
        $layout = DrawnPageFixture::layout('gr-23.5237.03', 16, 17);
        $lines = $this->findLinesInTheFirstGridOf($layout, 1);
        $first = array_shift($lines);
        self::assertNotNull($first);
        $texts = implode(' ', array_map(static fn(LayoutLine $line): string => $line->text, $lines));

        $grid = $this->measureTheFirstGridOf(1, $layout, [
            new ReadsLinesAsATable([$first], $pageIndex, $textOfTheFirstLine($first->text)),
            new ReadsLinesAsATable($lines, 1, $texts . ' ' . $repeatedInTheOther($first->text)),
        ]);

        self::assertFalse($grid['isHalfATable'] ?? null);
        self::assertSame($isThere, $grid['hasTextInTheTableOfThePageBefore'] ?? false);
    }

    public function testAHalfTableIsNotAskedForTextOnThePageBefore(): void
    {
        $layout = DrawnPageFixture::layout('gr-23.5237.03', 16, 17);
        $lines = $this->findLinesInTheFirstGridOf($layout, 1);

        $grid = $this->measureTheFirstGridOf(1, $layout, [
            new ReadsLinesAsATable([$lines[0]], 0, $lines[0]->text),
            new ReadsLinesAsATable([$lines[1]], 1, $lines[1]->text),
        ]);

        self::assertTrue($grid['isHalfATable'] ?? null);
        self::assertArrayNotHasKey('hasTextInTheTableOfThePageBefore', $grid);
    }

    public function testNamesAGridWithoutATableWhoseTextStandsInTheTableOfThePageBefore(): void
    {
        // Every cell of the upper grid of page 13 goes on from page 12, so no table stands over it.
        $measured = $this->measure(DrawnPageFixture::layout('gr-23.5237.03-synopse', 11, 12, 13), Profile::standard()->stages);
        [$upper, $lower] = array_values(array_filter($measured, static fn(array $grid): bool => $grid['page'] === 3));

        self::assertNull($upper['tableOfToday']);
        self::assertTrue($upper['hasTextInTheTableOfThePageBefore'] ?? null);
        self::assertSame('SingleRow', $upper['wouldBeRefusal'] ?? null, 'alone it is one row');
        self::assertSame(0, $upper['tableCount'] ?? null);
        self::assertArrayNotHasKey('hasTextInTheTableOfThePageBefore', $lower);
    }

    public function testAWordCountsAsOftenAsItIsMissing(): void
    {
        $layout = DrawnPageFixture::layout('thinkpython', 225);
        $grid = $layout->drawnGrids[0];
        $box = new FlowBounds($grid->top(), $grid->left(), $grid->bottom(), $grid->right());
        // The grid holds "for" twice and "O" seven times.
        $stages = [new AddsATable(0, $box, 1, 3, 'O for for'), new DrawnGridTableDetector(new AmountText())];

        $words = $this->measure($layout, $stages)[0]['wouldBe'] ?? [];

        self::assertSame(array_fill(0, 4, 'for'), $words['wordsOnlyInTheTables'] ?? null);
        self::assertSame(4, array_count_values($words['wordsOnlyInTheGrid'] ?? [])['O'] ?? 0);
    }

    public function testCountsTheTablesOfTodayOverAGrid(): void
    {
        $layout = DrawnPageFixture::layout('thinkpython', 225);
        $lines = array_values(array_filter($layout->pages[0]->lines, static fn(LayoutLine $line): bool => $line->top > $layout->drawnGrids[0]->top() && $line->top < $layout->drawnGrids[0]->bottom()));

        $measured = $this->measure($layout, [new ReadsALineAsATable($lines[0]), new ReadsALineAsATable($lines[1]), new DrawnGridTableDetector(new AmountText())]);

        self::assertSame(2, $measured[0]['tableCount'] ?? null);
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
     * @return list<LayoutLine>
     */
    private function findLinesInTheFirstGridOf(PdfLayout $layout, int $pageIndex): array
    {
        $grid = array_find($layout->drawnGrids, static fn(DrawnGrid $grid): bool => $grid->pageIndex === $pageIndex) ?? throw new \LogicException('No grid on the page.');
        $text = new DrawnGridText($grid);

        return array_values(array_filter($layout->pages[$pageIndex]->lines, static fn(LayoutLine $line): bool => $text->partByCell($line)['cells'] !== []));
    }

    /**
     * @param list<StructureStage> $stages before the one of the drawn grids
     *
     * @return array<string, mixed>
     */
    private function measureTheFirstGridOf(int $pageIndex, PdfLayout $layout, array $stages): array
    {
        $measured = $this->measure($layout, [...$stages, new DrawnGridTableDetector(new AmountText())]);

        return array_find($measured, static fn(array $grid): bool => $grid['page'] === $pageIndex + 1) ?? [];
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
        private readonly string $text = 'x',
    ) {}

    public function apply(StructureDraft $draft): StructureDraft
    {
        $rows = array_fill(0, $this->rows, new TableRow(array_fill(0, $this->columns, new TableCell($this->text))));
        $table = FlowItem::ofBlock(TextBlock::table($rows), $this->pageIndex, 900.0, $this->bounds);

        // In front, so that a later table is the first of the draft.
        return $draft->withItems([$table, ...$draft->items]);
    }
}

/** Makes a table of one cell of a line of the first page. */
final class ReadsALineAsATable implements StructureStage
{
    public function __construct(private readonly LayoutLine $line, private readonly ?FlowBounds $bounds = null) {}

    public function apply(StructureDraft $draft): StructureDraft
    {
        $table = TextBlock::table([new TableRow([new TableCell($this->line->text)])]);

        return $draft->withItems(array_map(
            fn(FlowItem $item): FlowItem => $item->line === $this->line ? FlowItem::ofBlock($table, 0, $item->pageHeight, $this->bounds ?? $item->bounds()) : $item,
            $draft->items,
        ));
    }
}

/** Takes lines out of the draft and puts a table of one cell on a page, in the place of the first line. */
final class ReadsLinesAsATable implements StructureStage
{
    /**
     * @param non-empty-list<LayoutLine> $lines
     */
    public function __construct(private readonly array $lines, private readonly int $pageIndex, private readonly string $text) {}

    public function apply(StructureDraft $draft): StructureDraft
    {
        $line = $this->lines[0];
        $bounds = new FlowBounds($line->top, $line->left, $line->top + $line->height, $line->right);
        $table = FlowItem::ofBlock(TextBlock::table([new TableRow([new TableCell($this->text)])]), $this->pageIndex, 900.0, $bounds);

        return $draft->withItems([...array_values(array_filter($draft->items, fn(FlowItem $item): bool => !in_array($item->line, $this->lines, true))), $table]);
    }
}
