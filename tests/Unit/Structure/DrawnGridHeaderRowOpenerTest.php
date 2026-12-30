<?php

declare(strict_types=1);

namespace PdfReader\Tests\Unit\Structure;

use PdfReader\Document\BlockKind;
use PdfReader\Document\TableCell;
use PdfReader\Document\TableRow;
use PdfReader\Document\TextBlock;
use PdfReader\Layout\DrawnGrid;
use PdfReader\Structure\DrawnGridHeaderRowOpener;
use PdfReader\Structure\DrawnGridHeadingOpener;
use PdfReader\Structure\FlowItem;
use PdfReader\Structure\LineJoiner;
use PdfReader\Structure\StructureDraft;
use PdfReader\Structure\StructureStage;
use PdfReader\Structure\TableBuilder;
use PdfReader\Structure\TableDetector;
use PdfReader\Tests\Support\LayoutBuilder;
use PdfReader\Tests\Support\MadeUpGrid;
use PHPUnit\Framework\TestCase;

/**
 * Which headings in the cells of drawn grids the other table stages may see as lines.
 */
final class DrawnGridHeaderRowOpenerTest extends TestCase
{
    private const array COLUMN_EDGES = [94.0, 340.0, 465.0, 591.0, 699.0, 807.0];

    public function testARowOfATotalThatIsSetLikeAHeadingCostsATableNoRows(): void
    {
        // 21.0412.01, page 119, table 14, with the positions of the page.
        $total = $this->headingOf($this->rowOf(361.0, true, 'Total', 142.0, [[344.0, '+ 10’000'], [470.0, '+ 10’000'], [596.0, '-'], [606.0, '10’000'], [704.0, '-'], [714.0, '20’000']]));
        $draft = $this->draftOf([
            $this->rowOf(50.0, false, 'Tabelle 14', 160.0),
            $this->rowOf(150.0, true, null, 0.0, [[384.0, '2023'], [510.0, '2024'], [627.0, '2025'], [735.0, '2026']]),
            $this->rowOf(171.0, false, 'Anpassung Leistungsverzeich-', 323.0, $this->signedAmounts('10’000')),
            $this->rowOf(190.0, false, 'nis Büros', 171.0),
            $this->rowOf(210.0, false, 'Optimierung Leistungsverzeich-', 330.0),
            $this->rowOf(225.0, false, 'nis, Ausschreibung und externe', 334.0, $this->signedAmounts('30’000')),
            $this->rowOf(247.0, false, 'Vergabe', 165.0),
            $this->rowOf(267.0, false, 'Umstellung Mehrweggläser und', 335.0, [[344.0, '+ 20’000'], [470.0, '+ 20’000'], [596.0, '+ 10’000'], [704.0, '+ 10’000']]),
            $this->rowOf(286.0, false, '-flaschen.', 174.0),
            $this->rowOf(306.0, false, 'Ausweichstandort während Um-', 332.0, [[344.0, '+ 30’000'], [470.0, '+ 30’000'], [596.0, '+ 10’000']]),
            $this->rowOf(325.0, false, 'bau Bäumleingasse', 248.0),
            $this->rowOf(342.0, false, 'Zusätzliche Büroarbeitsplätze', 319.0, [[596.0, '+ 10’000'], [704.0, '+ 10’000']]),
            $total,
        ], MadeUpGrid::of(self::COLUMN_EDGES, [148.0, 168.0, 207.0, 264.0, 302.0, 341.0, 361.0, 381.0]));
        $tableStage = new TableDetector(new TableBuilder(new LineJoiner()));

        $withoutGrids = $tableStage->apply($draft);
        $withGrids = $tableStage->apply(new DrawnGridHeaderRowOpener([$tableStage])->apply($draft));

        self::assertCount(7, $withoutGrids->items[1]->block->rows ?? []);
        self::assertEquals($withoutGrids->items, $withGrids->items);
        self::assertNotEquals($withoutGrids->items, $tableStage->apply(new DrawnGridHeadingOpener()->apply($draft))->items, 'the lines of the total change the table');
    }

    public function testAHeadingIsOpenedWhereATableGetsItAsARowAbove(): void
    {
        [$draft, $heading] = $this->draftWithATitleRow();
        $opened = $this->openWith($draft, static fn(bool $isOpened): array => $isOpened ? ['Jahr', '2027', '2028'] : ['2027', '2028']);

        self::assertSame([$heading], $opened->openedHeadings);
        self::assertSame($heading, $opened->items[1]->headingOfTheLine);
    }

