<?php

declare(strict_types=1);

namespace PdfReader\Tests\Unit\Structure;

use PdfReader\Document\BlockKind;
use PdfReader\Document\TextBlock;
use PdfReader\Layout\DrawnGrid;
use PdfReader\Layout\PdfLayout;
use PdfReader\Profile\Conventions;
use PdfReader\Structure\AmountText;
use PdfReader\Structure\DrawnGridContinuation;
use PdfReader\Structure\DrawnGridRefusal;
use PdfReader\Structure\DrawnGridRule;
use PdfReader\Structure\DrawnGridTableDetector;
use PdfReader\Structure\FlowItem;
use PdfReader\Structure\GraphicRegionFilter;
use PdfReader\Structure\StructureDraft;
use PdfReader\Tests\Support\DrawnPageFixture;
use PdfReader\Tests\Support\LayoutBuilder;
use PdfReader\Tests\Support\MadeUpGrid;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Real pages (tests/fixtures/SOURCES.md); made-up grids for the places of the lines and of the edges.
 */
#[CoversClass(DrawnGridContinuation::class)]
final class DrawnGridContinuationTest extends TestCase
{
    public function testAGridWithACellThatGoesOnAtTheTopOfTheNextPageStaysText(): void
    {
        $draft = $this->withoutTheRunningLines(DrawnPageFixture::layout('gr-25.2044.01', 37, 38));
        [$outer, $inner] = $draft->drawnGrids;
        $rule = new DrawnGridRule();

        self::assertSame(DrawnGridRefusal::GoesOnOverAPageBreak, $rule->refusalBeforeTheTables($outer, $draft));
        self::assertSame(DrawnGridRefusal::InACellOfATable, $rule->refusal($inner, $draft), 'the text of the cell around it is not cut by a table');
        self::assertSame($draft->items, $this->detect($draft)->items);
    }

    public function testATableAtTheTopOfTheNextPageWithTheSameColumnsStaysATable(): void
    {
        $tables = $this->tablesOf($this->detect($this->withoutTheRunningLines(DrawnPageFixture::layout('gr-24.0805.01', 10, 11))));

        self::assertSame([4, 7], array_map(static fn(TextBlock $table): int => count($table->rows), $tables));
    }

    public function testNoGridOfACellOverSeveralPagesIsATable(): void
    {
        $items = [
            self::line(0, 107.0, 'Kosten', 'zehn'), self::line(0, 137.0, 'Ertrag', 'was der Kanton'),
            self::line(1, 57.0, 'und', 'und die Gemeinden nach dem Gesetz'), self::line(1, 77.0, null, 'und der Verordnung jedes Jahr'),
            self::line(2, 57.0, null, 'zahlen und was bleibt'), self::line(2, 87.0, 'Total', 'elf'),
        ];
        $columns = [100.0, 200.0, 400.0];
        $grids = [MadeUpGrid::of($columns, [100.0, 130.0, 160.0]), MadeUpGrid::of($columns, [50.0, 100.0], pageIndex: 1), MadeUpGrid::of($columns, [50.0, 80.0, 110.0], pageIndex: 2)];

        self::assertSame($items, $this->detect($this->draftOf($items, $grids))->items);
    }

