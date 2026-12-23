<?php

declare(strict_types=1);

namespace PdfReader\Tests\Unit\Layout;

use PdfReader\Layout\AmountGridFinder;
use PdfReader\Layout\AmountPages;
use PdfReader\Layout\GridCellFragments;
use PdfReader\Layout\PageFragments;
use PdfReader\Layout\PageRules;
use PdfReader\Layout\Region;
use PdfReader\Layout\RegionKind;
use PdfReader\Layout\RuledLine;
use PdfReader\Layout\SvgDrawingReader;
use PdfReader\Layout\TextFragment;
use PdfReader\Layout\VectorRegion;
use PdfReader\Tests\Support\LayoutFixture;
use PdfReader\Tests\Support\MadeUpTableWithABoxBelow;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The appendix "Ausgabenbewilligungen" of the Aufgaben- und Finanzplan 2027-2030 of Basel-Landschaft, page 406: a
 * complete grid of 13 columns, with its drawn rules and variants of them; further pages with narrower grids; and made-up
 * pages with a box of one row below a grid (MadeUpTableWithABoxBelow).
 */
final class AmountGridFinderTest extends TestCase
{
    public function testACompleteGridBecomesOneRegionWithItsColumnsAndRows(): void
    {
        $region = $this->find($this->page(), $this->rules());

        self::assertNotNull($region);
        self::assertSame(RegionKind::AmountGrid, $region->kind);
        self::assertTrue($region->isRuledGrid);
        self::assertCount(13, $region->columns);
        self::assertSame([81.0, 141.0], [$region->columns[0]['left'], round($region->columns[0]['right'])]);
        self::assertSame(1195.0, round($region->columns[12]['right']));
        self::assertNotNull($region->amountGrid);
        self::assertSame($region->columns, $region->amountGrid->columns);
    }

    public function testEveryPairOfDataRowsHasAFullRuleBetweenThem(): void
    {
        $region = $this->find($this->page(), $this->rules());

        self::assertNotNull($region);
        self::assertCount(31, $region->rowBoundaries);
        self::assertSame([86.0, 143.0, 166.0], array_map(round(...), array_slice($region->rowBoundaries, 0, 3)));
        self::assertSame(809.0, round($region->rowBoundaries[30]));
        self::assertNotNull($region->amountGrid);
        self::assertSame(array_fill(0, 31, 0), array_column($region->amountGrid->rowRules, 'firstColumn'));
    }

    public function testTwoValuesInOneCellWithoutARuleAreNoGrid(): void
    {
        $page = $this->page();
        $fragments = array_map(static fn(TextFragment $fragment): TextFragment => $fragment->text === '0.168' && $fragment->top < 100.0
            ? new TextFragment('0.194 0.168', $fragment->spaceBefore, $fragment->spaceAfter, $fragment->top, 690.0, $fragment->right, $fragment->height, $fragment->fontSize, false)
            : $fragment, $page->fragments);

        self::assertNull($this->find(new PageFragments($page->width, $page->height, $fragments), $this->rules()));
    }

    public function testATextThatRunsAcrossADrawnRuleIsNoGrid(): void
    {
        $page = $this->page();
        $across = new TextFragment('Beitrag', false, false, 93.0, 750.0, 800.0, 14.0, 11.0, false);

        self::assertNull($this->find(new PageFragments($page->width, $page->height, [...$page->fragments, $across]), $this->rules()));
    }

    public function testARuleThatStartsInTheFourthColumnDividesOnlyTheColumnsFromThereOn(): void
    {
        $rules = $this->rules();
        $lines = array_map(static fn(RuledLine $line): RuledLine => $line->isHorizontal && abs($line->position - 188.3) < 2.0
            ? new RuledLine(true, $line->position, max($line->start, 332.6), max($line->end, 332.6))
            : $line, $rules->lines);
        $region = $this->find($this->page(), new PageRules($rules->pageHeight, $lines));

        self::assertNotNull($region);
        self::assertNotNull($region->amountGrid);
        $rowRule = array_find($region->amountGrid->rowRules, static fn(array $rule): bool => abs($rule['height'] - 188.3) < 2.0);
        self::assertSame(4, $rowRule['firstColumn'] ?? null);
        self::assertCount(30, $region->rowBoundaries, 'a partial rule is no full rule');
    }

