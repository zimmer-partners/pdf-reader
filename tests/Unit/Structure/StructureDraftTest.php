<?php

declare(strict_types=1);

namespace PdfReader\Tests\Unit\Structure;

use PdfReader\Completeness\RemovalReason;
use PdfReader\Completeness\RemovedText;
use PdfReader\Layout\DrawnGrid;
use PdfReader\Layout\DrawnGridCell;
use PdfReader\Layout\LayoutPage;
use PdfReader\Layout\OutlineEntry;
use PdfReader\Layout\PageNumbers;
use PdfReader\Layout\PageNumberingScheme;
use PdfReader\Layout\PageSize;
use PdfReader\Layout\PdfImage;
use PdfReader\Layout\PdfLayout;
use PdfReader\Layout\Region;
use PdfReader\Layout\RegionKind;
use PdfReader\Layout\PageTurn;
use PdfReader\Layout\PlacedImage;
use PdfReader\Layout\RotatedWord;
use PdfReader\Layout\TextDirection;
use PdfReader\Layout\TextFrames;
use PdfReader\Layout\VectorRegion;
use PdfReader\Structure\FlowItem;
use PdfReader\Structure\StructureDraft;
use PdfReader\Tests\Support\LayoutBuilder;
use PdfReader\Document\TableCell;
use PdfReader\Document\TableRow;
use PdfReader\Document\TextBlock;
use PHPUnit\Framework\Attributes\DataProvider;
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

    public function testNobodyHasJudgedTheRegionsOfAFreshDraft(): void
    {
        $region = new VectorRegion(0, 100.0, 100.0, 300.0, 400.0, 12, 800.0);
        $layout = new PdfLayout([new LayoutPage(800.0, [], 600.0)], vectorRegions: [$region]);

        self::assertNull(StructureDraft::fromLayout($layout)->regionsJudgedAsGraphics);
    }

    public function testTheJudgedRegionsSurviveEveryChange(): void
    {
        $region = new VectorRegion(0, 100.0, 100.0, 300.0, 400.0, 12, 800.0);
        $draft = StructureDraft::fromLayout(new PdfLayout([new LayoutPage(800.0, [], 600.0)]));

        self::assertSame([$region], $this->changeEverythingButTheJudgedRegions($draft->withRegionsJudgedAsGraphics([$region]))->regionsJudgedAsGraphics);
        self::assertSame([], $this->changeEverythingButTheJudgedRegions($draft->withRegionsJudgedAsGraphics([]))->regionsJudgedAsGraphics, 'an empty list is an answer');
        self::assertNull($this->changeEverythingButTheJudgedRegions($draft)->regionsJudgedAsGraphics, 'no change is an answer');
    }

    public function testStoringTheJudgedRegionsChangesNothingElse(): void
    {
        $draft = $this->draftWithEveryValueSet();
        $values = get_object_vars($draft);

        foreach (get_object_vars(new StructureDraft([], [])) as $name => $default) {
            self::assertNotSame($default, $values[$name], $name . ' needs a value of its own, else its loss is not seen');
        }

        $judged = [new VectorRegion(0, 700.0, 100.0, 780.0, 400.0, 12, 800.0)];

        self::assertSame(['regionsJudgedAsGraphics' => $judged] + $values, ['regionsJudgedAsGraphics' => $judged] + get_object_vars($draft->withRegionsJudgedAsGraphics($judged)));
        self::assertSame($judged, $draft->withRegionsJudgedAsGraphics($judged)->regionsJudgedAsGraphics);
    }

    public function testTakesThePlacedImagesOfTheLayout(): void
    {
        $image = new PlacedImage(0, 941, 189, 200.0, 100.0, 390.0, 780.0, 893.0, 1263.0);
        $layout = (new PdfLayout([LayoutBuilder::page([])]))->withPlacedImages([$image]);

        self::assertSame([$image], StructureDraft::fromLayout($layout)->placedImages);
    }

    public function testTakesTheDrawnGridsOfTheLayout(): void
    {
        $grid = new DrawnGrid(0, [100.0, 200.0, 300.0], [100.0, 150.0], [new DrawnGridCell(0, 0, 1, 1, true), new DrawnGridCell(0, 1, 1, 1, true)], false, false, 893.0, 1263.0);
        $layout = (new PdfLayout([LayoutBuilder::page([])]))->withDrawnGrids([$grid]);

        self::assertSame([$grid], StructureDraft::fromLayout($layout)->drawnGrids);
    }

    public function testCarriesTheNumberOfLinesOfEachPage(): void
    {
        $pageOf = static fn(int $lineCount): LayoutPage => LayoutBuilder::page(array_fill(0, $lineCount, LayoutBuilder::line('Text', 300.0)));

        self::assertSame([3, 0, 14], StructureDraft::fromLayout(LayoutBuilder::layout([$pageOf(3), $pageOf(0), $pageOf(14)]))->lineCountsByPage);
    }

    public function testTakesTheTurnsOfThePagesOfTheLayout(): void
    {
        $turns = [1 => new PageTurn(TextDirection::QuarterTurnLeft, 800.0, 600.0)];

        self::assertSame($turns, StructureDraft::fromLayout(new PdfLayout([LayoutBuilder::page([]), LayoutBuilder::page([])], pageTurns: $turns))->pageTurns);
    }

    public function testNoGraphicOfAFreshDraftIsPartOfAFigure(): void
    {
        $region = new VectorRegion(0, 100.0, 100.0, 300.0, 400.0, 12, 800.0);

        self::assertSame([], StructureDraft::fromLayout(new PdfLayout([LayoutBuilder::page([])], vectorRegions: [$region]))->graphicsInFigures);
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

    /**
     * @return iterable<string, array{string, mixed, \Closure(StructureDraft): StructureDraft}>
     */
    public static function changesOfOneValue(): iterable
    {
        $region = new VectorRegion(0, 700.0, 100.0, 780.0, 400.0, 12, 800.0);

        yield 'withItems' => ['items', [], static fn(StructureDraft $draft): StructureDraft => $draft->withItems([])];
        yield 'withTitle' => ['title', 'Neu', static fn(StructureDraft $draft): StructureDraft => $draft->withTitle('Neu')];
        yield 'withLinesOfTextCellTables' => ['linesOfTextCellTables', [], static fn(StructureDraft $draft): StructureDraft => $draft->withLinesOfTextCellTables([])];
        yield 'withLinesOfExplainingLists' => ['linesOfExplainingLists', [], static fn(StructureDraft $draft): StructureDraft => $draft->withLinesOfExplainingLists([])];
        yield 'withLinesOfFootnotes' => ['linesOfFootnotes', [], static fn(StructureDraft $draft): StructureDraft => $draft->withLinesOfFootnotes([])];
        yield 'withLinesOfMarginNotes' => ['linesOfMarginNotes', [], static fn(StructureDraft $draft): StructureDraft => $draft->withLinesOfMarginNotes([])];
        yield 'withGraphicsWithoutText' => ['graphicsWithoutText', [], static fn(StructureDraft $draft): StructureDraft => $draft->withGraphicsWithoutText([])];
        yield 'withRotatedWords' => ['rotatedWords', [], static fn(StructureDraft $draft): StructureDraft => $draft->withRotatedWords([])];
        yield 'withAcceptedGraphics' => ['acceptedGraphics', [], static fn(StructureDraft $draft): StructureDraft => $draft->withAcceptedGraphics([])];
        yield 'withGraphicsInFigures' => ['graphicsInFigures', [], static fn(StructureDraft $draft): StructureDraft => $draft->withGraphicsInFigures([])];
        yield 'withOpenedHeadings' => ['openedHeadings', [], static fn(StructureDraft $draft): StructureDraft => $draft->withOpenedHeadings([])];
        yield 'withRegionsJudgedAsGraphics' => ['regionsJudgedAsGraphics', [$region], static fn(StructureDraft $draft): StructureDraft => $draft->withRegionsJudgedAsGraphics([$region])];
    }

    /**
     * @param \Closure(StructureDraft): StructureDraft $change
     */
    #[DataProvider('changesOfOneValue')]
    public function testEveryChangeTouchesItsOwnValueAlone(string $property, mixed $expected, \Closure $change): void
    {
        $draft = $this->draftWithEveryValueSet();

        self::assertSame([$property => $expected] + get_object_vars($draft), [$property => $expected] + get_object_vars($change($draft)));
        self::assertSame($expected, $change($draft)->{$property});
    }

    public function testTheFlowBeforeTheDrawnTablesHasTheirLinesAndHeadings(): void
    {
        $lineOf = static fn(string $text, float $top): FlowItem => FlowItem::ofLine(LayoutBuilder::line($text, $top), 0, LayoutBuilder::PAGE_HEIGHT);
        [$above, $first, $second, $below] = [$lineOf('Oben', 80.0), $lineOf('Jahr Betrag', 100.0), $lineOf('2027 100', 118.0), $lineOf('Unten', 200.0)];
        $heading = FlowItem::ofBlock(TextBlock::heading('Kosten der Bauten', 1, null), 0, LayoutBuilder::PAGE_HEIGHT);
        $table = FlowItem::ofBlock(TextBlock::table([new TableRow([new TableCell('Jahr'), new TableCell('Betrag')])]), 0, LayoutBuilder::PAGE_HEIGHT);
        $headingOfLines = $heading->withLinesOfTheBlock([$lineOf('Kosten der', 40.0), $lineOf('Bauten', 58.0)]);

        $draft = new StructureDraft([
            $headingOfLines,
            $above,
            $table,
            $table->withLinesOfTheBlock([$lineOf('Kosten der', 90.0)->asLineOfTheHeading($heading), $lineOf('Bauten', 95.0)->asLineOfTheHeading($heading), $first, $second]),
            $first->asRestOfATableLine(LayoutBuilder::line('Betrag', 100.0)),
            $below,
        ], []);

        self::assertSame([$headingOfLines, $above, $table, $heading, $first, $second, $below], $draft->itemsBeforeTheDrawnTables());
    }

    public function testAddingRemovedTextsAppendsThemAndChangesNothingElse(): void
    {
        $draft = $this->draftWithEveryValueSet();
        $added = new RemovedText(2, '- 2 -', RemovalReason::PageNumber);
        $expected = [...$draft->removedTexts, $added];
        $changed = $draft->withAddedRemovedTexts([$added]);

        self::assertSame(['removedTexts' => $expected] + get_object_vars($draft), ['removedTexts' => $expected] + get_object_vars($changed));
        self::assertSame($expected, $changed->removedTexts);
    }

    public function testKeepsItemsAsAListWhenAStageLeftHoles(): void
    {
        $first = FlowItem::ofLine(LayoutBuilder::line('Erste', 300.0), 0, 800.0);
        $second = FlowItem::ofLine(LayoutBuilder::line('Zweite', 320.0), 0, 800.0);

        self::assertSame([$first, $second], (new StructureDraft([], []))->withItems([3 => $first, 7 => $second])->items);
    }

    private function draftWithEveryValueSet(): StructureDraft
    {
        $item = static fn(string $text): FlowItem => FlowItem::ofLine(LayoutBuilder::line($text, 300.0), 0, 800.0);
        $region = static fn(float $top): VectorRegion => new VectorRegion(0, $top, 100.0, $top + 80.0, 400.0, 12, 800.0);

        return new StructureDraft(
            items: [$item('Text')],
            outline: [new OutlineEntry('Einleitung', 1, 1)],
            title: 'T',
            pageCount: 3,
            images: [new PdfImage(1, 50, 50, 150, 150, 1)],
            pageSizes: [new PageSize(8.27, 11.69)],
            vectorRegions: [$region(400.0)],
            graphicsWithoutText: [$region(500.0)],
            pageNumberingScheme: new PageNumberingScheme([], []),
            textFrames: TextFrames::ofPages([null]),
            columnRegions: [[new Region(100.0, 200.0, [['left' => 10.0, 'right' => 90.0]], RegionKind::TextCells, 0, 3)]],
            linesOfTextCellTables: [$item('Zelle')],
            linesOfExplainingLists: [$item('Erklärung')],
            linesOfFootnotes: [$item('Fussnote')],
            removedTexts: [new RemovedText(1, 'gedreht', RemovalReason::Rotated)],
            emptiedPageIndexes: [2],
            rotatedWords: [0 => [new RotatedWord('Kapitel', 40.0, 270.0, 52.0, 310.0, TextDirection::QuarterTurnLeft, 0, null)]],
            acceptedGraphics: [$region(600.0)],
            regionsJudgedAsGraphics: [],
            placedImages: [new PlacedImage(0, 941, 189, 200.0, 100.0, 390.0, 780.0, 893.0, 1263.0)],
            lineCountsByPage: [1],
            pageTurns: [2 => new PageTurn(TextDirection::QuarterTurnLeft, 800.0, 600.0)],
            graphicsInFigures: [$region(650.0)],
            drawnGrids: [new DrawnGrid(0, [100.0, 200.0, 300.0], [100.0, 150.0], [new DrawnGridCell(0, 0, 1, 1, true), new DrawnGridCell(0, 1, 1, 1, true)], false, false, 893.0, 1263.0)],
            openedHeadings: [FlowItem::ofBlock(TextBlock::heading('Titel', 1, null), 0, 800.0)],
            linesOfMarginNotes: [$item('Randnotiz')],
        );
    }

    /**
     * The draft through every other with…() method, each with a value of its own.
     */
    private function changeEverythingButTheJudgedRegions(StructureDraft $draft): StructureDraft
    {
        $item = static fn(string $text): FlowItem => FlowItem::ofLine(LayoutBuilder::line($text, 300.0), 0, 800.0);
        $graphic = static fn(float $top): VectorRegion => new VectorRegion(0, $top, 100.0, $top + 100.0, 400.0, 12, 800.0);

        return $draft->withItems([$item('Text')])
            ->withTitle('T')
            ->withLinesOfTextCellTables([$item('Zelle')])
            ->withLinesOfExplainingLists([$item('Erklärung')])
            ->withLinesOfFootnotes([$item('Fussnote')])
            ->withLinesOfMarginNotes([$item('Randnotiz')])
            ->withGraphicsWithoutText([$graphic(400.0)])
            ->withAddedRemovedTexts([new RemovedText(1, 'gedreht', RemovalReason::Rotated)])
            ->withRotatedWords([0 => [new RotatedWord('Kapitel', 40.0, 270.0, 52.0, 310.0, TextDirection::QuarterTurnLeft, 0, null)]])
            ->withAcceptedGraphics([$graphic(600.0)])
            ->withGraphicsInFigures([$graphic(650.0)]);
    }
}
