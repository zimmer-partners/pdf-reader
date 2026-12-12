<?php

declare(strict_types=1);

namespace PdfReader\Tests\Unit\Layout;

use PdfReader\Layout\ColumnAnalysis;
use PdfReader\Layout\PageFragments;
use PdfReader\Layout\PageRules;
use PdfReader\Layout\Region;
use PdfReader\Layout\RegionKind;
use PdfReader\Layout\RuledGridRefiner;
use PdfReader\Layout\RuledLine;
use PdfReader\Layout\SvgDrawingReader;
use PdfReader\Layout\TextFragment;
use PdfReader\Layout\VectorRegion;
use PdfReader\Tests\Support\LayoutFixture;
use PHPUnit\Framework\TestCase;

/**
 * The box "Gesetz über Wahlen ... | neu" of 24.1692.01, page 17, with its drawn rules, and the same rules with some of
 * them taken away.
 */
final class RuledGridRefinerTest extends TestCase
{
    private const NAME = 'gr-24.1692.01-p17';

    public function testADrawnGridBecomesOneRegionOfTextCellsWithItsRowsAndColumns(): void
    {
        [$page, $regions] = $this->readPage();
        $refined = (new RuledGridRefiner())->refine($page, $regions, $this->rules());

        self::assertSame([RegionKind::Single, RegionKind::TextCells, RegionKind::Single], array_map(static fn(Region $region): RegionKind => $region->kind, $refined));
        $grid = $refined[1];
        self::assertTrue($grid->isRuledGrid);
        self::assertSame([98.0, 455.0], array_map(static fn(array $column): float => $column['left'], $grid->columns));
        self::assertSame([177.0, 216.0, 358.0, 377.0], array_map(round(...), $grid->rowBoundaries));
        self::assertSame([450.0, 807.0], array_map(static fn(array $column): float => round($column['right']), $grid->columns), 'the columns end at the drawn rules');
        self::assertSame([180.0, 376.0], [$grid->top, $grid->bottom], 'the row of the titles above the band belongs to the grid');
        self::assertSame([3, 11], [$grid->firstRow, $grid->rowCount]);
        self::assertSame(array_sum(array_map(static fn(Region $region): int => $region->rowCount, $regions)), array_sum(array_map(static fn(Region $region): int => $region->rowCount, $refined)), 'no row is lost');
    }

    public function testWithoutAVerticalRuleInTheGutterNothingChanges(): void
    {
        [$page, $regions] = $this->readPage();
        $rules = $this->rulesWithout(static fn(RuledLine $line): bool => !$line->isHorizontal && $line->position > 400.0 && $line->position < 500.0);

        $this->assertRulesChangeNothing($page, $regions, $rules);
    }

    public function testAVerticalRuleOverLessThanMostOfTheBandIsNoGrid(): void
    {
        [$page, $regions] = $this->readPage();
        $rules = $this->rulesWithout(static fn(RuledLine $line): bool => !$line->isHorizontal && $line->position > 400.0 && $line->position < 500.0 && $line->start < 300.0);

        $this->assertRulesChangeNothing($page, $regions, $rules);
    }

    public function testFewerThanTwoRulesAcrossTheColumnsAreNoGrid(): void
    {
        [$page, $regions] = $this->readPage();
        $rules = $this->rulesWithout(static fn(RuledLine $line): bool => $line->isHorizontal && $line->position > 180.0);

        $this->assertRulesChangeNothing($page, $regions, $rules);
    }

    public function testADrawingAtAnotherScaleChangesNothing(): void
    {
        [$page, $regions] = $this->readPage();
        $rules = $this->rules();

        $this->assertRulesChangeNothing($page, $regions, new PageRules($rules->pageHeight * 1.5, $rules->lines));
    }

    /**
     * 25.0711.01, page 17: a dashboard of maps and charts whose boxes are drawn like the cells of a table.
     */
    public function testAGridThatHoldsAGraphicIsNoTable(): void
    {
        [$page, $regions] = $this->readPage();
        $rules = $this->rules();
        $refiner = new RuledGridRefiner();
        $gridWith = fn(VectorRegion $graphic): array => $refiner->refine($page, $regions, new PageRules($rules->pageHeight, $rules->lines, [$graphic]));
        $grid = $refiner->refine($page, $regions, $rules);

        self::assertEquals($regions, $gridWith(new VectorRegion(0, 220.0, 500.0, 340.0, 700.0, 4, $rules->pageHeight)), 'a graphic inside a cell');
        self::assertEquals($grid, $gridWith(new VectorRegion(0, 0.0, 0.0, 1262.0, 892.0, 4, $rules->pageHeight)), 'a background over the whole page');
        self::assertEquals($grid, $gridWith(new VectorRegion(0, 800.0, 100.0, 900.0, 300.0, 4, $rules->pageHeight)), 'a graphic elsewhere on the page');
        self::assertEquals($grid, $gridWith(new VectorRegion(0, 100.0, 500.0, 190.0, 700.0, 4, $rules->pageHeight)), 'a graphic that reaches into the grid with less than half of its area');
    }

    public function testAGridDoesNotTakeTheRowsOfAnAmountTable(): void
    {
        [$page, $regions] = $this->readPage();
        [$refined, $last] = $this->refineWithTheLastRowsOfTheBandAs(RegionKind::Table, $page, $regions);

        self::assertSame($last->firstRow - 1, $this->findLastRowOfTheGrid($refined));
        self::assertContains($last, $refined, 'the amount table stays as it is');
    }

