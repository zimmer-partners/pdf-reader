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
use PdfReader\Profile\Profile;
use PdfReader\Structure\DrawnGridRefusal;
use PdfReader\Structure\DrawnGridRule;
use PdfReader\Structure\DrawnGridTableDetector;
use PdfReader\Structure\FlowBounds;
use PdfReader\Structure\FlowItem;
use PdfReader\Structure\StructureDraft;
use PdfReader\Tests\Support\DrawnPageFixture;
use PdfReader\Tests\Support\LayoutBuilder;
use PdfReader\Tests\Support\MadeUpGrid;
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
        yield 'tinted cells with gaps between them' => ['gr-26.1326.01', 28, 0];
        yield 'lines between quarters that end under the names of the years' => ['bl-afp-2027-2030', 211, 1];
        yield 'cells with a frame each' => ['gr-24.5111.02', 2, 0];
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
        $draft = DrawnPageFixture::draft('thinkpython', 200);
        $grid = $draft->drawnGrids[0];

        self::assertSame(DrawnGridRefusal::NoTextSideBySide, new DrawnGridRule()->refusalBeforeTheTables($grid, $draft));

        $enclosedCells = array_map(static fn(DrawnGridCell $cell): DrawnGridCell => new DrawnGridCell($cell->firstRow, $cell->firstColumn, $cell->rowCount, $cell->columnCount, true), $grid->cells);
        $ifEveryCellWereEnclosed = new DrawnGrid($grid->pageIndex, $grid->columnEdges, $grid->rowEdges, $enclosedCells, false, false, $grid->sheetWidth, $grid->sheetHeight);
        self::assertNull(new DrawnGridRule()->refusalBeforeTheTables($ifEveryCellWereEnclosed, $draft));
    }

    public function testTheLabelsBesideTheSquaresOfALegendAreNoTextInThem(): void
    {
        $draft = DrawnPageFixture::draft('gr-26.5190.01', 26);
        $legend = $draft->drawnGrids[1];

        self::assertTrue($legend->isOfCellsDrawnApart);
        self::assertSame(DrawnGridRefusal::NoTextSideBySide, new DrawnGridRule()->refusalBeforeTheTables($legend, $draft));

        self::assertSame(DrawnGridRefusal::TextOfAGraphic, new DrawnGridRule()->refusalBeforeTheTables(self::withoutGaps($legend), $draft));
    }

    public function testTheLabelsBesideTheBoxesOfAFormAreNoTextInThem(): void
    {
        $draft = DrawnPageFixture::draft('de-kindergeld-form', 1);
        $boxes = $draft->drawnGrids[0];

        self::assertTrue($boxes->isOfCellsDrawnApart);
        self::assertSame(DrawnGridRefusal::NoTextSideBySide, new DrawnGridRule()->refusalBeforeTheTables($boxes, $draft));
        self::assertSame(DrawnGridRefusal::UnclearSideInAText, new DrawnGridRule()->refusalBeforeTheTables(self::withoutGaps($boxes), $draft), 'without the gaps the labels are text in the boxes');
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

    public function testALineThatEndsBesideATextIsNoBorder(): void
    {
        // The line of a train begins beside the time of its first stop and ends beside that of its last one.
        self::assertSame(DrawnGridRefusal::LineEndsBesideText, $this->refusalOf('ch-sbb-timetable', 1));
        self::assertNotSame([], DrawnPageFixture::draft('bl-afp-2027-2030', 211)->drawnGrids[1]->freeEndsDown, 'ends between two lines of text');
    }

    /**
     * @return iterable<string, array{list<array{float, float}>, bool}> the free ends (the text stands from 100 to 112 in the
     *                                                                    second row and in both columns), and whether they refuse
     */
    public static function provideFreeEnds(): iterable
    {
        yield 'none' => [[], false];
        yield 'beside the text' => [[[200.0, 106.0]], true];
        yield 'nearly above it' => [[[200.0, 102.9]], false];
        yield 'nearly below it' => [[[200.0, 109.1]], false];
        yield 'under it' => [[[200.0, 120.0]], false];
        yield 'beside the text of another cell' => [[[320.0, 106.0]], false];
        yield 'in the row above' => [[[200.0, 80.0]], false];
    }

    /**
     * @param list<array{float, float}> $freeEnds
     */
    #[DataProvider('provideFreeEnds')]
    public function testAnEndIsBesideATextFurtherInThanLinesThatNearlyTouch(array $freeEnds, bool $isRefused): void
    {
        $cells = [new DrawnGridCell(0, 0, 1, 1, true), new DrawnGridCell(0, 1, 1, 1, true), new DrawnGridCell(0, 2, 2, 1, true), new DrawnGridCell(1, 0, 1, 2, true)];
        $grid = new DrawnGrid(0, [100.0, 200.0, 300.0, 400.0], [60.0, 95.0, 130.0], $cells, false, false, 892.0, LayoutBuilder::PAGE_HEIGHT, freeEndsDown: $freeEnds);
        $lineOf = static fn(array $runs, float $top): FlowItem => FlowItem::ofLine(LayoutBuilder::lineWithRuns($runs, $top, height: 12.0), 0, LayoutBuilder::PAGE_HEIGHT);
        $draft = new StructureDraft([$lineOf([['Eins', 110.0, 140.0], ['Zwei', 210.0, 240.0]], 70.0), $lineOf([['Drei', 110.0, 140.0], ['Vier', 210.0, 240.0]], 100.0)], [], regionsJudgedAsGraphics: []);

        self::assertSame($isRefused ? DrawnGridRefusal::LineEndsBesideText : null, new DrawnGridRule()->refusalBeforeTheTables($grid, $draft));
    }

    public function testLinesBetweenTheLettersOfAWordAreADrawing(): void
    {
        self::assertSame(DrawnGridRefusal::TextOverSeveralSides, $this->refusalOf('thinkpython', 95));
    }

    /**
     * @return iterable<string, array{list<list<array{string, float, float}>>}> the pieces of each line
     */
    public static function provideTextsOverSides(): iterable
    {
        yield 'over one side of a single line' => [[[['Eins Zwei', 110.0, 290.0], ['Drei', 310.0, 390.0]]]];
        yield 'over two sides of one line of a table' => [[[['Neunhundert Neunhundert Neunhundert', 110.0, 390.0]], [['Eins', 110.0, 190.0], ['Zwei', 210.0, 290.0], ['Drei', 310.0, 390.0]]]];
    }

    /**
     * @param list<list<array{string, float, float}>> $lines
     */
    #[DataProvider('provideTextsOverSides')]
    public function testATextOverSidesMayBeThatOfSeveralCells(array $lines): void
    {
        $items = array_map(static fn(array $runs, int $row): FlowItem => FlowItem::ofLine(LayoutBuilder::lineWithRuns($runs, 107.0 + 30.0 * $row), 0, LayoutBuilder::PAGE_HEIGHT), $lines, array_keys($lines));

        self::assertNull(new DrawnGridRule()->refusalBeforeTheTables(MadeUpGrid::of([100.0, 200.0, 300.0, 400.0], [100.0, 130.0, 160.0]), new StructureDraft($items, [], regionsJudgedAsGraphics: [])));
    }

    public function testATextWhoseWordsNoSideCanPartKeepsTheGridFromBeingATable(): void
    {
        $lines = [[['Eins', 110.0, 190.0], ['Zwei', 210.0, 390.0]], [['Aufwand Personal', 150.0, 290.0]]];
        $items = array_map(static fn(array $runs, int $row): FlowItem => FlowItem::ofLine(LayoutBuilder::lineWithRuns($runs, 107.0 + 30.0 * $row), 0, LayoutBuilder::PAGE_HEIGHT), $lines, array_keys($lines));

        self::assertSame(DrawnGridRefusal::UnclearSideInAText, new DrawnGridRule()->refusalBeforeTheTables(MadeUpGrid::of([100.0, 200.0, 400.0], [100.0, 130.0, 160.0]), new StructureDraft($items, [], regionsJudgedAsGraphics: [])));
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

    public function testATableOfContentsOverACellKeepsTheGridToo(): void
    {
        $draft = DrawnPageFixture::draft('ag-zofingen-er', 15);
        $grid = $draft->drawnGrids[0];
        $blockOver = static fn(TextBlock $block): StructureDraft => $draft->withItems([
            ...$draft->items,
            FlowItem::ofBlock($block, 0, $draft->items[0]->pageHeight, new FlowBounds($grid->top(), $grid->left(), $grid->bottom(), $grid->right())),
        ]);

        self::assertSame(DrawnGridRefusal::TouchedByATable, new DrawnGridRule()->refusal($grid, $blockOver(TextBlock::tableOfContents('Inhalt', []))));
        self::assertNull(new DrawnGridRule()->refusal($grid, $blockOver(TextBlock::heading('Titel', 1, null))), 'a heading takes no text of the cells: the table stages see its lines');
    }

    public function testAGridWhoseCellWasTakenForAMarginNoteIsNoTable(): void
    {
        self::assertSame(DrawnGridRefusal::TextTakenOut, $this->refusalAfterTheTables('gr-23.1528.01', 45));
    }

    /**
     * @return iterable<string, array{\Closure(StructureDraft, list<FlowItem>): StructureDraft, list<array{string, float, float}>, float, bool}>
     *         where the line goes, its pieces and its upper edge, and whether a cell lacks it
     */
    public static function provideLinesTakenOut(): iterable
    {
        $asMarginNote = static fn(StructureDraft $draft, array $lines): StructureDraft => $draft->withLinesOfMarginNotes($lines);
        $asFootnote = static fn(StructureDraft $draft, array $lines): StructureDraft => $draft->withLinesOfFootnotes($lines);

        yield 'a margin note in a cell' => [$asMarginNote, [['Neun', 210.0, 290.0]], 137.0, true];
        yield 'a footnote in a cell' => [$asFootnote, [['1 Neun', 110.0, 190.0]], 137.0, true];
        yield 'a margin note beside the grid' => [$asMarginNote, [['Neun', 310.0, 390.0]], 137.0, false];
        yield 'a footnote below the grid' => [$asFootnote, [['1 Neun', 110.0, 190.0]], 167.0, false];
    }

    /**
     * @param \Closure(StructureDraft, list<FlowItem>): StructureDraft $takeOut
     * @param list<array{string, float, float}>                         $runs
     */
    #[DataProvider('provideLinesTakenOut')]
    public function testAGridWithoutATextOfItsCellsIsNoTable(\Closure $takeOut, array $runs, float $top, bool $isRefused): void
    {
        $draft = self::draftOfLines([[[['Eins', 110.0, 190.0], ['Zwei', 210.0, 290.0]], 107.0], [[['Drei', 110.0, 190.0]], 145.0]]);
        $lines = self::draftOfLines([[$runs, $top]])->items;

        self::assertSame($isRefused ? DrawnGridRefusal::TextTakenOut : null, new DrawnGridRule()->refusalBeforeTheTables(MadeUpGrid::of([100.0, 200.0, 300.0], [100.0, 130.0, 160.0]), $takeOut($draft, $lines)));
    }

    public function testTheLineOfAnotherPageIsNoTextOfTheGrid(): void
    {
        $draft = self::draftOfLines([[[['Eins', 110.0, 190.0], ['Zwei', 210.0, 290.0]], 107.0]]);
        $lineOfTheNextPage = FlowItem::ofLine(LayoutBuilder::lineWithRuns([['Neun', 110.0, 190.0]], 107.0), 1, LayoutBuilder::PAGE_HEIGHT);

        self::assertNull(new DrawnGridRule()->refusalBeforeTheTables(MadeUpGrid::of([100.0, 200.0, 300.0], [100.0, 130.0]), $draft->withLinesOfMarginNotes([$lineOfTheNextPage])));
    }

    public function testAGridWithSeveralRowsOfTheTextInOneCellIsNoTable(): void
    {
        self::assertSame(DrawnGridRefusal::RowsJoinedInACell, $this->refusalOf('gr-26.1097.01', 51));
    }

    /**
     * @return iterable<string, array{list<string>, list<string>, list<string>, bool}> the lines of the cell over two drawn
     *         rows and of the two cells beside it in the first of them ('' for no line at that height), and whether these
     *         are several rows joined
     */
    public static function provideLinesBesideACellOverTwoRows(): iterable
    {
        yield 'two rows in all cells' => [['Eins', 'Zwei'], ['Drei', 'Vier'], ['Fünf', 'Sechs'], true];
        yield 'two rows and the line of the drawn row below' => [['Eins', 'Zwei', 'Neun'], ['Drei', 'Vier'], ['Fünf', 'Sechs'], true];
        yield 'one name for both lines' => [['Eins'], ['Drei', 'Vier'], ['Fünf', 'Sechs'], false];
        yield 'a second line in one cell alone' => [['Eins', 'Zwei'], ['Drei', 'Vier'], ['Fünf'], false];
        yield 'lines at other heights' => [['Eins', 'Zwei', 'Neun'], ['Drei', 'Vier'], ['Fünf', '', 'Sechs'], false];
        yield 'one row' => [['Eins', 'Zwei'], ['Drei'], ['Fünf'], false];
    }

    /**
     * @param list<string> $over
     * @param list<string> $second
     * @param list<string> $third
     */
    #[DataProvider('provideLinesBesideACellOverTwoRows')]
    public function testTheLinesOfACellOverTwoRowsMayNameSeveralRows(array $over, array $second, array $third, bool $isRefused): void
    {
        $cells = [new DrawnGridCell(0, 0, 2, 1, true), new DrawnGridCell(0, 1, 1, 1, true), new DrawnGridCell(0, 2, 1, 1, true), new DrawnGridCell(1, 1, 1, 2, true)];
        $grid = new DrawnGrid(0, [100.0, 200.0, 300.0, 400.0], [100.0, 150.0, 180.0], $cells, false, false, 892.0, LayoutBuilder::PAGE_HEIGHT);
        $lines = [];

        foreach ([0, 1, 2] as $index) {
            $texts = array_filter([110 => $over[$index] ?? '', 210 => $second[$index] ?? '', 310 => $third[$index] ?? ''], static fn(string $text): bool => $text !== '');
            $runs = array_map(static fn(int $left, string $text): array => [$text, (float) $left, $left + 60.0], array_keys($texts), $texts);

            if ($runs !== []) {
                $lines[] = [$runs, 105.0 + 14.0 * $index];
            }
        }

        self::assertSame($isRefused ? DrawnGridRefusal::RowsJoinedInACell : null, new DrawnGridRule()->refusalBeforeTheTables($grid, self::draftOfLines($lines)));
    }

    public function testTheTintedHeadOfATableNobodyReadIsNoTable(): void
    {
        self::assertSame(DrawnGridRefusal::HeadOfTextBelow, $this->refusalAfterTheTables('gr-24.0790.01', 115, 1));
        self::assertNull($this->refusalAfterTheTables('gr-24.0790.01', 144), 'another stage has made a table of the rows below');
    }

    /**
     * @return iterable<string, array{list<array{list<array{string, float, float}>, float}>, bool}> the lines (their pieces and
     *         their upper edge) under a row of two cells that ends at 130, and whether they are the columns going on
     */
    public static function provideTextsBelowARow(): iterable
    {
        yield 'none' => [[], false];
        yield 'text in both columns' => [[[[['Neun', 110.0, 190.0], ['Zehn', 210.0, 290.0]], 135.0]], true];
        yield 'as two lines of nearly the same height' => [[[[['Neun', 110.0, 190.0]], 135.0], [[['Zehn', 210.0, 290.0]], 140.0]], true];
        yield 'text in both columns in the second line below' => [[[[['Neun', 110.0, 190.0]], 135.0], [[['Zehn', 110.0, 190.0], ['Elf', 210.0, 290.0]], 150.0]], true];
        yield 'text in one column' => [[[[['Neun', 110.0, 190.0]], 135.0], [[['Zehn', 110.0, 190.0]], 150.0]], false];
        yield 'one column after the other' => [[[[['Neun', 110.0, 190.0]], 135.0], [[['Zehn', 210.0, 290.0]], 150.0]], false];
        yield 'text over both columns' => [[[[['Neunhundert Neunhundert', 110.0, 290.0]], 135.0]], false];
        yield 'text in both columns after a gap' => [[[[['Neun', 110.0, 190.0], ['Zehn', 210.0, 290.0]], 160.0]], false];
        yield 'after a gap beside another text' => [[[[['Neun', 310.0, 390.0]], 135.0], [[['Zehn', 310.0, 390.0]], 149.0], [[['Elf', 110.0, 190.0], ['Zwölf', 210.0, 290.0]], 163.0]], false];
        yield 'text beside the grid' => [[[[['Neun', 110.0, 190.0], ['Zehn', 310.0, 390.0]], 135.0]], false];
    }

    /**
     * @param list<array{list<array{string, float, float}>, float}> $linesBelow
     */
    #[DataProvider('provideTextsBelowARow')]
    public function testARowWhoseColumnsGoOnBelowItIsAHead(array $linesBelow, bool $isAHead): void
    {
        $row = [[['Eins', 110.0, 190.0], ['Zwei', 210.0, 290.0]], 107.0];
        $draft = self::draftOfLines([$row, ...$linesBelow]);

        self::assertSame($isAHead ? DrawnGridRefusal::HeadOfTextBelow : null, new DrawnGridRule()->refusal(MadeUpGrid::of([100.0, 200.0, 300.0], [100.0, 130.0]), $draft));
    }

    public function testATableOfTwoRowsIsMoreThanAHead(): void
    {
        $lines = array_map(static fn(float $top): array => [[['Eins', 110.0, 190.0], ['Zwei', 210.0, 290.0]], $top], [107.0, 137.0, 165.0]);

        self::assertNull(new DrawnGridRule()->refusal(MadeUpGrid::of([100.0, 200.0, 300.0], [100.0, 130.0, 160.0]), self::draftOfLines($lines)));
    }

    public function testTheRowsOfTheNextGridAreNoTextBelowAHead(): void
    {
        $lines = array_map(static fn(float $top): array => [[['Eins', 110.0, 190.0], ['Zwei', 210.0, 290.0]], $top], [107.0, 137.0]);
        $upper = MadeUpGrid::of([100.0, 200.0, 300.0], [100.0, 130.0]);
        $draft = self::draftOfLines($lines, [$upper, MadeUpGrid::of([100.0, 200.0, 300.0], [132.0, 162.0])]);

        self::assertNull(new DrawnGridRule()->refusal($upper, $draft));
    }

    public function testAGridInACellOfATableIsTheTextOfTheCell(): void
    {
        $draft = DrawnPageFixture::draft('gr-25.2044.01', 37);
        [$outer, $inner] = $draft->drawnGrids;
        $rule = new DrawnGridRule();

        self::assertNull($rule->refusal($outer, $draft));
        self::assertNull($rule->refusalBeforeTheTables($inner, $draft));
        self::assertSame(DrawnGridRefusal::InACellOfATable, $rule->refusal($inner, $draft));

        $outerWithAnotherReason = new DrawnGrid(0, $outer->columnEdges, $outer->rowEdges, $outer->cells, true, false, $outer->sheetWidth, $outer->sheetHeight);
        $draftWithoutTheOuterTable = new StructureDraft($draft->items, [], regionsJudgedAsGraphics: [], drawnGrids: [$outerWithAnotherReason, $inner]);
        self::assertNull($rule->refusal($inner, $draftWithoutTheOuterTable));
    }

    /**
     * @return iterable<string, array{'columnEdges'|'rowEdges', bool}>
     */
    public static function provideSides(): iterable
    {
        yield 'left' => ['columnEdges', true];
        yield 'right' => ['columnEdges', false];
        yield 'top' => ['rowEdges', true];
        yield 'bottom' => ['rowEdges', false];
    }

    /**
     * @param 'columnEdges'|'rowEdges' $edges
     */
    #[DataProvider('provideSides')]
    public function testAGridThatReachesOutOfTheCellIsNotInIt(string $edges, bool $isFirst): void
    {
        $draft = DrawnPageFixture::draft('gr-25.2044.01', 37);
        [$outer, $inner] = $draft->drawnGrids;
        $moved = ['columnEdges' => $inner->columnEdges, 'rowEdges' => $inner->rowEdges];
        $moved[$edges][$isFirst ? 0 : count($moved[$edges]) - 1] = $isFirst ? $outer->{$edges}[0] - 1.0 : $outer->{$edges}[count($outer->{$edges}) - 1] + 1.0;
        $reachingOut = new DrawnGrid(0, $moved['columnEdges'], $moved['rowEdges'], $inner->cells, false, false, $inner->sheetWidth, $inner->sheetHeight);

        self::assertNotSame(DrawnGridRefusal::InACellOfATable, new DrawnGridRule()->refusal($reachingOut, $draft));
    }

    public function testTheRuleNeedsTheRegionsThatAreGraphics(): void
    {
        $draft = StructureDraft::fromLayout(DrawnPageFixture::layout('ag-zofingen-er', 15));

        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage('judgeRegionsUnlessAlreadyJudged');

        new DrawnGridRule()->refusalBeforeTheTables($draft->drawnGrids[0], $draft);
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

    /**
     * With the tables of the other stages, as DrawnGridTableDetector asks.
     */
    private function refusalAfterTheTables(string $document, int $page, int $number = 0): ?DrawnGridRefusal
    {
        $draft = StructureDraft::fromLayout(DrawnPageFixture::layout($document, $page));

        foreach (Profile::standard()->stages as $stage) {
            if ($stage instanceof DrawnGridTableDetector) {
                break;
            }

            $draft = $stage->apply($draft);
        }

        return new DrawnGridRule()->refusal($draft->drawnGrids[$number], $draft);
    }

    /**
     * @param list<array{list<array{string, float, float}>, float}> $lines the pieces and the upper edge of each
     * @param list<DrawnGrid>                                       $grids
     */
    private static function draftOfLines(array $lines, array $grids = []): StructureDraft
    {
        $items = array_map(static fn(array $line): FlowItem => FlowItem::ofLine(LayoutBuilder::lineWithRuns($line[0], $line[1], height: 12.0), 0, LayoutBuilder::PAGE_HEIGHT), $lines);

        return new StructureDraft($items, [], regionsJudgedAsGraphics: [], drawnGrids: $grids);
    }

    private function withTable(StructureDraft $draft, FlowBounds $bounds): StructureDraft
    {
        $table = FlowItem::ofBlock(TextBlock::table([new TableRow([new TableCell('A'), new TableCell('B')])]), 0, $draft->items[0]->pageHeight, $bounds);

        return $draft->withItems([...$draft->items, $table]);
    }

    private static function withoutGaps(DrawnGrid $grid): DrawnGrid
    {
        return new DrawnGrid($grid->pageIndex, $grid->columnEdges, $grid->rowEdges, $grid->cells, false, false, $grid->sheetWidth, $grid->sheetHeight);
    }
}
