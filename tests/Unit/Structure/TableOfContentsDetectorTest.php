<?php

declare(strict_types=1);

namespace PdfReader\Tests\Unit\Structure;

use PdfReader\Completeness\RemovedText;
use PdfReader\Tests\Support\LayoutBuilder;
use PdfReader\Document\BlockKind;
use PdfReader\Layout\LayoutLine;
use PdfReader\Profile\Conventions;
use PdfReader\Structure\FlowBounds;
use PdfReader\Structure\FlowItem;
use PdfReader\Structure\StructureDraft;
use PdfReader\Structure\TableOfContentsDetector;
use PdfReader\Document\TextBlock;
use PHPUnit\Framework\TestCase;
use PdfReader\Tests\Support\MadeUpGrid;

final class TableOfContentsDetectorTest extends TestCase
{
    private const DOTS = ' ......................................... ';

    public function testTurnsAnEntryRunIntoOneBlockAndTakesTheHeadingAsItsTitle(): void
    {
        $draft = new StructureDraft([
            FlowItem::ofBlock(TextBlock::heading('Inhalt', 1, 'section-inhalt'), 1),
            $this->entry('1. Begehren', 3, 164.0, 94.0),
            $this->entry('2. Hintergrund', 3, 193.0, 94.0),
            $this->entry('2.1 Ausgangslage', 3, 218.0, 128.0),
            $this->entry('2.2.1 Stellenwert und Ziel', 4, 257.0, 170.0),
            FlowItem::ofBlock(TextBlock::heading('1. Begehren', 1, 'section-1'), 2),
        ], []);

        $result = (new TableOfContentsDetector())->apply($draft);

        $blocks = array_map(static fn(FlowItem $item): TextBlock => $item->block ?? throw new \LogicException('line left over'), $result->items);
        self::assertCount(2, $blocks);
        self::assertSame(BlockKind::TableOfContents, $blocks[0]->kind);
        self::assertSame('Inhalt', $blocks[0]->text);
        self::assertSame(
            [['1. Begehren', 1, 'section-1'], ['2. Hintergrund', 1, null], ['2.1 Ausgangslage', 2, null], ['2.2.1 Stellenwert und Ziel', 3, null]],
            array_map(static fn($entry): array => [$entry->title, $entry->level, $entry->anchor], $blocks[0]->entries),
        );
        self::assertSame('section-1', $blocks[1]->anchor, 'the heading in the text stays');
    }

    public function testTheBlockKeepsTheBoxOfTheEntriesOfItsFirstPage(): void
    {
        $draft = new StructureDraft([
            $this->entry('1. Begehren', 3, 164.0, 128.0),
            $this->entry('2. Hintergrund', 3, 193.0, 94.0),
            $this->entry('3. Kosten', 4, 60.0, 50.0, 2),
            $this->entry('4. Antrag', 5, 80.0, 50.0, 2),
        ], []);

        $result = (new TableOfContentsDetector())->apply($draft);

        self::assertCount(1, $result->items);
        self::assertEquals(new FlowBounds(164.0, 94.0, 208.0, 807.0), $result->items[0]->bounds());
    }

    public function testLinksAnEntryByItsNumberWhenTheTitlesDiffer(): void
    {
        $draft = new StructureDraft([
            $this->entry('2.1 Ausgangslage', 3, 100.0, 94.0),
            $this->entry('2.2 Anderes', 3, 120.0, 94.0),
            $this->entry('2.3 Weiteres', 3, 140.0, 94.0),
            FlowItem::ofBlock(TextBlock::heading('2.1 Ausgangslage und Hintergrund', 2, 'section-2-1'), 3),
        ], []);

        $entries = $this->tableOfContentsOf((new TableOfContentsDetector())->apply($draft))->entries;

        self::assertSame('section-2-1', $entries[0]->anchor);
        self::assertNull($entries[1]->anchor);
    }

    public function testDoesNotLinkByNumberWhenSeveralHeadingsShareIt(): void
    {
        // A document merged from several PDFs can number its parts twice.
        $draft = new StructureDraft([
            $this->entry('2.1 Ausgangslage', 3, 100.0, 94.0),
            $this->entry('2.2 Anderes', 3, 120.0, 94.0),
            $this->entry('2.3 Weiteres', 3, 140.0, 94.0),
            FlowItem::ofBlock(TextBlock::heading('2.1 Ausgangslage und Hintergrund', 2, 'section-2-1'), 3),
            FlowItem::ofBlock(TextBlock::heading('2.1 Bericht zum Anzug', 2, 'section-2-1-2'), 9),
            FlowItem::ofBlock(TextBlock::heading('2.2 Anderes', 2, 'section-2-2'), 9),
            FlowItem::ofBlock(TextBlock::heading('2.2 Noch einmal', 2, 'section-2-2-2'), 10),
        ], []);

        $entries = $this->tableOfContentsOf((new TableOfContentsDetector())->apply($draft))->entries;

        self::assertNull($entries[0]->anchor, 'two headings carry 2.1, so the number does not tell which one');
        self::assertSame('section-2-2', $entries[1]->anchor, 'the same title still links');
    }

