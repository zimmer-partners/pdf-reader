<?php

declare(strict_types=1);

namespace PdfReader\Tests\Unit\Layout;

use PdfReader\Completeness\RemovalReason;
use PdfReader\Completeness\RemovedText;
use PdfReader\Layout\DrawnGrid;
use PdfReader\Layout\DrawnGridCell;
use PdfReader\Layout\LayoutLine;
use PdfReader\Layout\LayoutPage;
use PdfReader\Layout\OutlineEntry;
use PdfReader\Layout\PageNumberingScheme;
use PdfReader\Layout\PageTurn;
use PdfReader\Layout\PdfImage;
use PdfReader\Layout\PdfLayout;
use PdfReader\Layout\PlacedImage;
use PdfReader\Layout\Region;
use PdfReader\Layout\RegionKind;
use PdfReader\Layout\RotatedWord;
use PdfReader\Layout\RulesShortfall;
use PdfReader\Layout\TextDirection;
use PdfReader\Layout\TextFrames;
use PdfReader\Layout\VectorRegion;
use PdfReader\Layout\WordBoxShortfall;
use PHPUnit\Framework\TestCase;

final class PdfLayoutTest extends TestCase
{
    public function testHasNoVectorRegionsUnlessTheyAreAdded(): void
    {
        self::assertSame([], (new PdfLayout([new LayoutPage(1262.0, [])]))->vectorRegions);
    }

    public function testHasNoPageNumberingSchemeUnlessItIsGiven(): void
    {
        self::assertNull((new PdfLayout([new LayoutPage(1262.0, [])]))->pageNumberingScheme);
    }

    public function testKeepsItsPageNumberingSchemeWhenImagesAndRegionsAreAdded(): void
    {
        $pageNumberingScheme = new PageNumberingScheme([], []);
        $layout = new PdfLayout([new LayoutPage(1262.0, [])], pageNumberingScheme: $pageNumberingScheme);

        self::assertSame($pageNumberingScheme, $layout->withImages([])->pageNumberingScheme);
        self::assertSame($pageNumberingScheme, $layout->withVectorRegions([])->pageNumberingScheme);
    }

    public function testHasNoTextFramesUnlessTheyAreGiven(): void
    {
        self::assertNull((new PdfLayout([new LayoutPage(1262.0, [])]))->textFrames);
    }

    public function testKeepsItsTextFramesWhenImagesAndRegionsAreAdded(): void
    {
        $textFrames = TextFrames::ofPages([]);
        $layout = new PdfLayout([new LayoutPage(1262.0, [])], textFrames: $textFrames);

        self::assertSame($textFrames, $layout->withImages([])->textFrames);
        self::assertSame($textFrames, $layout->withVectorRegions([])->textFrames);
    }

    public function testHasNoColumnRegionsUnlessTheyAreGiven(): void
    {
        self::assertSame([], (new PdfLayout([new LayoutPage(1262.0, [])]))->columnRegions);
    }

    public function testKeepsItsColumnRegionsWhenImagesAndRegionsAreAdded(): void
    {
        $columnRegions = [[new Region(100.0, 200.0, [['left' => 10.0, 'right' => 90.0]], RegionKind::Single, 0, 3)]];
        $layout = new PdfLayout([new LayoutPage(1262.0, [])], columnRegions: $columnRegions);

        self::assertSame($columnRegions, $layout->withImages([])->columnRegions);
        self::assertSame($columnRegions, $layout->withVectorRegions([])->columnRegions);
    }

    public function testKeepsTheRegionsOfItsPagesThatShareTheScaleOfTheText(): void
    {
        $layout = new PdfLayout([new LayoutPage(1262.0, []), new LayoutPage(1262.0, [])]);
        $region = new VectorRegion(1, 445.0, 165.0, 804.0, 682.0, 20, 1262.88);

        self::assertSame([$region], $layout->withVectorRegions([$region])->vectorRegions);
    }