    public function testABorderThatIsNotDrawnBesideATitleIsNotDrawnThereOnly(): void
    {
        $rules = $this->rules();
        $lines = array_map(static fn(RuledLine $line): RuledLine => !$line->isHorizontal && abs($line->position - 907.0) < 4.0
            ? new RuledLine(false, $line->position, max($line->start, 86.0), max($line->end, 86.0))
            : $line, $rules->lines);
        $region = $this->find($this->page(), new PageRules($rules->pageHeight, $lines));

        self::assertNotNull($region);
        self::assertNotNull($region->amountGrid);
        self::assertFalse($region->amountGrid->isBorderDrawn(8, 75.0));
        self::assertTrue($region->amountGrid->isBorderDrawn(8, 300.0));
        self::assertTrue($region->amountGrid->isBorderDrawn(7, 75.0));
    }

    public function testAGridThatHoldsAGraphicIsNoTable(): void
    {
        $rules = $this->rules();
        $graphic = new VectorRegion(0, 300.0, 300.0, 500.0, 600.0, 4, $rules->pageHeight);

        self::assertNull($this->find($this->page(), new PageRules($rules->pageHeight, $rules->lines, [$graphic])));
    }

    public function testShortStrokesInsideACellAreNoColumnRules(): void
    {
        $rules = $this->rules();
        $strokes = [new RuledLine(false, 170.0, 190.0, 200.0), new RuledLine(false, 185.0, 190.0, 200.0), new RuledLine(false, 800.0, 190.0, 200.0)];
        $region = $this->find($this->page(), new PageRules($rules->pageHeight, [...$rules->lines, ...$strokes]));

        self::assertNotNull($region);
        self::assertCount(13, $region->columns);
    }

    public function testAColumnTooNarrowForAnAmountMakesAChartNoTableOfAmounts(): void
    {
        $page = $this->page();
        $rules = $this->rules();
        // A tick in the free left part of the column "F 2030", which a rule cuts off 16 pixels wide.
        $tick = new TextFragment('Q1', false, false, 238.0, 1126.0, 1138.0, 9.0, 8.0, false);
        $lines = [...$rules->lines, new RuledLine(false, 1140.0, 65.0, 810.0)];

        self::assertNull($this->find(new PageFragments($page->width, $page->height, [...$page->fragments, $tick]), new PageRules($rules->pageHeight, $lines)));
    }

    public function testATitleAloneInItsRowRunsOverTheBordersUnderItsBand(): void
    {
        $page = $this->page();
        $fragments = array_values(array_filter($page->fragments, static fn(TextFragment $fragment): bool => $fragment->top < 144.0 || $fragment->top > 165.0));
        // Drawn letter by letter over itself, as the band titles of the investment programme of the same document are.
        $fragments[] = new TextFragment('Bereits begonnene Proj', false, false, 147.0, 81.0, 220.0, 17.0, 14.0, true);
        $fragments[] = new TextFragment('ojekte', false, false, 147.0, 190.0, 250.0, 17.0, 14.0, true);
        $region = $this->find(new PageFragments($page->width, $page->height, $fragments), $this->rules());

        self::assertNotNull($region);
        self::assertNotNull($region->amountGrid);
        self::assertFalse($region->amountGrid->isBorderDrawn(0, 155.0));
        self::assertFalse($region->amountGrid->isBorderDrawn(1, 155.0));
        self::assertTrue($region->amountGrid->isBorderDrawn(2, 155.0), 'right of the title the borders are drawn');
        self::assertTrue($region->amountGrid->isBorderDrawn(0, 300.0));
    }

