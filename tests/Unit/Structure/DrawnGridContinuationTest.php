<?php

declare(strict_types=1);

namespace PdfReader\Tests\Unit\Structure;

use PdfReader\Document\BlockKind;
use PdfReader\Document\TableCell;
use PdfReader\Document\TableRow;
use PdfReader\Document\TextBlock;
use PdfReader\Layout\DrawnGrid;
use PdfReader\Layout\PdfLayout;
use PdfReader\Profile\Conventions;
use PdfReader\Structure\AmountText;
use PdfReader\Structure\DrawnGridContinuation;
use PdfReader\Structure\DrawnGridTableDetector;
use PdfReader\Structure\FlowBounds;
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
    public function testACellThatGoesOnAtTheTopOfTheNextPageIsWhole(): void
    {
        $draft = $this->withoutTheRunningLines(DrawnPageFixture::layout('gr-25.2044.01', 37, 38));
        $result = $this->detect($draft);
        $tables = $this->tablesOf($result);
        $lastCell = $tables[0]->rows[1]->cells[1]->text;

        self::assertCount(1, $tables);
        self::assertStringContainsString('wie Schallschutzfenster sind keine Sanierungsmassnahmen nach Umweltschutzgesetz', $lastCell);
        self::assertStringContainsString("Lärmschutzverordnung.\nSind die Massnahmen", $lastCell);
        self::assertStringEndsWith('verstärkt die Rollgeräusche.', $lastCell);
        self::assertCount(1, $result->items, 'the lines of the next page are in the table');
        self::assertCount(count($draft->items), $result->items[0]->linesOfTheBlock);
    }

    public function testATableAtTheTopOfTheNextPageWithTheSameColumnsStaysATable(): void
    {
        $tables = $this->tablesOf($this->detect($this->withoutTheRunningLines(DrawnPageFixture::layout('gr-24.0805.01', 10, 11))));

        self::assertSame([4, 7], array_map(static fn(TextBlock $table): int => count($table->rows), $tables));
    }

    public function testOnlyTheFirstRowOfTheNextTableIsTheRest(): void
    {
        $items = [
            $this->line(0, 107.0, 'Kosten', 'zehn'), $this->line(0, 137.0, 'Ertrag', 'was der Kanton'),
            $this->line(1, 57.0, null, 'und die Gemeinden zahlen', 'am Rand'), $this->line(1, 87.0, 'Total', 'elf'), $this->line(1, 117.0, 'Saldo', 'null'),
        ];
        $result = $this->detect($this->draftOf($items, [MadeUpGrid::of([100.0, 200.0, 400.0], [100.0, 130.0, 160.0]), MadeUpGrid::of([100.0, 200.0, 400.0], [50.0, 80.0, 110.0, 140.0], pageIndex: 1)]));

        self::assertSame([
            [['Kosten', 'zehn'], ['Ertrag', 'was der Kanton und die Gemeinden zahlen']],
            [['Total', 'elf'], ['Saldo', 'null']],
        ], array_map($this->textsOf(...), $this->tablesOf($result)));
        self::assertSame(['am Rand'], array_values(array_filter(array_map(static fn(FlowItem $item): ?string => $item->line?->text, $result->items))));
    }

    /**
     * @return iterable<string, array{list<FlowItem>, list<DrawnGrid>}>
     */
    public static function provideRowsThatEndOnTheirPage(): iterable
    {
        $grid = MadeUpGrid::of([100.0, 200.0, 400.0], [100.0, 130.0, 160.0]);
        $next = MadeUpGrid::of([100.0, 200.0, 400.0], [50.0, 80.0], pageIndex: 1);
        $above = [self::line(0, 107.0, 'Kosten', 'zehn'), self::line(0, 137.0, 'Ertrag', 'was der Kanton')];
        $below = self::line(1, 57.0, null, 'und die Gemeinden zahlen');

        yield 'text below the grid' => [[...$above, self::line(0, 187.0, 'Quelle', null), $below], [$grid, $next]];
        yield 'text above the next grid' => [[...$above, self::line(1, 27.0, 'Titel', null), $below], [$grid, $next]];
        yield 'a sentence that has ended' => [[$above[0], self::line(0, 137.0, 'Ertrag', 'was der Kanton zahlt.'), $below], [$grid, $next]];
        yield 'a sentence in the row before the last' => [[self::line(0, 107.0, 'Kosten', 'was der Kanton'), self::line(0, 137.0, 'Ertrag', null), $below], [$grid, $next]];
        yield 'another column of the next grid' => [[...$above, $below], [$grid, MadeUpGrid::of([100.0, 210.0, 400.0], [50.0, 80.0], pageIndex: 1)]];
        yield 'one more column of the next grid' => [[...$above, $below], [$grid, MadeUpGrid::of([100.0, 200.0, 400.0, 500.0], [50.0, 80.0], pageIndex: 1)]];
        yield 'a page between them' => [[...$above, self::line(2, 57.0, null, 'und die Gemeinden zahlen')], [$grid, MadeUpGrid::of([100.0, 200.0, 400.0], [50.0, 80.0], pageIndex: 2)]];
        yield 'a comma above a row with text in two columns' => [[$above[0], self::line(0, 137.0, 'Ertrag', 'der Kanton,'), self::line(1, 57.0, 'Titel', 'Betrag')], [$grid, $next]];
    }

    /**
     * @param list<FlowItem>  $items
     * @param list<DrawnGrid> $grids
     */
    #[DataProvider('provideRowsThatEndOnTheirPage')]
    public function testARowWithoutACertainRestEndsOnItsPage(array $items, array $grids): void
    {
        $table = $this->tablesOf($this->detect($this->draftOf($items, $grids)))[0];

        self::assertSame($items[1]->line->runs[1]->text ?? '', $table->rows[1]->cells[1]->text);
    }

    public function testTheRestIsNotTakenOutOfAGridThatATableOfAnotherStageTouches(): void
    {
        $table = FlowItem::ofBlock(TextBlock::table([new TableRow([new TableCell('Total')], false)]), 1, LayoutBuilder::PAGE_HEIGHT, new FlowBounds(80.0, 100.0, 110.0, 400.0));
        $items = [self::line(0, 107.0, 'Kosten', 'zehn'), self::line(0, 137.0, 'Ertrag', 'was der Kanton'), self::line(1, 57.0, null, 'und die Gemeinden zahlen'), $table];
        $grids = [MadeUpGrid::of([100.0, 200.0, 400.0], [100.0, 130.0, 160.0]), MadeUpGrid::of([100.0, 200.0, 400.0], [50.0, 80.0, 110.0], pageIndex: 1)];

        self::assertSame('was der Kanton', $this->tablesOf($this->detect($this->draftOf($items, $grids)))[0]->rows[1]->cells[1]->text);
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

    private static function line(int $pageIndex, float $top, ?string $left, ?string $right, ?string $beside = null): FlowItem
    {
        $runs = [...$left === null ? [] : [[$left, 110.0, 160.0]], ...$right === null ? [] : [[$right, 210.0, 380.0]], ...$beside === null ? [] : [[$beside, 410.0, 460.0]]];

        return FlowItem::ofLine(LayoutBuilder::lineWithRuns($runs, $top), $pageIndex, LayoutBuilder::PAGE_HEIGHT);
    }

    /**
     * @return list<TextBlock>
     */
    private function tablesOf(StructureDraft $draft): array
    {
        return array_values(array_filter(array_column($draft->items, 'block'), static fn(?TextBlock $block): bool => $block?->kind === BlockKind::Table));
    }

    /**
     * @return list<list<string>>
     */
    private function textsOf(TextBlock $table): array
    {
        return array_map(static fn(TableRow $row): array => array_map(static fn(TableCell $cell): string => $cell->text, $row->cells), $table->rows);
    }
}