    public function testLeavesOutRegionsOfPagesItDoesNotHave(): void
    {
        $layout = new PdfLayout([new LayoutPage(1262.0, [])]);

        self::assertSame([], $layout->withVectorRegions([new VectorRegion(1, 445.0, 165.0, 804.0, 682.0, 20, 1262.0)])->vectorRegions);
    }

    public function testLeavesOutRegionsDrawnAtAnotherScale(): void
    {
        $layout = new PdfLayout([new LayoutPage(1262.0, [])]);

        self::assertSame([], $layout->withVectorRegions([new VectorRegion(0, 445.0, 165.0, 804.0, 682.0, 20, 841.92)])->vectorRegions, 'points instead of pixels');
        self::assertSame([], $layout->withVectorRegions([new VectorRegion(0, 445.0, 165.0, 804.0, 682.0, 20, 892.8)])->vectorRegions, 'a page turned sideways');
    }

    public function testAddingTheImagesKeepsTheRegionsAndTheOtherWayRound(): void
    {
        $region = new VectorRegion(0, 445.0, 165.0, 804.0, 682.0, 20, 1262.0);
        $image = new PdfImage(1, 600, 400, 150, 150, 65);
        $layout = new PdfLayout([new LayoutPage(1262.0, [])]);

        $both = $layout->withVectorRegions([$region])->withImages([$image]);

        self::assertSame([$region], $both->vectorRegions);
        self::assertSame([$image], $both->images);
        self::assertSame([$image], $layout->withImages([$image])->withVectorRegions([$region])->images);
    }

    public function testKeepsTheRemovedTextsThroughImagesAndVectorRegions(): void
    {
        $removed = [new RemovedText(1, 'Seite 1', RemovalReason::PageNumber)];
        $layout = new PdfLayout([new LayoutPage(800.0, [], 600.0)], removedTexts: $removed);

        self::assertSame($removed, $layout->withImages([])->withVectorRegions([])->removedTexts);
    }

    public function testTakesTheLinesOfTheGivenPagesOut(): void
    {
        $layout = self::layoutOfTwoPages()->withoutTheContentOfPages([2]);

        self::assertCount(1, $layout->pages[0]->lines);
        self::assertSame([], $layout->pages[1]->lines);
    }

    public function testKeepsThePagesAndTheirSizes(): void
    {
        $layout = self::layoutOfTwoPages()->withoutTheContentOfPages([2]);

        self::assertCount(2, $layout->pages);
        self::assertSame(1262.0, $layout->pages[1]->height);
        self::assertSame(892.0, $layout->pages[1]->width);
    }

    public function testTakesTheImagesOfTheGivenPagesOut(): void
    {
        $layout = self::layoutOfTwoPages()->withoutTheContentOfPages([2]);

        self::assertSame([1], array_map(static fn(PdfImage $image): int => $image->page, $layout->images));
    }

    public function testEmptiesTheColumnRegionsOfTheGivenPages(): void
    {
        $original = self::layoutOfTwoPages();
        $layout = $original->withoutTheContentOfPages([2]);

        self::assertSame($original->columnRegions[0], $layout->columnRegions[0]);
        self::assertSame([], $layout->columnRegions[1]);
    }

    public function testTakesTheRemovedTextsOfTheGivenPagesOut(): void
    {
        $layout = self::layoutOfTwoPages()->withoutTheContentOfPages([2]);

        self::assertSame([1], array_map(static fn(RemovedText $removed): int => $removed->pdfPage, $layout->removedTexts));
    }

    public function testKeepsTheVectorRegionsAndTheOtherFindings(): void
    {
        $original = self::layoutOfTwoPages();
        $layout = $original->withoutTheContentOfPages([2]);

        self::assertSame($original->vectorRegions, $layout->vectorRegions);
        self::assertSame($original->pageNumberingScheme, $layout->pageNumberingScheme);
        self::assertSame($original->textFrames, $layout->textFrames);
    }