    public function testATextAloneInItsRowThatHoldsAValueIsNoTitleOverTheBorders(): void
    {
        $page = $this->page();
        $fragments = array_values(array_filter($page->fragments, static fn(TextFragment $fragment): bool => $fragment->top < 144.0 || $fragment->top > 165.0));
        $fragments[] = new TextFragment('Bereits begonnene Projekte 0.194', false, false, 147.0, 81.0, 250.0, 17.0, 14.0, true);

        $region = $this->find(new PageFragments($page->width, $page->height, $fragments), $this->rules());

        self::assertNotNull($region);
        self::assertNotNull($region->amountGrid);
        self::assertTrue($region->amountGrid->isBorderDrawn(0, 155.0), 'the borders stay where they are drawn: the text is cut at them');
    }

    public function testTextsOfSeveralCellsWrittenAsOneAreCutAtTheRules(): void
    {
        $page = $this->page();
        // The amounts of two cells as one text, right-aligned: the second starts far right of the rule between them.
        $fragments = array_values(array_filter($page->fragments, static fn(TextFragment $fragment): bool => !($fragment->top < 100.0 && in_array($fragment->text, ['0.194', '0.168'], true))));
        $fragments[] = new TextFragment('0.194 0.168', true, false, 93.0, 660.0, 760.0, 14.0, 11.0, false);

        self::assertNotNull($this->find(new PageFragments($page->width, $page->height, $fragments), $this->rules()));
    }

    public function testALabelWhoseTrailingSpacesReachOverARuleStaysInOnePiece(): void
    {
        // pdftohtml counts the three spaces behind "B 2027" into its width: it ends 7 pixels beyond the rule.
        $region = $this->find($this->page(), $this->rules());

        self::assertNotNull($region);
        $texts = array_map(static fn(TextFragment $fragment): string => $fragment->text, GridCellFragments::cut($this->page(), [$region], $this->rules())->fragments);

        self::assertContains('B 2027', $texts);
    }

    public function testARowBoxedAboveABandWithoutBordersBelongsToTheGrid(): void
    {
        // The borders stop where the band of a group title is painted over them; the column titles above have their own.
        $rules = $this->cutBorders($this->rules(), 90.0, 143.0);
        $region = $this->find($this->page(), $rules);

        self::assertNotNull($region);
        self::assertLessThan(68.5, $region->top, 'the row of the column titles');
        self::assertNotNull($region->amountGrid);
        self::assertFalse($region->amountGrid->isBorderDrawn(0, 100.0));
        self::assertTrue($region->amountGrid->isBorderDrawn(0, 75.0));
    }

    public function testARowBeyondAGapThatFitsNoCellsLeavesTheGridAsItIs(): void
    {
        $page = $this->page();
        $across = new TextFragment('Beitrag', false, false, 68.0, 750.0, 800.0, 14.0, 11.0, false);
        $region = $this->find(new PageFragments($page->width, $page->height, [...$page->fragments, $across]), $this->cutBorders($this->rules(), 90.0, 143.0));

        self::assertNotNull($region);
        self::assertGreaterThan(90.0, $region->top);
    }

    public function testARowBoxedFarAboveTheGridDoesNotBelongToIt(): void
    {
        $region = $this->find($this->page(), $this->cutBorders($this->rules(), 90.0, 170.0));

        self::assertNotNull($region);
        self::assertGreaterThan(90.0, $region->top);
    }

