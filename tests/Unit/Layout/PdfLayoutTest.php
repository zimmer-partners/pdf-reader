<?php

declare(strict_types=1);

namespace PdfReader\Tests\Unit\Layout;

use PdfReader\Completeness\RemovalReason;
use PdfReader\Completeness\RemovedText;
use PdfReader\Layout\LayoutPage;
use PdfReader\Layout\PageNumberingScheme;
use PdfReader\Layout\PdfImage;
use PdfReader\Layout\PdfLayout;
use PdfReader\Layout\Region;
use PdfReader\Layout\RegionKind;
use PdfReader\Layout\TextFrames;
use PdfReader\Layout\VectorRegion;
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
}
