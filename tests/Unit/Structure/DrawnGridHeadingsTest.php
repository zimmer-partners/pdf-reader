<?php

declare(strict_types=1);

namespace PdfReader\Tests\Unit\Structure;

use PdfReader\Document\BlockKind;
use PdfReader\Document\FootnoteMarker;
use PdfReader\Document\TableCell;
use PdfReader\Document\TextBlock;
use PdfReader\Document\TocEntry;
use PdfReader\Layout\DrawnGrid;
use PdfReader\Layout\PdfLayout;
use PdfReader\Layout\VectorRegion;
use PdfReader\Profile\Profile;
use PdfReader\Structure\AmountText;
use PdfReader\Structure\DrawnGridHeadingOpener;
use PdfReader\Structure\DrawnGridHeadingRestorer;
use PdfReader\Structure\DrawnGridTableDetector;
use PdfReader\Structure\FlowItem;
use PdfReader\Structure\LineJoiner;
use PdfReader\Structure\StructureDraft;
use PdfReader\Tests\Support\DrawnPageFixture;
use PdfReader\Tests\Support\LayoutBuilder;
use PdfReader\Tests\Support\MadeUpGrid;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The headings in the cells of drawn grids: DrawnGridHeadingOpener before the stage of the grids and
 * DrawnGridHeadingRestorer after it, on real pages in the stages of the standard profile and on made-up lines around that
 * stage.
 */
final class DrawnGridHeadingsTest extends TestCase
{
    public function testALineInAGridLosesItsHeadingOnlyWhereTheGridBecomesATable(): void
    {
        // bt-drs-19-25160, pages 15 and 16: the same titles over the columns of the grid; on page 16 another stage makes a
        // table of the rows further down, and the grid is left.
        $draft = $this->draftAfterTheTables(DrawnPageFixture::layout('bt-drs-19-25160', 15, 16));

        self::assertSame(['Entwurf', 'Beschlüsse des 7. Ausschusses'], $this->firstRowOfTheTableOn($draft, 0));
        self::assertSame(['Zusammenstellung', 'Entwurf Beschlüsse des 7. Ausschusses'], $this->headingsOf($draft));
        self::assertSame([], array_filter($draft->items, static fn(FlowItem $item): bool => $item->headingOfTheLine !== null));
    }

    public function testATableOfAnotherStageGetsItsHeaderRow(): void
    {
        // 26.0541.01, page 8: "Modalität Beschreibung" is set like the heading "Beilage" of page 9.
        $layout = DrawnPageFixture::layout('gr-26.0541.01', 8, 9);

        self::assertSame(['Modalität', 'Beschreibung'], $this->firstRowOfTheTableOn($this->draftAfterTheTables($layout), 0));
        self::assertNotContains('Modalität Beschreibung', $this->headingsOf($this->draftAfterTheTables($layout)));
        self::assertContains('Modalität Beschreibung', $this->headingsOf($this->draftAfterTheTables($layout->withDrawnGrids([]))));
    }

    public function testAHeadingWithoutATableIsTheVerySameAgain(): void
    {
        $heading = $this->headingOf([$this->lineOf('Kosten und', 200.0), $this->rowOf('Nutzen', 'Folgen', 220.0)], 'Kosten und Nutzen Folgen');
        $paragraph = FlowItem::ofBlock(TextBlock::paragraph('Text'), 0);
        $draft = $this->draftOf([$paragraph, $heading, $this->rowOf('2027', '100', 240.0)], MadeUpGrid::of([94.0, 600.0, 700.0], [218.0, 238.0, 258.0]));
        $opened = new DrawnGridHeadingOpener()->apply($draft);

        self::assertCount(4, $opened->items);
        self::assertSame([$heading], $opened->openedHeadings);
        self::assertEquals($draft, $this->restore($opened));
        self::assertSame($draft->items, $this->restore($opened)->items);
    }

    public function testTheLinesThatNoTableTookAreTheHeadingWithItsLevelAndItsAnchor(): void
    {
        $lines = [$this->lineOf('1.2 Kosten der Bau-', 180.0), $this->lineOf('ten' . FootnoteMarker::encode(3), 200.0), $this->rowOf('Jahr', 'Betrag', 220.0)];
        $heading = $this->headingOf($lines, '1.2 Kosten der Bauten Jahr Betrag', 2, 'section-1-2');
        $contents = $this->contentsOf(new TocEntry('1.2 Kosten der Bauten', 2, 'section-1-2'));

        $draft = $this->throughTheTables($this->draftOf([$contents, FlowItem::ofBlock(TextBlock::paragraph('Text'), 0), $heading, $this->rowOf('2027', '100', 240.0)], MadeUpGrid::of([94.0, 600.0, 700.0], [218.0, 238.0, 258.0])));

        self::assertEquals(TextBlock::heading('1.2 Kosten der Bauten', 2, 'section-1-2'), $draft->items[2]->block);
        self::assertSame(['Jahr', 'Betrag'], $this->firstRowOfTheTableOn($draft, 0));
        self::assertSame('section-1-2', $draft->items[0]->block?->entries[0]->anchor);
    }