    /**
     * @return iterable<string, array{list<FlowItem>, list<DrawnGrid>, DrawnGridRefusal|null}>
     */
    public static function providePlacesOfTheText(): iterable
    {
        $grid = MadeUpGrid::of([100.0, 200.0, 400.0], [100.0, 130.0, 160.0]);
        $next = MadeUpGrid::of([100.0, 200.0, 400.0], [50.0, 80.0], pageIndex: 1);
        $above = [self::line(0, 107.0, 'Kosten', 'zehn'), self::line(0, 137.0, 'Ertrag', 'was der Kanton')];
        $below = self::line(1, 57.0, null, 'und die Gemeinden zahlen');

        yield 'a sentence that goes on' => [[...$above, $below], [$grid, $next], DrawnGridRefusal::GoesOnOverAPageBreak];
        yield 'text below the grid' => [[...$above, self::line(0, 187.0, 'Quelle', null), $below], [$grid, $next], null];
        yield 'text above the next grid' => [[...$above, self::line(1, 27.0, 'Titel', null), $below], [$grid, $next], null];
        yield 'a sentence that has ended' => [[$above[0], self::line(0, 137.0, 'Ertrag', 'was der Kanton zahlt.'), $below], [$grid, $next], null];
        yield 'a sentence in the row before the last' => [[self::line(0, 107.0, 'Kosten', 'was der Kanton'), self::line(0, 137.0, 'Ertrag', null), $below], [$grid, $next], null];
        yield 'another column of the next grid' => [[...$above, $below], [$grid, MadeUpGrid::of([100.0, 210.0, 400.0], [50.0, 80.0], pageIndex: 1)], null];
        yield 'one more column of the next grid' => [[...$above, $below], [$grid, MadeUpGrid::of([100.0, 200.0, 400.0, 500.0], [50.0, 80.0], pageIndex: 1)], null];
        yield 'a page between them' => [[...$above, self::line(2, 57.0, null, 'und die Gemeinden zahlen')], [$grid, MadeUpGrid::of([100.0, 200.0, 400.0], [50.0, 80.0], pageIndex: 2)], null];
        yield 'a comma above a row with text in two columns' => [[$above[0], self::line(0, 137.0, 'Ertrag', 'der Kanton,'), self::line(1, 57.0, 'Titel', 'Betrag')], [$grid, $next], null];
    }

    /**
     * @param list<FlowItem>  $items
     * @param list<DrawnGrid> $grids
     */
    #[DataProvider('providePlacesOfTheText')]
    public function testACellGoesOnOnlyWhereNothingIsBetweenTheRowsAndItsTextIsNotComplete(array $items, array $grids, ?DrawnGridRefusal $expected): void
    {
        self::assertSame($expected, new DrawnGridRule()->refusalBeforeTheTables($grids[0], $this->draftOf($items, $grids)));
    }

    private function detect(StructureDraft $draft): StructureDraft
    {
        return new DrawnGridTableDetector(new AmountText(new Conventions()))->apply($draft);
    }

    /**
     * The profile takes the title and the number out of every page of a whole document; two pages alone do not show that
     * they repeat.
     */
    private function withoutTheRunningLines(PdfLayout $layout): StructureDraft
    {
        $draft = StructureDraft::fromLayout($layout);
        $items = array_filter($draft->items, static fn(FlowItem $item): bool => preg_match('~^(Regierungsrat des Kantons Basel-Stadt|Seite \d+/\d+)$~', $item->line->text ?? '') !== 1);

        return GraphicRegionFilter::judgeRegionsUnlessAlreadyJudged($draft->withItems(array_values($items)), new AmountText(new Conventions()));
    }

    /**
     * @param list<FlowItem>  $items
     * @param list<DrawnGrid> $grids
     */
    private function draftOf(array $items, array $grids): StructureDraft
    {
        return new StructureDraft($items, [], regionsJudgedAsGraphics: [], drawnGrids: $grids);
    }

    private static function line(int $pageIndex, float $top, ?string $left, ?string $right): FlowItem
    {
        $runs = [...$left === null ? [] : [[$left, 110.0, 160.0]], ...$right === null ? [] : [[$right, 210.0, 380.0]]];

        return FlowItem::ofLine(LayoutBuilder::lineWithRuns($runs, $top), $pageIndex, LayoutBuilder::PAGE_HEIGHT);
    }

    /**
     * @return list<TextBlock>
     */
    private function tablesOf(StructureDraft $draft): array
    {
        return array_values(array_filter(array_column($draft->items, 'block'), static fn(?TextBlock $block): bool => $block?->kind === BlockKind::Table));
    }
}