    public function testATallFrameRuleBesideTheGridDoesNotGrowTheGridOverATextBelowIt(): void
    {
        $page = $this->page();
        $rules = $this->rules();
        $paragraph = new TextFragment('Ein Absatz unter der Tabelle', false, false, 840.0, 100.0, 400.0, 14.0, 11.0, false);
        $frame = new RuledLine(false, 40.0, 20.0, 860.0);
        $region = $this->find(new PageFragments($page->width, $page->height, [...$page->fragments, $paragraph]), new PageRules($rules->pageHeight, [...$rules->lines, $frame]));

        self::assertNotNull($region);
        self::assertLessThan(830.0, $region->bottom);
        self::assertCount(13, $region->columns);
    }

    public function testATallRuleThroughTheGridDoesNotGrowTheGridBeyondItsLastRowRule(): void
    {
        $page = $this->page();
        $rules = $this->rules();
        $paragraph = new TextFragment('Ein Absatz unter der Tabelle', false, false, 840.0, 100.0, 400.0, 14.0, 11.0, false);
        $lines = array_map(static fn(RuledLine $line): RuledLine => !$line->isHorizontal && abs($line->position - 907.0) < 4.0
            ? new RuledLine(false, $line->position, 20.0, 860.0)
            : $line, $rules->lines);
        $region = $this->find(new PageFragments($page->width, $page->height, [...$page->fragments, $paragraph]), new PageRules($rules->pageHeight, $lines));

        self::assertNotNull($region);
        self::assertLessThan(830.0, $region->bottom);
    }

    public function testADrawingAtAnotherScaleGivesNoGrid(): void
    {
        $rules = $this->rules();

        self::assertNull($this->find($this->page(), new PageRules($rules->pageHeight * 1.5, $rules->lines)));
    }

    public function testEveryCompleteGridOfAPageBecomesARegionOfItsOwn(): void
    {
        $regions = new AmountGridFinder()->findAll(LayoutFixture::page('bl-afp-2027-2030-p8'), $this->rulesOfPage8());

        self::assertGreaterThanOrEqual(2, count($regions));
        self::assertCount(9, $regions[0]->columns);
        self::assertSame(array_fill(0, count($regions), RegionKind::AmountGrid), array_map(static fn(Region $region): RegionKind => $region->kind, $regions));
        self::assertLessThan($regions[1]->top, $regions[0]->bottom);
    }

    public function testAGridWithoutColumnsOfValuesIsNoTableOfAmounts(): void
    {
        $page = LayoutFixture::page('bl-afp-2027-2030-p8');
        $texts = array_values(array_filter($page->fragments, static fn(TextFragment $fragment): bool => !AmountPages::isValue($fragment->text)));

        self::assertSame([], new AmountGridFinder()->findAll(new PageFragments($page->width, $page->height, $texts), $this->rulesOfPage8()));
    }

    public function testTwoBoxedTablesWithBlankBetweenThemAreTwoGrids(): void
    {
        $rules = new SvgDrawingReader()->readRuledLines((string) file_get_contents(__DIR__ . '/../../fixtures/svg/bs-fkom-budget-2027-page-43.svg'));
        $regions = new AmountGridFinder()->findAll(LayoutFixture::page('bs-fkom-budget-2027-p43'), $rules);

        self::assertCount(2, $regions);
        self::assertSame([4, 4], array_map(static fn(Region $region): int => count($region->columns), $regions));
    }

    public function testAWideGridWithOneColumnOfValuesIsATableOfAmountsToo(): void
    {
        // The projects of the appendix list one sum; the columns of the years stay empty (bl-afp p437).
        $page = $this->page();
        $kept = array_values(array_filter($page->fragments, static fn(TextFragment $fragment): bool => !AmountPages::isValue($fragment->text)
            || ($fragment->left > 598.0 && $fragment->right < 679.0)));

        self::assertCount(13, new AmountGridFinder()->findAll(new PageFragments($page->width, $page->height, $kept), $this->rules())[0]->columns);
    }