    public function testAnEntryLosesTheLinkToAHeadingThatStandsInATable(): void
    {
        $heading = $this->headingOf([$this->rowOf('Jahr', 'Betrag', 220.0)], 'Jahr Betrag', 1, 'section-jahr-betrag');
        $other = $this->headingOf([$this->lineOf('Ausblick', 400.0)], 'Ausblick', 1, 'section-ausblick');
        $contents = $this->contentsOf(new TocEntry('Jahr Betrag', 1, 'section-jahr-betrag'), new TocEntry('Ausblick', 1, 'section-ausblick'), new TocEntry('Anhang', 1, 'section-elsewhere'));

        $draft = $this->throughTheTables($this->draftOf([$contents, $this->lineOf('Text.', 200.0), $heading, $this->rowOf('2027', '100', 240.0), $other], MadeUpGrid::of([94.0, 600.0, 700.0], [218.0, 238.0, 258.0])));

        self::assertSame([null, 'section-ausblick', 'section-elsewhere'], array_column($draft->items[0]->block->entries ?? [], 'anchor'), 'only the link to the heading in the table ends');
        self::assertSame(['Ausblick'], $this->headingsOf($draft));
    }

    public function testEntriesLoseTheLinksToTheHeadingsOfBothOpeners(): void
    {
        $first = $this->headingOf([$this->rowOf('Jahr', 'Betrag', 220.0)], 'Jahr Betrag', 1, 'section-jahr-betrag');
        $second = $this->headingOf([$this->rowOf('Quartal', 'Summe', 260.0)], 'Quartal Summe', 1, 'section-quartal-summe');
        $contents = $this->contentsOf(new TocEntry('Jahr Betrag', 1, 'section-jahr-betrag'), new TocEntry('Quartal Summe', 1, 'section-quartal-summe'));
        $grid = MadeUpGrid::of([94.0, 600.0, 700.0], [218.0, 238.0, 258.0, 278.0]);
        $draft = $this->draftOf([$contents, FlowItem::ofBlock(TextBlock::paragraph('Text'), 0), $first, $this->rowOf('2027', '100', 240.0)], $grid);

        $opened = new DrawnGridHeadingOpener()->apply($draft);
        $openedAgain = new DrawnGridHeadingOpener()->apply($opened->withItems([...$opened->items, $second]));
        $result = $this->restore(new DrawnGridTableDetector(new AmountText())->apply($openedAgain));

        self::assertSame([$first, $second], $openedAgain->openedHeadings);
        self::assertSame([null, null], array_column($result->items[0]->block->entries ?? [], 'anchor'));
    }

    public function testANumberedHeadingOfTheOutlineStaysAHeading(): void
    {
        // gr-380654, page 45: a drawn grid under each of the headings 2.1 to 2.4; the line of 2.1 stands in its first row.
        $draft = $this->draftAfterTheTables(DrawnPageFixture::layout('gr-380654', 45));

        self::assertContains('2.1 Flüssige Mittel CHF CHF', $this->headingsOf($draft));
        self::assertSame(array_values(array_filter($this->headingsOf($draft), static fn(string $text): bool => str_starts_with($text, '2.'))), $this->headingsOf($draft));
        self::assertCount(5, $this->headingsOf($draft));
    }

    /**
     * @return iterable<string, array{0: list<string>, 1: bool, 2?: string}>
     */
    public static function provideNumbersAroundAGrid(): iterable
    {
        yield 'its chapter before it' => [['2. Bilanz', '4. Anhang'], true];
        yield 'the section before it' => [['2.0 Grundsätze', '4. Anhang'], true];
        yield 'the last sub-section of the section before it' => [['2.0.3 Bewertung', '4. Anhang'], true];
        yield 'the section after it' => [['1. Vorwort', '2.2 Forderungen'], true];
        yield 'its first sub-section after it' => [['1. Vorwort', '2.1.1 Kasse'], true];
        yield 'a heading without a number between them' => [['2. Bilanz', 'Ausblick'], true];
        yield 'numbers of other chapters' => [['1. Vorwort', '4. Anhang'], false];
        yield 'numbers further away in the chapter' => [['1.9 Vorwort', '2.3 Vorräte'], false];
        yield 'no other number' => [['Vorwort', 'Anhang'], false];
        yield 'a heading without a number in the grid' => [['2. Bilanz', '2.2 Forderungen'], false, 'Flüssige Mittel'];
        yield 'the number of a paragraph of a law' => [['§ 57 Zugriff', '§ 58 Daten'], false, '§ 57a Zugriff'];
    }