    public function testLevelsWithoutNumbersComeFromTheIndentation(): void
    {
        $draft = new StructureDraft([
            $this->entry('Einleitung', 1, 100.0, 94.0),
            $this->entry('Hintergrund', 2, 120.0, 128.0),
            $this->entry('Schluss', 3, 140.0, 94.0),
        ], []);

        $entries = $this->tableOfContentsOf((new TableOfContentsDetector())->apply($draft))->entries;

        self::assertSame([1, 2, 1], array_map(static fn($entry): int => $entry->level, $entries));
    }

    public function testUsesTheDefaultTitleWhenNoHeadingStandsBeforeIt(): void
    {
        $draft = new StructureDraft([
            $this->entry('Einleitung', 1, 100.0, 94.0),
            $this->entry('Hintergrund', 2, 120.0, 94.0),
            $this->entry('Schluss', 3, 140.0, 94.0),
        ], []);

        self::assertSame('Inhalt', $this->tableOfContentsOf((new TableOfContentsDetector())->apply($draft))->text);
    }

    public function testReadsTheTitlesOfTheTableOfContentsFromTheConventions(): void
    {
        $english = new Conventions(contentsTitles: ['contents'], defaultContentsTitle: 'Contents');
        $withTitle = new StructureDraft([
            FlowItem::ofBlock(TextBlock::heading('Contents', 1, 'section-contents'), 1),
            $this->entry('Introduction', 1, 164.0, 94.0),
            $this->entry('Background', 2, 193.0, 94.0),
            $this->entry('Conclusion', 3, 218.0, 94.0),
        ], []);
        $withoutTitle = new StructureDraft([
            $this->entry('Introduction', 1, 164.0, 94.0),
            $this->entry('Background', 2, 193.0, 94.0),
            $this->entry('Conclusion', 3, 218.0, 94.0),
        ], []);

        $found = (new TableOfContentsDetector($english))->apply($withTitle);

        self::assertCount(1, $found->items, 'the heading is taken as the title');
        self::assertSame('Contents', $this->tableOfContentsOf($found)->text);
        self::assertSame('Contents', $this->tableOfContentsOf((new TableOfContentsDetector($english))->apply($withoutTitle))->text);
        self::assertCount(2, (new TableOfContentsDetector())->apply($withTitle)->items, 'the default conventions do not know the word');
    }

    public function testTakesAPlainLineWithTheWordInhaltAsTheTitle(): void
    {
        $draft = new StructureDraft([
            FlowItem::ofLine(LayoutBuilder::line('Inhalt', 110.0, size: 23.0, bold: true), 1, 1262.0),
            $this->entry('Einleitung', 1, 164.0, 94.0),
            $this->entry('Hintergrund', 2, 193.0, 94.0),
            $this->entry('Schluss', 3, 218.0, 94.0),
        ], []);

        $result = (new TableOfContentsDetector())->apply($draft);

        self::assertCount(1, $result->items, 'the word Inhalt is the title, not a leftover line');
        self::assertSame('Inhalt', $this->tableOfContentsOf($result)->text);
    }

    public function testKeepsAHeadingThatIsNotATitleOfTheTableOfContents(): void
    {
        $draft = new StructureDraft([
            FlowItem::ofBlock(TextBlock::heading('Vorwort', 1, 'section-vorwort'), 0),
            $this->entry('Einleitung', 1, 100.0, 94.0),
            $this->entry('Hintergrund', 2, 120.0, 94.0),
            $this->entry('Schluss', 3, 140.0, 94.0),
        ], []);

        $result = (new TableOfContentsDetector())->apply($draft);

        self::assertSame('Vorwort', $result->items[0]->block?->text);
        self::assertSame(BlockKind::TableOfContents, $result->items[1]->block?->kind);
    }

    public function testAPageBreakDoesNotInterruptTheRun(): void
    {
        $draft = new StructureDraft([
            $this->entry('Einleitung', 1, 1000.0, 94.0, 1),
            $this->entry('Hintergrund', 2, 1030.0, 94.0, 1),
            $this->entry('Schluss', 3, 100.0, 94.0, 2),
            $this->entry('Anhang', 4, 130.0, 94.0, 2),
        ], []);

        $result = (new TableOfContentsDetector())->apply($draft);

        self::assertCount(1, $result->items);
        self::assertCount(4, $this->tableOfContentsOf($result)->entries);
    }

