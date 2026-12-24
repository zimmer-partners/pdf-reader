<?php

declare(strict_types=1);

namespace PdfReader\Tests\Unit\Structure;

use PdfReader\Completeness\RemovalReason;
use PdfReader\Completeness\RemovedText;
use PdfReader\Layout\LayoutPage;
use PdfReader\Layout\PageNumbers;
use PdfReader\Layout\PageNumberingScheme;
use PdfReader\Layout\PdfLayout;
use PdfReader\Layout\Region;
use PdfReader\Layout\RegionKind;
use PdfReader\Layout\PageTurn;
use PdfReader\Layout\RotatedWord;
use PdfReader\Layout\TextDirection;
use PdfReader\Layout\VectorRegion;
use PdfReader\Structure\StructureDraft;
use PdfReader\Tests\Support\LayoutBuilder;
use PHPUnit\Framework\TestCase;

final class StructureDraftTest extends TestCase
{
    public function testItemsOfALayoutWithoutSchemeHaveNoPrintedPage(): void
    {
        $draft = StructureDraft::fromLayout(LayoutBuilder::layout([LayoutBuilder::page([LayoutBuilder::line('Text', 300.0)])]));

        self::assertNull($draft->items[0]->printedPage);
    }

    public function testItemsGetThePrintedPageOfTheirPageFromTheScheme(): void
    {
        $pages = [
            LayoutBuilder::page([LayoutBuilder::line('Erste', 300.0)]),
            LayoutBuilder::page([LayoutBuilder::line('Zweite', 300.0)]),
            LayoutBuilder::page([LayoutBuilder::line('Dritte', 300.0)]),
        ];
        $pageNumberingScheme = new PageNumberingScheme([], [new PageNumbers(), new PageNumbers([], [7], 0), new PageNumbers([], [8], 0)]);

        $draft = StructureDraft::fromLayout(new PdfLayout($pages, pageNumberingScheme: $pageNumberingScheme));

        self::assertSame([null, 7, 8], array_map(static fn($item): ?int => $item->printedPage, $draft->items));
    }

    public function testTheSchemeSurvivesTheWithMethods(): void
    {
        $pageNumberingScheme = new PageNumberingScheme([], []);
        $draft = StructureDraft::fromLayout(new PdfLayout([LayoutBuilder::page([])], pageNumberingScheme: $pageNumberingScheme));

        self::assertSame($pageNumberingScheme, $draft->withItems([])->withTitle('T')->withGraphicsWithoutText([])->pageNumberingScheme);
    }

    public function testTheFramesOfTheLayoutSurviveFromLayoutAndTheWithMethods(): void
    {
        $layout = LayoutBuilder::withFrames(LayoutBuilder::layout([LayoutBuilder::page([LayoutBuilder::line('Text', 300.0)])]));
        $draft = StructureDraft::fromLayout($layout);

        self::assertSame($layout->textFrames, $draft->textFrames);
        self::assertSame($layout->textFrames, $draft->withItems([])->withTitle('T')->withGraphicsWithoutText([])->textFrames);
    }

    public function testALayoutWithoutFramesGivesADraftWithoutFrames(): void
    {
        self::assertNull(StructureDraft::fromLayout(LayoutBuilder::layout([LayoutBuilder::page([])]))->textFrames);
    }

    public function testTheColumnRegionsOfTheLayoutSurviveFromLayoutAndTheWithMethods(): void
    {
        $columnRegions = [[new Region(100.0, 200.0, [['left' => 10.0, 'right' => 90.0]], RegionKind::TextCells, 0, 3)]];
        $draft = StructureDraft::fromLayout(LayoutBuilder::withColumnRegions(LayoutBuilder::layout([LayoutBuilder::page([])]), $columnRegions));

        self::assertSame($columnRegions, $draft->columnRegions);
        self::assertSame($columnRegions, $draft->withItems([])->withTitle('T')->withGraphicsWithoutText([])->columnRegions);
    }

    public function testALayoutWithoutColumnRegionsGivesADraftWithoutThem(): void
    {
        self::assertSame([], StructureDraft::fromLayout(LayoutBuilder::layout([LayoutBuilder::page([])]))->columnRegions);
    }

    public function testTheEmptiedPagesOfTheLayoutSurviveFromLayoutAndEveryChange(): void
    {
        $layout = new PdfLayout([new LayoutPage(800.0, [], 600.0), new LayoutPage(800.0, [], 600.0)]);
        $draft = StructureDraft::fromLayout($layout->withoutTheContentOfPages([2]))
            ->withAddedRemovedTexts([])
            ->withItems([])
            ->withTitle('T')
            ->withLinesOfTextCellTables([])
            ->withLinesOfExplainingLists([])
            ->withLinesOfFootnotes([])
            ->withGraphicsWithoutText([]);

        self::assertSame([1], $draft->emptiedPageIndexes);
        self::assertSame([], StructureDraft::fromLayout($layout)->emptiedPageIndexes);
    }