    /**
     * @param list<string> $around the headings before and after the grid
     */
    #[DataProvider('provideNumbersAroundAGrid')]
    public function testANumberFitsTheNumbersOfTheHeadingsAroundTheGrid(array $around, bool $isKept, string $title = '2.1 Flüssige Mittel'): void
    {
        [$before, $after] = $around;
        $draft = $this->throughTheTables($this->draftOf([
            $this->headingOf([$this->lineOf($before, 100.0)], $before),
            $this->lineOf('Text.', 200.0),
            $this->headingOf([$this->rowOf($title, 'Betrag', 220.0)], $title . ' Betrag'),
            $this->rowOf('Kasse', '100', 240.0),
            $this->headingOf([$this->lineOf($after, 400.0)], $after),
        ], MadeUpGrid::of([94.0, 600.0, 700.0], [218.0, 238.0, 258.0])));

        self::assertSame($isKept ? [$before, $title . ' Betrag', $after] : [$before, $after], $this->headingsOf($draft));
        self::assertSame($isKept ? [] : [$title, 'Betrag'], $this->firstRowOfTheTableOn($draft, 0));
    }

    public function testASectionOfAnotherPageIsNotInTheGrid(): void
    {
        $chapter = $this->headingOf([$this->lineOf('2. Bilanz', 100.0)], '2. Bilanz');
        $sectionOfTheNextPage = FlowItem::ofBlock(TextBlock::heading('2.1 Mittel', 2, null), 1, LayoutBuilder::PAGE_HEIGHT)
            ->withLinesOfTheBlock([FlowItem::ofLine(LayoutBuilder::lineWithRuns([['2.1 Mittel', 100.0, 180.0]], 220.0), 1, LayoutBuilder::PAGE_HEIGHT)]);

        $draft = $this->throughTheTables($this->draftOf([$chapter, $this->lineOf('Text.', 200.0), $this->rowOf('Jahr', 'Betrag', 220.0), $this->rowOf('2027', '100', 240.0), $sectionOfTheNextPage], MadeUpGrid::of([94.0, 600.0, 700.0], [218.0, 238.0, 258.0])));

        self::assertSame(['Jahr', 'Betrag'], $this->firstRowOfTheTableOn($draft, 0));
    }

    public function testABlockThatIsNoHeadingMakesNoSection(): void
    {
        $paragraph = FlowItem::ofBlock(TextBlock::paragraph('2. Bilanz'), 0, LayoutBuilder::PAGE_HEIGHT);
        $heading = $this->headingOf([$this->rowOf('2.1 Mittel', 'Betrag', 220.0)], '2.1 Mittel Betrag');

        $draft = $this->throughTheTables($this->draftOf([$paragraph, $this->lineOf('Text.', 200.0), $heading, $this->rowOf('Kasse', '100', 240.0)], MadeUpGrid::of([94.0, 600.0, 700.0], [218.0, 238.0, 258.0])));

        self::assertSame(['2.1 Mittel', 'Betrag'], $this->firstRowOfTheTableOn($draft, 0));
    }

    public function testNumbersInsideOneGridAreItsRows(): void
    {
        // The rows of a budget set like headings: their numbers fit each other and a chapter further up, not the heading before.
        $draft = $this->throughTheTables($this->draftOf([
            $this->headingOf([$this->lineOf('1. Vorwort', 80.0)], '1. Vorwort'),
            $this->headingOf([$this->lineOf('4. Budget', 100.0)], '4. Budget'),
            $this->lineOf('Text.', 200.0),
            $this->headingOf([$this->rowOf('1.1 Personal', '100', 220.0)], '1.1 Personal 100'),
            $this->headingOf([$this->rowOf('1.2 Sachaufwand', '200', 240.0)], '1.2 Sachaufwand 200'),
        ], MadeUpGrid::of([94.0, 600.0, 700.0], [218.0, 238.0, 258.0])));

        self::assertSame(['1. Vorwort', '4. Budget'], $this->headingsOf($draft));
        self::assertSame(['1.1 Personal', '100'], $this->firstRowOfTheTableOn($draft, 0));
    }