    public function testARunEndsBeforeAnEmptiedScanPage(): void
    {
        $result = (new TableOfContentsDetector())->apply($this->contentsOverThreePages([1]));

        $blocks = array_map(static fn(FlowItem $item): ?TextBlock => $item->block, $result->items);
        self::assertSame([BlockKind::TableOfContents, BlockKind::TableOfContents], array_map(static fn(?TextBlock $block): ?BlockKind => $block?->kind, $blocks));
        self::assertSame([3, 3], array_map(static fn(?TextBlock $block): int => count($block->entries ?? []), $blocks));
    }

    public function testARunGoesOnOverAnEmptyPageThatIsNoScanPage(): void
    {
        $result = (new TableOfContentsDetector())->apply($this->contentsOverThreePages([]));

        self::assertCount(1, $result->items);
        self::assertCount(6, $this->tableOfContentsOf($result)->entries);
    }

    public function testJoinsAnEntryThatWrapsOverTwoLines(): void
    {
        $draft = new StructureDraft([
            $this->entry('1. Begehren', 3, 164.0, 94.0),
            FlowItem::ofLine(new LayoutLine('2. Anzug Jo Vergeat und Konsorten betreffend', 11.0, false, 184.0, 94.0, 807.0, 15.0), 1, 1262.0),
            $this->entry('Erdbebenübungen Basel-Stadt', 13, 203.0, 128.0),
            $this->entry('3. Prüfungen', 15, 223.0, 94.0),
        ], []);

        $result = (new TableOfContentsDetector())->apply($draft);

        self::assertCount(1, $result->items);
        self::assertSame(
            [['1. Begehren', 1], ['2. Anzug Jo Vergeat und Konsorten betreffend Erdbebenübungen Basel-Stadt', 1], ['3. Prüfungen', 1]],
            array_map(static fn($entry): array => [$entry->title, $entry->level], $this->tableOfContentsOf($result)->entries),
        );
    }

    public function testAWrappedLineDoesNotCountAsAnEntry(): void
    {
        $draft = new StructureDraft([
            $this->entry('1. Begehren', 3, 164.0, 94.0),
            FlowItem::ofLine(new LayoutLine('2. Anzug Jo Vergeat und Konsorten betreffend', 11.0, false, 184.0, 94.0, 807.0, 15.0), 1, 1262.0),
            $this->entry('Erdbebenübungen Basel-Stadt', 13, 203.0, 128.0),
        ], []);

        $result = (new TableOfContentsDetector())->apply($draft);

        self::assertCount(3, $result->items, 'two entries are no table of contents');
    }

    public function testALineWithoutLeaderAfterTheRunIsNoWrappedEntry(): void
    {
        $draft = new StructureDraft([
            $this->entry('1. Begehren', 3, 164.0, 94.0),
            $this->entry('2. Hintergrund', 3, 184.0, 94.0),
            $this->entry('3. Prüfungen', 15, 204.0, 94.0),
            FlowItem::ofLine(new LayoutLine('Ein normaler Satz folgt hier', 11.0, false, 300.0, 94.0, 807.0, 15.0), 1, 1262.0),
            FlowItem::ofLine(new LayoutLine('und geht weiter', 11.0, false, 320.0, 94.0, 807.0, 15.0), 1, 1262.0),
        ], []);

        $result = (new TableOfContentsDetector())->apply($draft);

        self::assertCount(3, $result->items);
        self::assertCount(3, $this->tableOfContentsOf($result)->entries);
    }

    public function testTwoLinesWithDotsAreNoTableOfContents(): void
    {
        $draft = new StructureDraft([
            $this->entry('Einleitung', 1, 100.0, 94.0),
            $this->entry('Hintergrund', 2, 120.0, 94.0),
            FlowItem::ofLine(LayoutBuilder::line('Ein normaler Satz folgt hier.', 160.0), 0, 1262.0),
        ], []);

        $result = (new TableOfContentsDetector())->apply($draft);

        self::assertCount(3, $result->items);
        self::assertNull($result->items[0]->block);
    }

    public function testListsThePageNumberOfEveryEntryLineOnThePageOfItsLine(): void
    {
        $draft = new StructureDraft([
            $this->entry('Einleitung', 1, 1000.0, 94.0, 1),
            $this->entry('Hintergrund', 2, 1030.0, 94.0, 1),
            FlowItem::ofLine(new LayoutLine('2. Anzug Jo Vergeat und Konsorten betreffend', 11.0, false, 100.0, 94.0, 807.0, 15.0), 2, 1262.0),
            $this->entry('Erdbebenübungen Basel-Stadt', 13, 120.0, 128.0, 2),
            $this->entry('Anhang', 14, 140.0, 94.0, 2),
        ], []);

        $removed = (new TableOfContentsDetector())->apply($draft)->removedTexts;

        self::assertSame(
            ['2 contents-page-number 1', '2 contents-page-number 2', '3 contents-page-number 13', '3 contents-page-number 14'],
            array_map(static fn(RemovedText $text): string => $text->pdfPage . ' ' . $text->reason->value . ' ' . $text->text, $removed),
        );
    }