    public function testALineOfTheHeadingThatNoTableTakesIsNoOtherChange(): void
    {
        [$draft, $heading] = $this->draftWithATitleRow();
        $headingOfTwoLines = $heading->withLinesOfTheBlock([$this->rowOf(200.0, true, 'Kosten', 140.0), ...$heading->linesOfTheBlock]);
        $draft = $draft->withItems([$draft->items[0], $headingOfTwoLines, ...array_slice($draft->items, 2)]);
        $opened = $this->openWith($draft, static fn(bool $isOpened): array => $isOpened ? ['Jahr', '2027', '2028'] : ['2027', '2028']);

        self::assertSame([$headingOfTwoLines], $opened->openedHeadings);
    }

    public function testThePagesAreNotReadAgainWhenNoHeadingIsLeft(): void
    {
        [$draft] = $this->draftWithATitleRow();
        $numberOfReadings = 0;
        $stage = $this->stage(static function (StructureDraft $draft) use (&$numberOfReadings): StructureDraft {
            ++$numberOfReadings;

            return $draft->openedHeadings === [] ? $draft : $draft->withItems([]);
        });

        self::assertSame($draft, new DrawnGridHeaderRowOpener([$stage])->apply($draft));
        self::assertSame(2, $numberOfReadings, 'without the headings and with them');
    }

    public function testAHeadingIsLeftWhereAnythingElseChanges(): void
    {
        [$draft] = $this->draftWithATitleRow();

        foreach ([
            'fewer rows' => ['Jahr', '2027'],
            'a row below' => ['2027', '2028', 'Jahr'],
            'another row' => ['Jahr', '2027', '2029'],
            'no table' => [],
        ] as $case => $rows) {
            self::assertSame($draft, $this->openWith($draft, static fn(bool $isOpened): array => $isOpened ? $rows : ['2027', '2028']), $case);
        }
    }

    public function testAHeadingIsLeftWhereATableTakesATextAboveIt(): void
    {
        [$draft] = $this->draftWithATitleRow();

        self::assertSame($draft, $this->openWith($draft, static fn(bool $isOpened): array => $isOpened ? ['Text', 'Jahr', '2027', '2028'] : ['2027', '2028']));
    }

    public function testAHeadingIsLeftWhereATableIsNewSoThatTheDrawingTellsItsRows(): void
    {
        [$draft] = $this->draftWithATitleRow();

        foreach ([['Jahr', '2027'], ['Jahr']] as $rows) {
            self::assertSame($draft, $this->openWith($draft, static fn(bool $isOpened): array => $isOpened ? $rows : []));
        }
    }

    public function testEachPageIsJudgedByItself(): void
    {
        [$draft, $heading] = $this->draftWithATitleRow(0);
        [$otherDraft] = $this->draftWithATitleRow(1);
        $both = new StructureDraft([...$draft->items, ...$otherDraft->items], [], regionsJudgedAsGraphics: [], drawnGrids: [...$draft->drawnGrids, ...$otherDraft->drawnGrids]);

        $opened = $this->openWith($both, static fn(bool $isOpened, int $pageIndex): array => match (true) {
            !$isOpened => ['2027', '2028'],
            $pageIndex === 0 => ['Jahr', '2027', '2028'],
            default => ['Jahr', '2027'],
        });

        self::assertSame([$heading], $opened->openedHeadings);
        self::assertSame(array_slice($both->items, 4), array_slice($opened->items, 4));
    }

    public function testNoHeadingIsOpenedWhereAPageWithoutOneChanges(): void
    {
        [$draft] = $this->draftWithATitleRow();
        $both = $draft->withItems([...$draft->items, $this->rowOf(200.0, false, 'Seite 2', 160.0, pageIndex: 1)]);
        $stage = $this->stage(static function (StructureDraft $draft): StructureDraft {
            $isOpened = $draft->openedHeadings !== [];

            return $draft->withItems(array_filter($draft->items, static fn(FlowItem $item): bool => !$isOpened || $item->pageIndex === 0));
        });

        self::assertSame($both, new DrawnGridHeaderRowOpener([$stage])->apply($both));
    }