    public function testEmptiesAMiddlePageAndKeepsThePagesAroundItTheOutlineAndTheRulesShortfall(): void
    {
        $line = static fn(string $text): LayoutLine => new LayoutLine($text, 10.0, false, 100.0, 50.0, 500.0, 12.0);
        $pages = [
            new LayoutPage(1262.0, [$line('Text der ersten Seite')], 892.0),
            new LayoutPage(1262.0, [$line('Annexe 1')], 892.0),
            new LayoutPage(1262.0, [$line('Text der dritten Seite')], 892.0),
        ];
        $outline = [new OutlineEntry('Bericht', 1, 1), new OutlineEntry('Anhang', 2, 1)];
        $shortfall = RulesShortfall::onEveryReading('the drawing of page 2 is too large');
        $original = new PdfLayout($pages, $outline, ruledLinesShortfall: $shortfall);

        $layout = $original->withoutTheContentOfPages([2]);

        self::assertSame($pages[0], $layout->pages[0]);
        self::assertSame([], $layout->pages[1]->lines);
        self::assertSame($pages[2], $layout->pages[2]);
        self::assertSame($outline, $layout->outline);
        self::assertSame($shortfall, $layout->ruledLinesShortfall);
    }

    public function testNamesTheEmptiedPagesAndKeepsThemThroughTheOtherChanges(): void
    {
        $layout = self::layoutOfTwoPages();

        self::assertSame([], $layout->emptiedPageIndexes);
        self::assertSame([1], $layout->withoutTheContentOfPages([2])->emptiedPageIndexes);
        self::assertSame([1], $layout->withoutTheContentOfPages([2])->withImages([])->withVectorRegions([])->emptiedPageIndexes);
        self::assertSame([0, 1], $layout->withoutTheContentOfPages([2])->withoutTheContentOfPages([1])->emptiedPageIndexes);
    }

    public function testKeepsTheRotatedWordsAndTheWordBoxShortfallsThroughImagesAndVectorRegions(): void
    {
        $original = self::layoutOfTwoPages();
        $layout = $original->withImages([])->withVectorRegions([]);

        self::assertCount(2, $layout->rotatedWords);
        self::assertSame($original->rotatedWords, $layout->rotatedWords);
        self::assertSame($original->wordBoxShortfalls, $layout->wordBoxShortfalls);
    }

    public function testTakesTheRotatedWordsAndTheWordBoxShortfallsOfTheGivenPagesOut(): void
    {
        $original = self::layoutOfTwoPages();
        $layout = $original->withoutTheContentOfPages([1]);

        self::assertSame([1 => $original->rotatedWords[1]], $layout->rotatedWords);
        self::assertSame([1 => $original->wordBoxShortfalls[1]], $layout->wordBoxShortfalls);
    }

    public function testGivesTheRotatedWordsOfThePagesThatStandAsOnTheirSheets(): void
    {
        $word = static fn(string $text): RotatedWord => new RotatedWord($text, 40.0, 270.0, 52.0, 310.0, TextDirection::QuarterTurnLeft, 0, null);
        $page = new LayoutPage(900.0, [], 600.0);
        $layout = new PdfLayout(
            [$page, $page, $page, $page],
            rotatedWords: [0 => [$word('Kapitel')], 1 => [$word('Anhang')], 3 => [$word('Notiz')]],
            pageTurns: [new PageTurn(TextDirection::QuarterTurnLeft, 600.0, 900.0)],
            pagesNotTurned: [1 => 'unexpected LogicException'],
        );

        self::assertEquals([3 => [$word('Notiz')]], $layout->rotatedWordsOfUprightPages());
    }

    public function testKeepsTheTurnsOfThePagesThroughImagesAndVectorRegions(): void
    {
        $original = self::layoutOfTwoPages();
        $layout = $original->withImages([])->withVectorRegions([]);

        self::assertCount(1, $layout->pageTurns);
        self::assertSame($original->pageTurns, $layout->pageTurns);
        self::assertSame([1 => 'unexpected LogicException'], $layout->pagesNotTurned);
    }

