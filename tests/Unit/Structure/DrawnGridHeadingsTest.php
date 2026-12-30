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
        $draft = $this->draftOf([$heading, $this->rowOf('2027', '100', 240.0)], MadeUpGrid::of([94.0, 600.0, 700.0], [218.0, 238.0, 258.0]));
        $opened = new DrawnGridHeadingOpener()->apply($draft);

        self::assertCount(3, $opened->items);
        self::assertSame([$heading], $opened->openedHeadings);
        self::assertEquals($draft, $this->restore($opened));
        self::assertSame($draft->items, $this->restore($opened)->items);
    }

    public function testTheLinesThatNoTableTookAreTheHeadingWithItsLevelAndItsAnchor(): void
    {
        $lines = [$this->lineOf('1.2 Kosten der Bau-', 180.0), $this->lineOf('ten' . FootnoteMarker::encode(3), 200.0), $this->rowOf('Jahr', 'Betrag', 220.0)];
        $heading = $this->headingOf($lines, '1.2 Kosten der Bauten Jahr Betrag', 2, 'section-1-2');
        $contents = $this->contentsOf(new TocEntry('1.2 Kosten der Bauten', 2, 'section-1-2'));

        $draft = $this->throughTheTables($this->draftOf([$contents, $heading, $this->rowOf('2027', '100', 240.0)], MadeUpGrid::of([94.0, 600.0, 700.0], [218.0, 238.0, 258.0])));

        self::assertEquals(TextBlock::heading('1.2 Kosten der Bauten', 2, 'section-1-2'), $draft->items[1]->block);
        self::assertSame(['Jahr', 'Betrag'], $this->firstRowOfTheTableOn($draft, 0));
        self::assertSame('section-1-2', $draft->items[0]->block?->entries[0]->anchor);
    }

    public function testAnEntryLosesTheLinkToAHeadingThatStandsInATable(): void
    {
        $heading = $this->headingOf([$this->rowOf('Jahr', 'Betrag', 220.0)], 'Jahr Betrag', 1, 'section-jahr-betrag');
        $other = $this->headingOf([$this->lineOf('Ausblick', 400.0)], 'Ausblick', 1, 'section-ausblick');
        $contents = $this->contentsOf(new TocEntry('Jahr Betrag', 1, 'section-jahr-betrag'), new TocEntry('Ausblick', 1, 'section-ausblick'), new TocEntry('Anhang', 1, 'section-elsewhere'));

        $draft = $this->throughTheTables($this->draftOf([$contents, $this->lineOf('Text', 200.0), $heading, $this->rowOf('2027', '100', 240.0), $other], MadeUpGrid::of([94.0, 600.0, 700.0], [218.0, 238.0, 258.0])));

        self::assertSame([null, 'section-ausblick', 'section-elsewhere'], array_column($draft->items[0]->block->entries ?? [], 'anchor'), 'only the link to the heading in the table ends');
        self::assertSame(['Ausblick'], $this->headingsOf($draft));
    }

    public function testAHeadingOutsideTheCellsOrInARefusedGridIsNotOpened(): void
    {
        $heading = $this->headingOf([$this->rowOf('Jahr', 'Betrag', 220.0)], 'Jahr Betrag');
        $items = [$heading, $this->rowOf('2027', '100', 240.0)];
        $edges = [94.0, 600.0, 700.0];

        foreach ([
            'below it' => $this->draftOf($items, MadeUpGrid::of($edges, [238.0, 258.0])),
            'open cells' => $this->draftOf($items, MadeUpGrid::of($edges, [218.0, 238.0, 258.0], false)),
            'a graphic' => $this->draftOf($items, MadeUpGrid::of($edges, [218.0, 238.0, 258.0]))
                ->withRegionsJudgedAsGraphics([new VectorRegion(0, 210.0, 90.0, 270.0, 710.0, 400, LayoutBuilder::PAGE_HEIGHT)]),
            'no grid' => $this->draftOf($items),
        ] as $case => $draft) {
            self::assertSame($draft->items, new DrawnGridHeadingOpener()->apply($draft)->items, $case);
        }
    }

    public function testTheTextOfAllHeadingsTellsWhetherAGridIsATable(): void
    {
        // The only text at the right stands in another heading than the text at its left.
        $left = $this->headingOf([$this->lineOf('Jahr', 220.0)], 'Jahr');
        $right = $this->headingOf([FlowItem::ofLine(LayoutBuilder::lineWithRuns([['Betrag', 620.0, 680.0]], 221.0), 0, LayoutBuilder::PAGE_HEIGHT)], 'Betrag');

        $draft = $this->throughTheTables($this->draftOf([$this->lineOf('Text', 200.0), $left, $right, $this->lineOf('2027', 240.0)], MadeUpGrid::of([94.0, 600.0, 700.0], [218.0, 238.0, 258.0])));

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