    public function testAClosedBoxOfOneRowWithTheColumnRulesOfTheGridAboveIsAGridToo(): void
    {
        $regions = $this->findBelowATable(MadeUpTableWithABoxBelow::withOneLine(['Omega', '13930.75', '14486.50', '15060.50']));

        self::assertCount(2, $regions);
        self::assertSame(1, $regions[1]->rowCount);
        self::assertSame(array_column($regions[0]->columns, 'right'), array_column($regions[1]->columns, 'right'));
    }

    public function testShortStrokesInTheBoxOfOneRowAreNoColumnRules(): void
    {
        $stroke = new RuledLine(false, 250.0, 280.0, 290.0);
        $page = new MadeUpTableWithABoxBelow([self::lineOfTotals()], [...MadeUpTableWithABoxBelow::box(MadeUpTableWithABoxBelow::COLUMN_RULES), $stroke]);

        self::assertCount(2, $this->findBelowATable($page));
    }

    public function testAColumnRuleOfTheBoxMayStandThreePixelsOff(): void
    {
        $page = new MadeUpTableWithABoxBelow([self::lineOfTotals()], MadeUpTableWithABoxBelow::box([100.0, 300.0, 463.0, 620.0, 780.0]));

        self::assertCount(2, $this->findBelowATable($page));
    }

    /**
     * @return iterable<string, array{float, int}>
     */
    public static function leftRulesOfTheBox(): iterable
    {
        yield 'three pixels right of the edge of the grid' => [103.0, 2];
        yield 'four pixels right of it' => [104.0, 1];
    }

    /**
     * The table has no rule at its left edge: MergedRules would join a rule there with that of the box to one position.
     */
    #[DataProvider('leftRulesOfTheBox')]
    public function testTheLeftRuleOfTheBoxMayStandThreePixelsOffTheEdgeOfAGridWithoutOne(float $leftRuleOfTheBox, int $expectedGrids): void
    {
        $page = new MadeUpTableWithABoxBelow([self::lineOfTotals()], MadeUpTableWithABoxBelow::box([$leftRuleOfTheBox, 300.0, 460.0, 620.0, 780.0]));
        $rules = $page->rules();
        $withoutTheLeftRuleOfTheTable = array_values(array_filter($rules->lines, static fn(RuledLine $line): bool => $line->isHorizontal
            || $line->position !== MadeUpTableWithABoxBelow::COLUMN_RULES[0]));
        $regions = new AmountGridFinder()->findAll($page->page(), new PageRules($rules->pageHeight, $withoutTheLeftRuleOfTheTable));

        self::assertSame(4, $regions[0]->rowCount ?? 0, 'the grid of the table is found');
        self::assertCount($expectedGrids, $regions);
    }

    #[DataProvider('rulesOutsideTheBox')]
    public function testARuleOutsideTheBoxOfOneRowDoesNotMatter(RuledLine $outside): void
    {
        $page = new MadeUpTableWithABoxBelow([self::lineOfTotals()], [...MadeUpTableWithABoxBelow::box(MadeUpTableWithABoxBelow::COLUMN_RULES), $outside]);

        self::assertCount(2, $this->findBelowATable($page));
    }

    /**
     * @return iterable<string, array{RuledLine}>
     */
    public static function rulesOutsideTheBox(): iterable
    {
        yield 'right of it' => [new RuledLine(false, 860.0, 280.0, 360.0)];
        yield 'left of it' => [new RuledLine(false, 30.0, 280.0, 360.0)];
        yield 'below it' => [new RuledLine(false, 380.0, 330.0, 400.0)];
    }

    public function testAYearAmongTheValuesOfABoxOfOneRowIsAnAmount(): void
    {
        self::assertCount(2, $this->findBelowATable(MadeUpTableWithABoxBelow::withOneLine(['Omega', '2026', '14486.50', '15060.50'])));
    }

    /**
     * @return iterable<string, array{float}>
     */
    public static function placesBesideTheBox(): iterable
    {
        yield 'left of it' => [60.0];
        yield 'right of it' => [800.0];
    }