    public function testKeepsTheTurnsOfThePagesWhoseContentIsTakenOut(): void
    {
        $original = self::layoutOfTwoPages();
        $layout = $original->withoutTheContentOfPages([1, 2]);

        self::assertSame($original->pageTurns, $layout->pageTurns);
        self::assertSame([1 => 'unexpected LogicException'], $layout->pagesNotTurned);
    }

    public function testTurnsTheRegionsOfATurnedPage(): void
    {
        $regionOnTheSheet = new VectorRegion(0, top: 200.0, left: 50.0, bottom: 500.0, right: 150.0, pathCount: 20, pageHeight: 900.0);

        $regions = self::layoutOfATurnedAndAnUprightPage()->withVectorRegions([$regionOnTheSheet])->vectorRegions;

        self::assertEquals([new VectorRegion(0, top: 50.0, left: 400.0, bottom: 150.0, right: 700.0, pathCount: 20, pageHeight: 600.0)], $regions);
    }

    public function testLeavesOutRegionsOfATurnedPageDrawnAtAnotherScaleThanItsSheet(): void
    {
        $region = new VectorRegion(0, top: 200.0, left: 50.0, bottom: 500.0, right: 150.0, pathCount: 20, pageHeight: 990.0);

        self::assertSame([], self::layoutOfATurnedAndAnUprightPage()->withVectorRegions([$region])->vectorRegions);
    }

    public function testDoesNotTurnTheRegionsOfAPageWithoutATurn(): void
    {
        $region = new VectorRegion(1, top: 200.0, left: 50.0, bottom: 500.0, right: 150.0, pathCount: 20, pageHeight: 900.0);

        self::assertSame([$region], self::layoutOfATurnedAndAnUprightPage()->withVectorRegions([$region])->vectorRegions);
    }

    public function testHasNoPlacedImagesUnlessTheyAreAdded(): void
    {
        self::assertSame([], (new PdfLayout([new LayoutPage(1262.0, [])]))->placedImages);
    }

    public function testKeepsThePlacedImagesThroughTheOtherChanges(): void
    {
        $image = new PlacedImage(0, 941, 189, 200.0, 100.0, 390.0, 780.0, 893.0, 1263.0);
        $layout = self::layoutOfTwoPages()->withPlacedImages([$image]);

        self::assertSame([$image], $layout->placedImages);
        self::assertSame([$image], $layout->withImages([])->placedImages);
        self::assertSame([$image], $layout->withVectorRegions([])->placedImages);
        self::assertSame([$image], $layout->withoutTheContentOfPages([1])->placedImages);
    }

    public function testAddingThePlacedImagesChangesNothingElse(): void
    {
        $layout = self::layoutOfTwoPages();
        $changed = $layout->withPlacedImages([new PlacedImage(0, 941, 189, 200.0, 100.0, 390.0, 780.0, 893.0, 1263.0)]);

        self::assertSame(['placedImages' => []] + get_object_vars($layout), ['placedImages' => []] + get_object_vars($changed));
    }

    public function testDoesNotTurnThePlacedImagesOfATurnedPage(): void
    {
        $imageOnTheSheet = new PlacedImage(0, 300, 100, 200.0, 50.0, 500.0, 150.0, 893.0, 1263.0);

        self::assertSame([$imageOnTheSheet], self::layoutOfATurnedAndAnUprightPage()->withPlacedImages([$imageOnTheSheet])->placedImages);
    }

    public function testHasNoDrawnGridsUnlessTheyAreAdded(): void
    {
        self::assertSame([], (new PdfLayout([new LayoutPage(1262.0, [])]))->drawnGrids);
    }