    public function testANumberAboveTheGridKeepsNoTitlesOfColumnsOutOfTheTable(): void
    {
        // Only the last line of the heading stands in the grid; the line with the number stays a heading anyway.
        $draft = $this->throughTheTables($this->draftOf([
            $this->headingOf([$this->lineOf('2. Bilanz', 100.0)], '2. Bilanz'),
            $this->lineOf('Text.', 150.0),
            $this->headingOf([$this->lineOf('2.1 Mittel', 200.0), $this->rowOf('Jahr', 'Betrag', 220.0)], '2.1 Mittel Jahr Betrag'),
            $this->rowOf('2027', '100', 240.0),
        ], MadeUpGrid::of([94.0, 600.0, 700.0], [218.0, 238.0, 258.0])));

        self::assertSame(['2. Bilanz', '2.1 Mittel'], $this->headingsOf($draft));
        self::assertSame(['Jahr', 'Betrag'], $this->firstRowOfTheTableOn($draft, 0));
    }

    public function testAHeadingOutsideTheCellsOrInARefusedGridIsNotOpened(): void
    {
        $heading = $this->headingOf([$this->rowOf('Jahr', 'Betrag', 220.0)], 'Jahr Betrag');
        $items = [FlowItem::ofBlock(TextBlock::paragraph('Text'), 0), $heading, $this->rowOf('2027', '100', 240.0)];
        $edges = [94.0, 600.0, 700.0];
        $onTheNextPage = static fn(float $top): FlowItem => FlowItem::ofLine(LayoutBuilder::lineWithRuns([['2028', 100.0, 140.0], ['200', 620.0, 680.0]], $top), 1, LayoutBuilder::PAGE_HEIGHT);

        foreach ([
            'below it' => $this->draftOf($items, MadeUpGrid::of($edges, [238.0, 258.0])),
            'open cells' => $this->draftOf($items, MadeUpGrid::of($edges, [218.0, 238.0, 258.0], false)),
            'a graphic' => $this->draftOf($items, MadeUpGrid::of($edges, [218.0, 238.0, 258.0]))
                ->withRegionsJudgedAsGraphics([new VectorRegion(0, 210.0, 90.0, 270.0, 710.0, 400, LayoutBuilder::PAGE_HEIGHT)]),
            'a single row' => $this->draftOf($items, MadeUpGrid::of($edges, [218.0, 238.0])),
            'a grid on another page' => $this->draftOf([...$items, $onTheNextPage(220.0), $onTheNextPage(240.0)], MadeUpGrid::of($edges, [238.0, 258.0]), MadeUpGrid::of($edges, [218.0, 238.0, 258.0], pageIndex: 1)),
            'no grid' => $this->draftOf($items),
        ] as $case => $draft) {
            self::assertSame($draft->items, new DrawnGridHeadingOpener()->apply($draft)->items, $case);
        }

        self::assertNotSame($items, new DrawnGridHeadingOpener()->apply($this->draftOf($items, MadeUpGrid::of($edges, [218.0, 238.0, 258.0])))->items);
    }

    public function testAGridThatIsRefusedForItsHeadingsIsNoTableWithoutThem(): void
    {
        // The title of a group of rows lies over a side in the middle of a word: with it the grid is no table. The headings
        // stay, and the rows around them must not leave their places for a table without its titles.
        $title = 'Departement für Wirtschaft, Soziales und Umwelt';
        $heading = $this->headingOf([FlowItem::ofLine(LayoutBuilder::lineWithRuns([[$title, 104.0, 480.0]], 240.0), 0, LayoutBuilder::PAGE_HEIGHT)], $title);
        $items = [$this->lineOf('Text.', 200.0), $this->rowOf('Jahr', 'Betrag', 220.0), $heading, $this->rowOf('2027', '100', 260.0)];
        $grid = MadeUpGrid::of([94.0, 285.0, 700.0], [218.0, 238.0, 258.0, 278.0]);

        self::assertSame($items, $this->throughTheTables($this->draftOf($items, $grid))->items);
        self::assertNotSame($items, $this->throughTheTables($this->draftOf([$items[0], $items[1], $items[3]], $grid))->items, 'the grid is a table without the heading');
    }