    #[DataProvider('placesBesideTheBox')]
    public function testANumberBesideABoxOfYearsMakesItNoRowOfTotals(float $left): void
    {
        $table = MadeUpTableWithABoxBelow::withOneLine(['Omega', '2026', '2027', '2028']);
        $page = $table->page();
        $number = new TextFragment('17', false, false, MadeUpTableWithABoxBelow::LINE_TOP, $left, $left + 14.0, 18.0, 13.0, false);
        $regions = new AmountGridFinder()->findAll(new PageFragments($page->width, $page->height, [...$page->fragments, $number]), $table->rules());

        self::assertCount(1, $regions);
        self::assertSame(4, $regions[0]->rowCount);
    }

    public function testASecondBoxOfOneRowBelowTheFirstIsNoGrid(): void
    {
        $columnRules = MadeUpTableWithABoxBelow::COLUMN_RULES;
        $page = new MadeUpTableWithABoxBelow(
            [self::lineOfTotals(), [336.0, ['Sigma', '17.25', '18.50', '19.75']]],
            [...MadeUpTableWithABoxBelow::box($columnRules), ...MadeUpTableWithABoxBelow::box($columnRules, 330.0, 360.0)],
        );

        self::assertCount(2, $this->findBelowATable($page), 'the grid and the first box');
    }

    #[DataProvider('pagesWithoutARowOfTotalsInABox')]
    public function testWhatStandsBelowAGridOtherwiseIsNoGrid(MadeUpTableWithABoxBelow $page): void
    {
        self::assertCount(1, $this->findBelowATable($page));
    }

    /**
     * @return iterable<string, array{MadeUpTableWithABoxBelow}>
     */
    public static function pagesWithoutARowOfTotalsInABox(): iterable
    {
        $columnRules = MadeUpTableWithABoxBelow::COLUMN_RULES;
        $box = MadeUpTableWithABoxBelow::box($columnRules);
        $totals = self::lineOfTotals();

        yield 'no drawn box' => [new MadeUpTableWithABoxBelow([$totals], [])];
        yield 'one column rule of the box stands elsewhere' => [new MadeUpTableWithABoxBelow([$totals], MadeUpTableWithABoxBelow::box([100.0, 300.0, 490.0, 620.0, 780.0]))];
        yield 'a column rule of the box stands 6 pixels off' => [new MadeUpTableWithABoxBelow([$totals], MadeUpTableWithABoxBelow::box([100.0, 300.0, 466.0, 620.0, 780.0]))];
        yield 'the left edge of the box stands elsewhere' => [new MadeUpTableWithABoxBelow([$totals], [
            ...MadeUpTableWithABoxBelow::columnRules([60.0, 300.0, 460.0, 620.0, 780.0]),
            MadeUpTableWithABoxBelow::rowRule(270.0, 60.0),
            MadeUpTableWithABoxBelow::rowRule(300.0, 60.0),
        ])];
        yield 'a column rule of the box goes on a rule beside the grid that is no border of it' => [new MadeUpTableWithABoxBelow([$totals], [
            ...MadeUpTableWithABoxBelow::box([100.0, 300.0, 380.0, 460.0, 620.0, 780.0]),
            new RuledLine(false, 380.0, 60.0, 160.0),
        ])];
        yield 'nothing but years as values' => [new MadeUpTableWithABoxBelow([[MadeUpTableWithABoxBelow::LINE_TOP, ['Omega', '2026', '2027', '2028']]], $box)];
        yield 'two lines in the box' => [new MadeUpTableWithABoxBelow([$totals, [296.0, ['Sigma', '', '', '']]], MadeUpTableWithABoxBelow::box($columnRules, bottom: 320.0))];
        yield 'a line between the grid and the box' => [new MadeUpTableWithABoxBelow([$totals, [246.0, ['Sigma', '', '', '']]], $box)];
        yield 'no rule above the line' => [new MadeUpTableWithABoxBelow([$totals], [
            ...MadeUpTableWithABoxBelow::columnRules($columnRules, bottom: 310.0),
            MadeUpTableWithABoxBelow::rowRule(300.0),
            MadeUpTableWithABoxBelow::rowRule(310.0),
        ])];
        yield 'the rule below the line starts in the second column' => [new MadeUpTableWithABoxBelow([$totals], [
            ...MadeUpTableWithABoxBelow::columnRules($columnRules),
            MadeUpTableWithABoxBelow::rowRule(270.0),
            MadeUpTableWithABoxBelow::rowRule(300.0, 300.0),
        ])];
        yield 'one value' => [new MadeUpTableWithABoxBelow([[MadeUpTableWithABoxBelow::LINE_TOP, ['Omega', '13930.75', 'Sigma', 'Tau']]], $box)];
    }