    /**
     * Synopsis 23.5237.03, page 26: rows with text in one column only are regions of one column, inside the grid.
     */
    public function testAGridTakesTheRowsOfOneColumnWithinItsRules(): void
    {
        [$page, $regions] = $this->readPage();
        [$refined, $last] = $this->refineWithTheLastRowsOfTheBandAs(RegionKind::Single, $page, $regions);

        self::assertSame($last->firstRow + $last->rowCount - 1, $this->findLastRowOfTheGrid($refined));
    }

    public function testAGridStopsAboveTextOfOneColumnThatRunsAcrossItsRules(): void
    {
        [$page, $regions] = $this->readPage();
        $across = new TextFragment('Ein Satz quer', false, false, 362.0, 200.0, 700.0, 15.0, 11.0, false, false);
        $widened = new PageFragments($page->width, $page->height, [...$page->fragments, $across]);
        [$refined, $last] = $this->refineWithTheLastRowsOfTheBandAs(RegionKind::Single, $widened, $regions);

        self::assertLessThan($last->firstRow + $last->rowCount - 1, $this->findLastRowOfTheGrid($refined));
    }

    public function testARegionOfTextCellsWithoutAGridGetsTheRulesThatCrossAllItsColumns(): void
    {
        // Synopsis 23.5237.03, page 11: horizontal rules only, the vertical one taken away.
        [$page, $regions] = $this->readPage('gr-23.5237.03-synopse-p11');
        $rules = (new SvgDrawingReader())->readRuledLines($this->svg('gr-23.5237.03-synopse-page-11'));
        $horizontal = new PageRules($rules->pageHeight, array_values(array_filter($rules->lines, static fn(RuledLine $line): bool => $line->isHorizontal)));

        $cells = array_values(array_filter((new RuledGridRefiner())->refine($page, $regions, $horizontal), static fn(Region $region): bool => $region->kind === RegionKind::TextCells));

        self::assertCount(1, $cells);
        self::assertFalse($cells[0]->isRuledGrid);
        self::assertNotSame([], $cells[0]->rowBoundaries);
    }

    /**
     * A counter case with its real drawing: two columns of flowing text whose headings are underlined. The recorded
     * corpus cannot show it, because the drawing of page 1 of this PDF is too large to be read and so no page of the
     * document gets rules.
     */
    public function testTwoColumnsOfTextWithUnderlinesAreNoGrid(): void
    {
        [$page, $regions] = $this->readPage('zp-lebenslauf-p4');
        $rules = (new SvgDrawingReader())->readRuledLines($this->svg('zp-lebenslauf-page-4'));

        self::assertNotSame([], $rules->lines);
        self::assertContains(RegionKind::TextColumns, array_map(static fn(Region $region): RegionKind => $region->kind, $regions));
        self::assertEquals($regions, (new RuledGridRefiner())->refine($page, $regions, $rules));
    }

    /**
     * The given rules leave the box of page 17 as it is, while its own rules do not.
     *
     * @param list<Region> $regions
     */
    private function assertRulesChangeNothing(PageFragments $page, array $regions, PageRules $rules): void
    {
        self::assertNotEquals($regions, (new RuledGridRefiner())->refine($page, $regions, $this->rules()), 'the box with all its rules');
        self::assertEquals($regions, (new RuledGridRefiner())->refine($page, $regions, $rules));
    }

    /**
     * The refined regions of the page when the last two rows of the band are a region of their own of the given kind.
     *
     * @param list<Region> $regions
     *
     * @return array{list<Region>, Region} the refined regions and the region of the two rows
     */
    private function refineWithTheLastRowsOfTheBandAs(RegionKind $kind, PageFragments $page, array $regions): array
    {
        [$above, $band, $below] = $regions;
        $shortened = new Region($band->top, 340.0, $band->columns, $band->kind, $band->firstRow, $band->rowCount - 2);
        $last = new Region(340.0, $band->bottom, $band->columns, $kind, $band->firstRow + $band->rowCount - 2, 2);

        return [(new RuledGridRefiner())->refine($page, [$above, $shortened, $last, $below], $this->rules()), $last];
    }

    /**
     * @param list<Region> $regions
     */
    private function findLastRowOfTheGrid(array $regions): int
    {
        $grid = array_values(array_filter($regions, static fn(Region $region): bool => $region->isRuledGrid))[0];

        return $grid->firstRow + $grid->rowCount - 1;
    }

    /**
     * @return array{PageFragments, list<Region>}
     */
    private function readPage(string $name = self::NAME): array
    {
        $page = LayoutFixture::page($name);

        return [$page, (new ColumnAnalysis())->analyse([$page])[0]];
    }

    private function rules(): PageRules
    {
        return (new SvgDrawingReader())->readRuledLines($this->svg('gr-24.1692.01-page-17'));
    }

    /**
     * @param \Closure(RuledLine): bool $isTakenAway
     */
    private function rulesWithout(\Closure $isTakenAway): PageRules
    {
        $rules = $this->rules();

        return new PageRules($rules->pageHeight, array_values(array_filter($rules->lines, static fn(RuledLine $line): bool => !$isTakenAway($line))));
    }

    private function svg(string $name): string
    {
        return (string) file_get_contents(__DIR__ . '/../../fixtures/svg/' . $name . '.svg');
    }
}