    public function testKeepsTheDrawnGridsThroughTheOtherChanges(): void
    {
        $layout = self::layoutOfTwoPages()->withDrawnGrids([self::drawnGrid()]);

        self::assertEquals([self::drawnGrid()], $layout->drawnGrids);
        self::assertSame($layout->drawnGrids, $layout->withImages([])->drawnGrids);
        self::assertSame($layout->drawnGrids, $layout->withVectorRegions([])->drawnGrids);
        self::assertSame($layout->drawnGrids, $layout->withPlacedImages([])->drawnGrids);
        self::assertSame($layout->drawnGrids, $layout->withoutTheContentOfPages([1])->drawnGrids);
    }

    public function testAddingTheDrawnGridsChangesNothingElse(): void
    {
        $layout = self::layoutOfTwoPages()->withPlacedImages([new PlacedImage(0, 941, 189, 200.0, 100.0, 390.0, 780.0, 893.0, 1263.0)]);
        $changed = $layout->withDrawnGrids([self::drawnGrid()]);

        self::assertSame(['drawnGrids' => []] + get_object_vars($layout), ['drawnGrids' => []] + get_object_vars($changed));
    }

    public function testDoesNotTurnTheDrawnGridsOfATurnedPage(): void
    {
        $gridOnTheSheet = self::drawnGrid();

        self::assertSame([$gridOnTheSheet], self::layoutOfATurnedAndAnUprightPage()->withDrawnGrids([$gridOnTheSheet])->drawnGrids);
    }

    public function testGivesTheSameLayoutForNoPages(): void
    {
        $layout = self::layoutOfTwoPages();

        self::assertSame($layout, $layout->withoutTheContentOfPages([]));
    }

    private static function drawnGrid(): DrawnGrid
    {
        return new DrawnGrid(0, [100.0, 200.0, 300.0], [100.0, 150.0], [new DrawnGridCell(0, 0, 1, 1, true), new DrawnGridCell(0, 1, 1, 1, true)], false, false, 893.0, 1263.0);
    }

    private static function layoutOfATurnedAndAnUprightPage(): PdfLayout
    {
        return new PdfLayout(
            [new LayoutPage(600.0, [], 900.0), new LayoutPage(900.0, [], 600.0)],
            pageTurns: [new PageTurn(TextDirection::QuarterTurnLeft, 600.0, 900.0)],
        );
    }

    private static function layoutOfTwoPages(): PdfLayout
    {
        $line = static fn(string $text): LayoutLine => new LayoutLine($text, 10.0, false, 100.0, 50.0, 500.0, 12.0);
        $region = static fn(): Region => new Region(100.0, 200.0, [['left' => 10.0, 'right' => 90.0]], RegionKind::Single, 0, 1);
        $rotatedWord = static fn(string $text): RotatedWord => new RotatedWord($text, 40.0, 270.0, 52.0, 310.0, TextDirection::QuarterTurnLeft, 0, null);
        $shortfall = WordBoxShortfall::onEveryReading('the word boxes of pdftotext cannot be read');

        return new PdfLayout(
            [new LayoutPage(1262.0, [$line('Text der ersten Seite')], 892.0), new LayoutPage(1262.0, [$line('Annexe 1')], 892.0)],
            images: [new PdfImage(1, 600, 400, 150, 150, 65), new PdfImage(2, 2480, 3508, 300, 300, 66)],
            vectorRegions: [new VectorRegion(1, 445.0, 165.0, 804.0, 682.0, 20, 1262.0)],
            pageNumberingScheme: new PageNumberingScheme([], []),
            textFrames: TextFrames::ofPages([]),
            columnRegions: [[$region()], [$region()]],
            removedTexts: [new RemovedText(1, 'Seite 1', RemovalReason::PageNumber), new RemovedText(2, 'Seite 2', RemovalReason::PageNumber)],
            rotatedWords: [[$rotatedWord('Kapitel')], [$rotatedWord('Anhang')]],
            wordBoxShortfalls: [$shortfall, $shortfall],
            pageTurns: [new PageTurn(TextDirection::QuarterTurnLeft, 1262.0, 892.0)],
            pagesNotTurned: [1 => 'unexpected LogicException'],
        );
    }
}