    public function testABoxOfOneRowWithoutAGridAboveIsNoGrid(): void
    {
        $page = new MadeUpTableWithABoxBelow([self::lineOfTotals()], MadeUpTableWithABoxBelow::box(MadeUpTableWithABoxBelow::COLUMN_RULES));
        $rules = $page->rules();
        $rulesOfTheBox = array_values(array_filter($rules->lines, static fn(RuledLine $line): bool => ($line->isHorizontal ? $line->position : $line->start) > MadeUpTableWithABoxBelow::TABLE_BOTTOM));

        self::assertSame([], new AmountGridFinder()->findAll($page->page(), new PageRules($rules->pageHeight, $rulesOfTheBox)));
    }

    /**
     * @return array{float, list<string>} a line at the height of the usual box
     */
    private static function lineOfTotals(): array
    {
        return [MadeUpTableWithABoxBelow::LINE_TOP, ['Omega', '13930.75', '14486.50', '15060.50']];
    }

    /**
     * @return list<Region> the grids of the page, the first one always the one of the table
     */
    private function findBelowATable(MadeUpTableWithABoxBelow $page): array
    {
        $regions = new AmountGridFinder()->findAll($page->page(), $page->rules());
        self::assertSame(4, $regions[0]->rowCount ?? 0, 'the grid of the table is found on every page');

        return $regions;
    }

    private function rulesOfPage8(): PageRules
    {
        return new SvgDrawingReader()->readRuledLines((string) file_get_contents(__DIR__ . '/../../fixtures/svg/bl-afp-2027-2030-page-8.svg'));
    }

    private function find(PageFragments $page, PageRules $rules): ?Region
    {
        return new AmountGridFinder()->findAll($page, $rules)[0] ?? null;
    }

    private function page(): PageFragments
    {
        return LayoutFixture::page('bl-afp-2027-2030-p406');
    }

    private function rules(): PageRules
    {
        return new SvgDrawingReader()->readRuledLines((string) file_get_contents(__DIR__ . '/../../fixtures/svg/bl-afp-2027-2030-page-406.svg'));
    }

    /**
     * The same rules without the parts of the vertical rules between the two heights.
     */
    private function cutBorders(PageRules $rules, float $from, float $to): PageRules
    {
        $lines = [];

        foreach ($rules->lines as $line) {
            if ($line->isHorizontal) {
                $lines[] = $line;
                continue;
            }

            if ($line->start < $from) {
                $lines[] = new RuledLine(false, $line->position, $line->start, min($line->end, $from));
            }

            if ($line->end > $to) {
                $lines[] = new RuledLine(false, $line->position, max($line->start, $to), $line->end);
            }
        }

        return new PageRules($rules->pageHeight, $lines);
    }

    /**
     * @param \Closure(RuledLine): bool $isRemoved
     */
    private function rulesWithout(\Closure $isRemoved): PageRules
    {
        $rules = $this->rules();

        return new PageRules($rules->pageHeight, array_values(array_filter($rules->lines, static fn(RuledLine $line): bool => !$isRemoved($line))));
    }
}