    public function testListsNothingWhenNoTableOfContentsIsFound(): void
    {
        $draft = new StructureDraft([
            $this->entry('Einleitung', 1, 100.0, 94.0),
            $this->entry('Hintergrund', 2, 120.0, 94.0),
        ], []);

        self::assertSame([], (new TableOfContentsDetector())->apply($draft)->removedTexts);
    }

    public function testTheLinesInTheCellsOfADrawnGridAreNoEntries(): void
    {
        $row = static fn(string $title, int $page, float $top): FlowItem => FlowItem::ofLine(
            LayoutBuilder::lineWithRuns([[$title . self::DOTS, 100.0, 500.0], [(string) $page, 620.0, 640.0]], $top),
            0,
            LayoutBuilder::PAGE_HEIGHT,
        );
        $rows = [$row('Einleitung', 1, 100.0), $row('Hintergrund', 2, 130.0), $row('Auftrag', 3, 160.0)];
        $detect = static fn(bool $isEnclosed): StructureDraft => new TableOfContentsDetector()->apply(
            new StructureDraft($rows, [], drawnGrids: [MadeUpGrid::of([94.0, 600.0, 700.0], [95.0, 125.0, 155.0, 185.0], $isEnclosed)]),
        );

        self::assertSame($rows, $detect(true)->items);
        self::assertCount(1, $detect(false)->items, 'the lines of a grid that is no table are judged as before');
    }

    public function testTheRegionsAreJudgedOnceAndTheAnswerIsKept(): void
    {
        $draft = new StructureDraft([FlowItem::ofLine(LayoutBuilder::line('Text', 100.0), 0, LayoutBuilder::PAGE_HEIGHT)], []);

        self::assertSame([], new TableOfContentsDetector()->apply($draft)->regionsJudgedAsGraphics);
    }

    public function testATableOfContentsEndsAtTheFirstLineInACellOfADrawnGrid(): void
    {
        $row = static fn(string $title, int $page, float $top): FlowItem => FlowItem::ofLine(
            LayoutBuilder::lineWithRuns([[$title . self::DOTS, 100.0, 500.0], [(string) $page, 620.0, 640.0]], $top),
            0,
            LayoutBuilder::PAGE_HEIGHT,
        );
        $rows = [$row('Einleitung', 1, 100.0), $row('Hintergrund', 2, 130.0), $row('Auftrag', 3, 160.0), $row('Kosten', 4, 190.0)];

        $items = new TableOfContentsDetector()->apply(
            new StructureDraft($rows, [], drawnGrids: [MadeUpGrid::of([94.0, 600.0, 700.0], [185.0, 215.0])]),
        )->items;

        self::assertSame([$rows[3]], array_slice($items, -1));
        self::assertCount(2, $items);
    }

    /**
     * Three entries at the foot of page 1 and three at the top of page 3; page 2 has no lines.
     *
     * @param list<int> $emptiedPageIndexes
     */
    private function contentsOverThreePages(array $emptiedPageIndexes): StructureDraft
    {
        return new StructureDraft([
            $this->entry('Einleitung', 1, 1000.0, 94.0, 0),
            $this->entry('Hintergrund', 2, 1030.0, 94.0, 0),
            $this->entry('Auftrag', 3, 1060.0, 94.0, 0),
            $this->entry('Schluss', 5, 100.0, 94.0, 2),
            $this->entry('Anhang', 6, 130.0, 94.0, 2),
            $this->entry('Beilagen', 7, 160.0, 94.0, 2),
        ], [], emptiedPageIndexes: $emptiedPageIndexes);
    }

    private function entry(string $title, int $page, float $top, float $left, int $pageIndex = 1): FlowItem
    {
        $line = new LayoutLine($title . self::DOTS . $page, 11.0, false, $top, $left, 807.0, 15.0);

        return FlowItem::ofLine($line, $pageIndex, 1262.0);
    }

    private function tableOfContentsOf(StructureDraft $draft): TextBlock
    {
        foreach ($draft->items as $item) {
            if ($item->block?->kind === BlockKind::TableOfContents) {
                return $item->block;
            }
        }

        throw new \LogicException('no table of contents found');
    }
}