    public function testAHeadingOnAnotherPageKeepsNoGridFromBeingATable(): void
    {
        $line = FlowItem::ofLine(LayoutBuilder::lineWithRuns([['Ausblick', 100.0, 180.0]], 220.0), 1, LayoutBuilder::PAGE_HEIGHT);
        $heading = FlowItem::ofBlock(TextBlock::heading('Ausblick', 1, null), 1, LayoutBuilder::PAGE_HEIGHT)->withLinesOfTheBlock([$line]);
        $items = [$this->lineOf('Text.', 200.0), $this->rowOf('Jahr', 'Betrag', 220.0), $this->rowOf('2027', '100', 240.0), $heading];

        $draft = $this->throughTheTables($this->draftOf($items, MadeUpGrid::of([94.0, 600.0, 700.0], [218.0, 238.0, 258.0])));

        self::assertSame(['Jahr', 'Betrag'], $this->firstRowOfTheTableOn($draft, 0));
    }

    public function testTheTextOfAllHeadingsTellsWhetherAGridIsATable(): void
    {
        // The only text at the right stands in another heading than the text at its left.
        $left = $this->headingOf([$this->lineOf('Jahr', 220.0)], 'Jahr');
        $right = $this->headingOf([FlowItem::ofLine(LayoutBuilder::lineWithRuns([['Betrag', 620.0, 680.0]], 221.0), 0, LayoutBuilder::PAGE_HEIGHT)], 'Betrag');

        $draft = $this->throughTheTables($this->draftOf([$this->lineOf('Text.', 200.0), $left, $right, $this->lineOf('2027', 240.0)], MadeUpGrid::of([94.0, 600.0, 700.0], [218.0, 238.0, 258.0])));

        self::assertSame(['Jahr', 'Betrag'], $this->firstRowOfTheTableOn($draft, 0));
        self::assertSame([], $this->headingsOf($draft));
    }

    private function draftAfterTheTables(PdfLayout $layout): StructureDraft
    {
        $draft = StructureDraft::fromLayout($layout);

        foreach (Profile::standard()->stages as $stage) {
            $draft = $stage->apply($draft);

            if ($stage instanceof DrawnGridHeadingRestorer) {
                return $draft;
            }
        }

        self::fail('The standard profile has no DrawnGridHeadingRestorer.');
    }

    private function throughTheTables(StructureDraft $draft): StructureDraft
    {
        return $this->restore(new DrawnGridTableDetector(new AmountText())->apply(new DrawnGridHeadingOpener()->apply($draft)));
    }

    private function restore(StructureDraft $draft): StructureDraft
    {
        return new DrawnGridHeadingRestorer(new LineJoiner())->apply($draft);
    }

    /**
     * @param list<FlowItem> $items
     */
    private function draftOf(array $items, DrawnGrid ...$grids): StructureDraft
    {
        return new StructureDraft($items, [], regionsJudgedAsGraphics: [], drawnGrids: array_values($grids));
    }

    private function lineOf(string $text, float $top): FlowItem
    {
        return FlowItem::ofLine(LayoutBuilder::lineWithRuns([[$text, 100.0, 100.0 + 8.0 * mb_strlen($text)]], $top), 0, LayoutBuilder::PAGE_HEIGHT);
    }

    private function rowOf(string $left, string $right, float $top): FlowItem
    {
        return FlowItem::ofLine(LayoutBuilder::lineWithRuns([[$left, 100.0, 140.0], [$right, 620.0, 680.0]], $top), 0, LayoutBuilder::PAGE_HEIGHT);
    }

    /**
     * @param non-empty-list<FlowItem> $lines
     */
    private function headingOf(array $lines, string $text, int $level = 1, ?string $anchor = null): FlowItem
    {
        return FlowItem::ofBlock(TextBlock::heading($text, $level, $anchor), 0, LayoutBuilder::PAGE_HEIGHT)->withLinesOfTheBlock($lines);
    }

    private function contentsOf(TocEntry ...$entries): FlowItem
    {
        return FlowItem::ofBlock(TextBlock::tableOfContents('Inhalt', array_values($entries)), 0, LayoutBuilder::PAGE_HEIGHT);
    }

    /**
     * @return list<string>
     */
    private function headingsOf(StructureDraft $draft): array
    {
        return array_values(array_map(
            static fn(FlowItem $item): string => $item->block->text ?? '',
            array_filter($draft->items, static fn(FlowItem $item): bool => $item->isHeading()),
        ));
    }

    /**
     * @return list<string>
     */
    private function firstRowOfTheTableOn(StructureDraft $draft, int $pageIndex): array
    {
        $table = array_find($draft->items, static fn(FlowItem $item): bool => $item->pageIndex === $pageIndex && $item->block?->kind === BlockKind::Table);

        return array_map(static fn(TableCell $cell): string => $cell->text, $table?->block->rows[0]->cells ?? []);
    }
}