    public function testTheRotatedWordsOfTheLayoutSurviveFromLayoutAndEveryChange(): void
    {
        $rotatedWords = [0 => [new RotatedWord('Kapitel', 40.0, 270.0, 52.0, 310.0, TextDirection::QuarterTurnLeft, 0, null)]];
        $draft = StructureDraft::fromLayout(new PdfLayout([new LayoutPage(800.0, [], 600.0)], rotatedWords: $rotatedWords))
            ->withAddedRemovedTexts([])
            ->withItems([])
            ->withTitle('T')
            ->withLinesOfTextCellTables([])
            ->withLinesOfExplainingLists([])
            ->withLinesOfFootnotes([])
            ->withGraphicsWithoutText([]);

        self::assertSame($rotatedWords, $draft->rotatedWords);
    }

    public function testTakesNoRotatedWordsOfAPageThatWasTurnedOrCouldNotBeTurned(): void
    {
        $word = static fn(string $text): RotatedWord => new RotatedWord($text, 40.0, 270.0, 52.0, 310.0, TextDirection::QuarterTurnLeft, 0, null);
        $page = new LayoutPage(800.0, [], 600.0);
        $draft = StructureDraft::fromLayout(new PdfLayout(
            [$page, $page, $page],
            rotatedWords: [[$word('Kapitel')], [$word('Anhang')], [$word('Notiz')]],
            pageTurns: [new PageTurn(TextDirection::QuarterTurnLeft, 800.0, 600.0)],
            pagesNotTurned: [1 => 'unexpected LogicException'],
        ));

        self::assertEquals([2 => [$word('Notiz')]], $draft->rotatedWords);
    }

    public function testReplacesTheRotatedWordsAlone(): void
    {
        $word = new RotatedWord('Kapitel', 40.0, 270.0, 52.0, 310.0, TextDirection::QuarterTurnLeft, 0, null);
        $removed = [new RemovedText(1, 'gedreht', RemovalReason::Rotated)];
        $draft = StructureDraft::fromLayout(new PdfLayout([new LayoutPage(800.0, [], 600.0)], removedTexts: $removed, emptiedPageIndexes: [0]));
        $changed = $draft->withTitle('T')->withRotatedWords([0 => [$word]]);

        self::assertSame([0 => [$word]], $changed->rotatedWords);
        self::assertEquals($draft->withTitle('T'), $changed->withRotatedWords([]));
    }

    public function testTheAcceptedGraphicsSurviveEveryChange(): void
    {
        $graphics = [new VectorRegion(0, 100.0, 100.0, 300.0, 400.0, 12, 800.0)];
        $draft = StructureDraft::fromLayout(new PdfLayout([new LayoutPage(800.0, [], 600.0)]));

        $changed = $draft->withAcceptedGraphics($graphics)
            ->withAddedRemovedTexts([])
            ->withItems([])
            ->withTitle('T')
            ->withLinesOfTextCellTables([])
            ->withLinesOfExplainingLists([])
            ->withLinesOfFootnotes([])
            ->withGraphicsWithoutText([])
            ->withRotatedWords([]);

        self::assertSame([], $draft->acceptedGraphics);
        self::assertSame($graphics, $changed->acceptedGraphics);
        self::assertEquals($draft->withTitle('T'), $changed->withAcceptedGraphics([]));
    }

    public function testTakesTheRemovedTextsOfTheLayout(): void
    {
        $removed = [new RemovedText(1, 'gedreht', RemovalReason::Rotated)];
        $draft = StructureDraft::fromLayout(new PdfLayout([new LayoutPage(800.0, [], 600.0)], removedTexts: $removed));

        self::assertSame($removed, $draft->removedTexts);
    }

    public function testAddsRemovedTextsAfterThoseItHasAndKeepsThemThroughEveryChange(): void
    {
        $first = new RemovedText(1, 'gedreht', RemovalReason::Rotated);
        $second = new RemovedText(2, '- 2 -', RemovalReason::PageNumber);
        $draft = StructureDraft::fromLayout(new PdfLayout([new LayoutPage(800.0, [], 600.0)], removedTexts: [$first]))
            ->withAddedRemovedTexts([$second])
            ->withItems([])
            ->withTitle('T')
            ->withLinesOfTextCellTables([])
            ->withLinesOfExplainingLists([])
            ->withLinesOfFootnotes([])
            ->withGraphicsWithoutText([]);

        self::assertSame([$first, $second], $draft->removedTexts);
    }
}