    /**
     * @return array{StructureDraft, FlowItem} the draft with a line of text, the heading and two rows, and the heading
     */
    private function draftWithATitleRow(int $pageIndex = 0): array
    {
        $heading = $this->headingOf($this->rowOf(220.0, true, 'Jahr', 140.0, [[344.0, 'Betrag']], $pageIndex));

        return [$this->draftOf([
            $this->rowOf(200.0, false, 'Text', 140.0, pageIndex: $pageIndex),
            $heading,
            $this->rowOf(240.0, false, '2027', 140.0, [[344.0, '100']], $pageIndex),
            $this->rowOf(260.0, false, '2028', 140.0, [[344.0, '200']], $pageIndex),
        ], MadeUpGrid::of([94.0, 340.0, 465.0], [218.0, 238.0, 258.0, 278.0], pageIndex: $pageIndex)), $heading];
    }

    /**
     * Opens the headings with a table stage that makes one table per page of the lines that begin with the given texts.
     *
     * @param \Closure(bool, int): list<string> $findLabels whether the headings of the page are opened and the page index =>
     *                                                      the rows of its table, none for no table
     */
    private function openWith(StructureDraft $draft, \Closure $findLabels): StructureDraft
    {
        $stage = $this->stage(static function (StructureDraft $draft) use ($findLabels): StructureDraft {
            $openedPages = array_column($draft->openedHeadings, 'pageIndex');
            $items = [];

            foreach (array_unique(array_column($draft->items, 'pageIndex')) as $pageIndex) {
                $labels = $findLabels(in_array($pageIndex, $openedPages, true), $pageIndex);
                $rows = array_map(static fn(string $label): TableRow => new TableRow([new TableCell($label)]), $labels);
                $isLeft = static fn(FlowItem $item): bool => $item->pageIndex === $pageIndex && !in_array($item->line?->runs[0]->text, $labels, true);
                $table = $rows === [] ? [] : [FlowItem::ofBlock(TextBlock::table($rows), $pageIndex, LayoutBuilder::PAGE_HEIGHT)];
                array_push($items, ...array_filter($draft->items, $isLeft), ...$table);
            }

            return $draft->withItems($items);
        });

        return new DrawnGridHeaderRowOpener([$stage])->apply($draft);
    }

    /**
     * @param \Closure(StructureDraft): StructureDraft $apply
     */
    private function stage(\Closure $apply): StructureStage
    {
        return new readonly class ($apply) implements StructureStage {
            /**
             * @param \Closure(StructureDraft): StructureDraft $apply
             */
            public function __construct(private \Closure $apply) {}

            public function apply(StructureDraft $draft): StructureDraft
            {
                return ($this->apply)($draft);
            }
        };
    }

    /**
     * @param list<FlowItem> $items
     */
    private function draftOf(array $items, DrawnGrid $grid): StructureDraft
    {
        return new StructureDraft($items, [], regionsJudgedAsGraphics: [], drawnGrids: [$grid]);
    }

    /**
     * @return non-empty-list<array{float, string}>
     */
    private function signedAmounts(string $amount): array
    {
        return [[344.0, '-'], [354.0, $amount], [470.0, '-'], [480.0, $amount], [596.0, '-'], [606.0, $amount], [704.0, '-'], [714.0, $amount]];
    }

    /**
     * @param list<array{float, string}> $values left edge and text; a character is 9 pixels wide
     */
    private function rowOf(float $top, bool $isBold, ?string $label, float $labelRight, array $values = [], int $pageIndex = 0): FlowItem
    {
        $runs = $label === null ? [] : [[$label, 98.0, $labelRight, $isBold]];

        foreach ($values as [$left, $text]) {
            $runs[] = [$text, $left, $left + 9.0 * mb_strlen($text), $isBold];
        }

        return $runs === []
            ? throw new \InvalidArgumentException('A row has a text.')
            : FlowItem::ofLine(LayoutBuilder::lineWithRuns($runs, $top, 17.0, 18.0), $pageIndex, LayoutBuilder::PAGE_HEIGHT);
    }

    private function headingOf(FlowItem $line): FlowItem
    {
        return FlowItem::ofBlock(TextBlock::heading($line->line->text ?? '', 2, null), $line->pageIndex, $line->pageHeight)->withLinesOfTheBlock([$line]);
    }
}
