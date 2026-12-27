<?php

declare(strict_types=1);

namespace PdfReader\Tests\Unit\Structure;

use PdfReader\Layout\PageSize;
use PdfReader\Layout\PageTurn;
use PdfReader\Layout\PdfImage;
use PdfReader\Layout\PdfImageListReader;
use PdfReader\Layout\PlacedImage;
use PdfReader\Layout\SvgDrawingReader;
use PdfReader\Layout\TextDirection;
use PdfReader\Layout\VectorRegion;
use PdfReader\Structure\FigureFilter;
use PdfReader\Structure\StructureDraft;
use PHPUnit\Framework\TestCase;

final class FigureFilterTest extends TestCase
{
    public function testFindsTheFiguresOfTheRecordedRatschlag(): void
    {
        // Signatures on page 15, the letterhead logo on pages 17 to 20, icons, strips and masks: none of them counts.
        $images = (new PdfImageListReader())->read($this->fixture('ratschlag-25.0711.01-list.txt'));

        self::assertSame([17 => 3, 19 => 3], $this->countFigures($images));
    }

    public function testTheSignaturesOfTheAnfrageAreNoFigures(): void
    {
        $images = (new PdfImageListReader())->read($this->fixture('anfrage-24.5111.02-list.txt'));

        self::assertSame([], $this->countFigures($images));
    }

    public function testAFigureIsAtLeastOneInchInBothDirections(): void
    {
        self::assertSame([3 => 1], $this->countFigures([new PdfImage(3, 150, 150, 150, 150, 1)]));
        self::assertSame([], $this->countFigures([new PdfImage(3, 149, 300, 150, 150, 1)]), 'just under an inch wide');
        self::assertSame([], $this->countFigures([new PdfImage(3, 300, 149, 150, 150, 1)]), 'just under an inch high');
    }

    public function testAFigureIsAtMostFourTimesAsLongAsItIsWide(): void
    {
        self::assertSame([3 => 1], $this->countFigures([new PdfImage(3, 600, 150, 150, 150, 1)]));
        self::assertSame([], $this->countFigures([new PdfImage(3, 601, 150, 150, 150, 1)]));
    }

    public function testASoftMaskIsNoFigure(): void
    {
        self::assertSame([], $this->countFigures([new PdfImage(3, 600, 400, 150, 150, 1, isSoftMask: true)]));
    }

    public function testAnImageOnMoreThanTwoPagesIsNoFigure(): void
    {
        $onTwoPages = [new PdfImage(3, 600, 400, 150, 150, 7), new PdfImage(4, 600, 400, 150, 150, 7)];

        self::assertSame([3 => 1, 4 => 1], $this->countFigures($onTwoPages));
        self::assertSame([], $this->countFigures([...$onTwoPages, new PdfImage(5, 600, 400, 150, 150, 7)]));
    }

    public function testCountsAnObjectOnlyOncePerPageAndSortsByPage(): void
    {
        $result = $this->countFigures([
            new PdfImage(9, 600, 400, 150, 150, 2),
            new PdfImage(4, 600, 400, 150, 150, 1),
            new PdfImage(4, 600, 400, 150, 150, 1),
            new PdfImage(4, 600, 300, 150, 150, 3),
        ]);

        self::assertSame([4 => 2, 9 => 1], $result);
    }

    public function testThePageOfAScanIsNoFigure(): void
    {
        // A scanned page with a text layer: one image of 8.27 by 11.69 inches on every A4 page.
        $scan = [];
        foreach ([1, 2, 3, 4] as $page) {
            $scan[] = new PdfImage($page, 2480, 3508, 300, 300, 10 + $page);
        }

        self::assertSame([], $this->countFigures($scan, $this->a4Pages(4)));
    }

    public function testARotatedScanPageIsNoFigureWhicheverWayPopplerReportsItsResolution(): void
    {
        // 26.5165.01: the pages are stored as landscape A4 with a rotation of 270 degrees and shown as portrait; the image
        // is the landscape scan. Poppler 20.11 reports the resolution along the shown page (425 by 213 ppi: 8.25 by 11.64
        // inches), poppler 26.10 along the stored one (300 by 300 ppi: 11.69 by 8.27 inches). Both mean the same page.
        $pages = $this->a4Pages(2);
        $reportedAlongTheShownPage = [new PdfImage(1, 3507, 2480, 425, 213, 23), new PdfImage(2, 3507, 2480, 425, 213, 6)];
        $reportedAlongTheStoredPage = [new PdfImage(1, 3507, 2480, 300, 300, 23), new PdfImage(2, 3507, 2480, 300, 300, 6)];

        self::assertSame([], $this->countFigures($reportedAlongTheShownPage, $pages, lineCountsByPage: [13, 13]));
        self::assertSame([], $this->countFigures($reportedAlongTheStoredPage, $pages, lineCountsByPage: [13, 13]));
    }

    public function testALandscapeFigureOnAPortraitPageThatDoesNotFillItStaysAFigure(): void
    {
        // A photo of 5.8 by 3.9 inches: turned or not, it fills no page.
        self::assertSame([3 => 1], $this->countFigures([new PdfImage(3, 1750, 1170, 300, 300, 1)], $this->a4Pages(20), lineCountsByPage: array_fill(0, 20, 13)));
    }

    public function testAnImageThatCoversThePageInOneDirectionOnlyIsAFigure(): void
    {
        $pages = $this->a4Pages(20);
        $lineCountsByPage = array_fill(0, 20, 13);

        self::assertSame([3 => 1], $this->countFigures([new PdfImage(3, 2480, 1500, 300, 300, 1)], $pages, lineCountsByPage: $lineCountsByPage), 'full width, half the height');
        self::assertSame([3 => 1], $this->countFigures([new PdfImage(3, 1500, 3508, 300, 300, 1)], $pages, lineCountsByPage: $lineCountsByPage), 'full height, half the width');
        self::assertSame([], $this->countFigures([new PdfImage(3, 2240, 3160, 300, 300, 1)], $pages, lineCountsByPage: $lineCountsByPage), 'at least 90 % in both directions');
    }

    public function testAFigureThatAlmostFillsALandscapePageStaysAFigure(): void
    {
        // Ratschlag 25.0711.01, page 27: a slide page of 13.3 by 7.5 inches, the figure covers 81 % by 97 % of it.
        $slidePages = array_fill(0, 30, new PageSize(13.33, 7.5));

        self::assertSame([27 => 1], $this->countFigures([new PdfImage(27, 1402, 948, 130, 130, 107)], $slidePages, lineCountsByPage: array_fill(0, 30, 13)));
    }

    public function testADocumentWithOneImageOfItsOwnOnAlmostEveryPageIsAScan(): void
    {
        // Scanned with a margin: every image covers only about 70 % of its page, but each page has exactly one.
        $images = [];
        foreach (range(1, 10) as $page) {
            $images[] = new PdfImage($page, 1750, 2450, 300, 300, 100 + $page);
        }
        $nineOfTen = array_slice($images, 1);

        self::assertSame([], $this->countFigures($images, $this->a4Pages(10)));
        self::assertSame([], $this->countFigures($nineOfTen, $this->a4Pages(10)), 'almost every page');
    }

    public function testAnImageWithoutAKnownPrintedSizeDoesNotKeepADocumentFromBeingAScan(): void
    {
        // Every page holds its scan and a background of its own: one pixel stretched over the page, its resolution read as 0.
        [$scan] = $this->scanWithAMargin();

        foreach (['in both directions' => [0, 0], 'in width' => [0, 300], 'in height' => [300, 0]] as $unknown => [$horizontal, $vertical]) {
            $backgrounds = array_map(static fn(int $page): PdfImage => new PdfImage($page, 1, 1, $horizontal, $vertical, 200 + $page), range(1, 10));

            self::assertSame([], $this->countFigures([...$scan, ...$backgrounds], $this->a4Pages(10)), $unknown);
        }
    }

    public function testWithoutPageSizesAnImageWithoutAKnownPrintedSizeCountsAsTheScanOfItsPage(): void
    {
        $images = [new PdfImage(1, 600, 400, 0, 0, 1), new PdfImage(2, 600, 400, 0, 0, 2), new PdfImage(3, 600, 400, 150, 150, 3)];

        self::assertSame([], $this->countFigures($images));
    }

    public function testFiguresOnAFewPagesAndALogoOnEveryPageAreNoScan(): void
    {
        $images = [];
        foreach (range(1, 10) as $page) {
            $images[] = new PdfImage($page, 2171, 392, 1000, 1000, 156);
        }
        $images[] = new PdfImage(3, 600, 400, 150, 150, 1);
        $images[] = new PdfImage(7, 600, 400, 150, 150, 2);

        self::assertSame([3 => 1, 7 => 1], $this->countFigures($images, $this->a4Pages(10)));
    }

    public function testAWideImageThatStandsAloneIsAFigure(): void
    {
        self::assertSame([9 => 1], $this->countFigures([$this->wideImage()], [], [$this->placeOfTheWideImage()]));
    }

    public function testAWideImageWithoutAKnownPlaceIsNoFigure(): void
    {
        self::assertSame([], $this->countFigures([$this->wideImage()]));
    }

    public function testAnEntryIsPlacedOnlyByAnImageOfItsSizeInPixels(): void
    {
        // The placed images are under an inch, so a count can only come from the entry of the list.
        $smallPlaceOf = static fn(int $widthPixels, int $heightPixels): PlacedImage => new PlacedImage(0, $widthPixels, $heightPixels, 100.0, 100.0, 150.0, 175.0, 918.0, 1188.0);

        self::assertSame([], $this->countFigures([$this->photograph()], [], [$smallPlaceOf(600, 400)]));
        self::assertSame([1 => 1], $this->countFigures([$this->photograph()], [], [$smallPlaceOf(601, 400)]), 'another width');
        self::assertSame([1 => 1], $this->countFigures([$this->photograph()], [], [$smallPlaceOf(600, 401)]), 'another height');
    }

    public function testAWideImageThatAnotherImageTouchesIsOneFigureWithIt(): void
    {
        // The wide image ends at 1134. The other image is in the drawing only, not in the list.
        $otherImageAt = static fn(float $top): PlacedImage => new PlacedImage(8, 300, 200, $top, 200.0, $top + 110.0, 365.0, 893.0, 1263.0);

        self::assertSame([9 => 1], $this->countFigures([$this->wideImage()], [], [$this->placeOfTheWideImage(), $otherImageAt(1143.0)]));
        self::assertSame([9 => 2], $this->countFigures([$this->wideImage()], [], [$this->placeOfTheWideImage(), $otherImageAt(1143.1)]));
    }

    public function testTwoImagesSixPointsApartAreOnePicture(): void
    {
        $entries = [$this->photograph(), $this->photograph(objectId: 2)];

        self::assertSame([1 => 1], $this->countFigures($entries, [], [$this->placeOfThePhotograph(), $this->placeOfThePhotograph(top: 309.0)]));
        self::assertSame([1 => 2], $this->countFigures($entries, [], [$this->placeOfThePhotograph(), $this->placeOfThePhotograph(top: 309.1)]));
    }

    public function testPiecesUnderAnInchAreAFigureTogether(): void
    {
        $strips = [$this->placeOfAStrip(100.0), $this->placeOfAStrip(150.0), $this->placeOfAStrip(200.0)];

        self::assertSame([1 => 1], $this->countFigures([], [], $strips));
        self::assertSame([], $this->countFigures([], [], [$strips[0]]), 'one strip alone');
    }

    public function testTheInchIsMeasuredOnWhatCanBeSeen(): void
    {
        // The entry is 10 by 15 inches.
        $scanOfAPage = new PdfImage(1, 2000, 3000, 200, 200, 1);
        $cutOutOfTheScan = fn(float $width, float $height): array => $this->countFigures(
            [$scanOfAPage],
            [],
            [new PlacedImage(0, 2000, 3000, 100.0, 100.0, 100.0 + $height, 100.0 + $width, 918.0, 1188.0)],
        );

        self::assertSame([1 => 1], $cutOutOfTheScan(200.0, 150.0));
        self::assertSame([], $cutOutOfTheScan(200.0, 100.0));
        self::assertSame([1 => 1], $cutOutOfTheScan(108.0, 108.0), 'an inch in both directions');
        self::assertSame([], $cutOutOfTheScan(107.9, 200.0), 'just under an inch wide');
        self::assertSame([], $cutOutOfTheScan(200.0, 107.9), 'just under an inch high');
    }

    public function testARepeatedImageLeavesBeforeTheJoining(): void
    {
        // A band of 5.2 to 1 between two photographs, 9 pixels from each of them.
        $places = [
            $this->placeOfThePhotograph(),
            new PlacedImage(0, 940, 180, 309.0, 100.0, 391.0, 400.0, 918.0, 1188.0),
            $this->placeOfThePhotograph(top: 400.0),
        ];
        $photographs = [$this->photograph(), $this->photograph(objectId: 2)];
        $bandOnTwoPages = [$this->band(1), $this->band(2)];
        $bandOnThreePages = [...$bandOnTwoPages, $this->band(3)];

        self::assertSame([1 => 2], $this->countFigures([...$photographs, ...$bandOnThreePages], [], $places), 'on three pages');
        self::assertSame([1 => 1], $this->countFigures([...$photographs, ...$bandOnTwoPages], [], $places), 'on two pages');
        self::assertSame([1 => 1], $this->countFigures([...$photographs, ...$bandOnThreePages, $this->band(1, objectId: 8)], [], $places), 'one object of its size stands on one page');
    }

    public function testStripsOnePixelHighThatRepeatOnEveryPageAreNoFigure(): void
    {
        // A watermark in strips: one object, stretched so far that pdfimages gives its resolution as a fraction.
        $list = '';
        $strips = [];
        foreach ([1, 2, 3] as $page) {
            $list .= sprintf("%4d     0 image    2239     1  rgb     3   8  image  no         6  0   300 0.385   12B 0.2%%\n", $page);
            foreach ([300.0, 580.0] as $top) {
                $strips[] = new PlacedImage($page - 1, 2239, 1, $top, 50.0, $top + 280.0, 850.0, 918.0, 1188.0);
            }
        }

        self::assertSame([], $this->countFigures((new PdfImageListReader())->read($list), [], $strips));
    }

    public function testTheSoftMaskOfARepeatedImageDoesNotMakeItAFigure(): void
    {
        $logoOnThreePages = [$this->photograph(), new PdfImage(2, 600, 400, 150, 150, 1), new PdfImage(3, 600, 400, 150, 150, 1)];
        $itsSoftMask = new PdfImage(1, 600, 400, 150, 150, 2, isSoftMask: true);

        self::assertSame([], $this->countFigures([...$logoOnThreePages, $itsSoftMask], [], [$this->placeOfThePhotograph()]));
    }

    public function testAPlacedImageWithoutAnEntryOfTheListIsAPicture(): void
    {
        self::assertSame([1 => 1], $this->countFigures([], [], [$this->placeOfThePhotograph()]));
    }

    public function testAnImageDrawnOverItselfIsOnePicture(): void
    {
        $place = $this->placeOfThePhotograph();

        self::assertSame([1 => 1], $this->countFigures([$this->photograph()], [], [$place, $place, $place]));
    }

    public function testAnImagePlacedTwiceApartIsTwoFigures(): void
    {
        self::assertSame([1 => 2], $this->countFigures([$this->photograph()], [], [$this->placeOfThePhotograph(), $this->placeOfThePhotograph(top: 600.0)]));
    }

    public function testAPictureCountsOnceWhateverTheListHolds(): void
    {
        $imageAndItsHardMask = [$this->photograph(), $this->photograph(objectId: 2)];

        self::assertSame([1 => 1], $this->countFigures($imageAndItsHardMask, [], [$this->placeOfThePhotograph()]));
    }

    public function testAPictureOnAnEmptiedPageIsNoFigure(): void
    {
        self::assertSame([], $this->countFigures([], [], [$this->placeOfThePhotograph()], emptiedPageIndexes: [0]));
        self::assertSame([1 => 1], $this->countFigures([], [], [$this->placeOfThePhotograph()], emptiedPageIndexes: [1]), 'another page is emptied');
    }

    public function testAPictureThatCoversItsSheetIsAFigureUnlessTextStandsOnIt(): void
    {
        $countWithLines = fn(PlacedImage $place, array $lineCountsByPage): array => $this->countFigures([$this->photograph()], [], [$place], lineCountsByPage: $lineCountsByPage);

        self::assertSame([1 => 1], $countWithLines($this->placeFromTheTopEdgeTo(1188.0), [12]));
        self::assertSame([], $countWithLines($this->placeFromTheTopEdgeTo(1188.0), [13]));
        self::assertSame([1 => 1], $countWithLines($this->placeFromTheTopEdgeTo(1188.0), []), 'a draft built by hand has no line counts');
        self::assertSame([1 => 1], $countWithLines($this->placeFromTheTopEdgeTo(1069.1), [13]), 'just under 90 % of the height');
    }

    public function testAnEntryOfTheListThatCoversItsPageFollowsTheLinesToo(): void
    {
        $upright = new PdfImage(1, 2480, 3508, 300, 300, 11);
        $turnedByAQuarter = new PdfImage(1, 3508, 2480, 300, 300, 11);

        foreach (['upright' => $upright, 'turned by a quarter' => $turnedByAQuarter] as $name => $image) {
            self::assertSame([1 => 1], $this->countFigures([$image], $this->a4Pages(1), lineCountsByPage: [12]), $name);
            self::assertSame([], $this->countFigures([$image], $this->a4Pages(1), lineCountsByPage: [13]), $name);
        }
    }

    public function testTheLinesOfAnotherPageDoNotCount(): void
    {
        $entry = new PdfImage(1, 2480, 3508, 300, 300, 11);

        self::assertSame([1 => 1], $this->countFigures([$this->photograph()], [], [$this->placeFromTheTopEdgeTo(1188.0)], lineCountsByPage: [0, 13]));
        self::assertSame([1 => 1], $this->countFigures([$entry], $this->a4Pages(2), lineCountsByPage: [0, 13]), 'an entry of the list');
    }

    public function testAScanAndAnEmptiedPageShowNoFigureWhateverTheirLines(): void
    {
        $scan = [];
        $places = [];
        foreach ([1, 2, 3, 4] as $page) {
            $scan[] = new PdfImage($page, 2480, 3508, 300, 300, 10 + $page);
            $places[] = new PlacedImage($page - 1, 2480, 3508, 0.0, 0.0, 1263.0, 893.0, 893.0, 1263.0);
        }

        self::assertSame([], $this->countFigures($scan, $this->a4Pages(4), $places, lineCountsByPage: [0, 0, 0, 0]), 'a scan');
        self::assertSame([], $this->countFigures([], [], [$places[0]], emptiedPageIndexes: [0], lineCountsByPage: [0]), 'a picture on an emptied page');
        self::assertSame([], $this->countFigures([$scan[0]], $this->a4Pages(1), emptiedPageIndexes: [0], lineCountsByPage: [0]), 'an entry of the list on an emptied page');
        self::assertSame([1 => 1], $this->countFigures([$scan[0]], $this->a4Pages(2), emptiedPageIndexes: [1], lineCountsByPage: [0, 0]), 'another page is emptied');
    }

    public function testAScanShowsNoPictures(): void
    {
        [$images, $places] = $this->scanWithAMargin();

        self::assertSame([], $this->countFigures($images, $this->a4Pages(10), $places));
        self::assertSame(array_fill(1, 10, 1), $this->countFigures([], $this->a4Pages(10), $places), 'the places alone');
    }

    public function testAnImageTheDrawingDoesNotPlaceIsJudgedFromTheList(): void
    {
        $places = [$this->placeOfThePhotograph()];

        self::assertSame([1 => 2], $this->countFigures([$this->photograph(), new PdfImage(1, 800, 800, 150, 150, 2)], [], $places));
        self::assertSame([1 => 1], $this->countFigures([$this->photograph(), new PdfImage(1, 940, 180, 150, 150, 2)], [], $places), 'more than four times as long as wide');
    }

    public function testAPageWithoutPlacedImagesCountsFromTheList(): void
    {
        $images = [new PdfImage(2, 600, 400, 150, 150, 2), new PdfImage(2, 600, 400, 150, 150, 3), $this->photograph()];

        self::assertSame([1 => 1, 2 => 2], $this->countFigures($images, [], [$this->placeOfThePhotograph()]));
    }

    public function testLooksOnlyAtTheImagesOfItsOwnPage(): void
    {
        $wouldTouch = [$this->placeOfThePhotograph(pageIndex: 1), $this->placeOfThePhotograph(top: 300.0)];
        $entryOfPageTwo = new PdfImage(2, 600, 400, 150, 150, 2);

        self::assertSame([1 => 1, 2 => 1], $this->countFigures([], [], $wouldTouch));
        self::assertSame([1 => 1, 2 => 1], $this->countFigures([$entryOfPageTwo], [], [$this->placeOfThePhotograph()]), 'placed on page 1 only');
    }

    public function testJoinsAPageOfTwoThousandImages(): void
    {
        $grid = [];
        for ($i = 0; $i < 2000; ++$i) {
            $top = 30.0 * intdiv($i, 50);
            $left = 30.0 * ($i % 50);
            $grid[] = new PlacedImage(0, 20, 20, $top, $left, $top + 20.0, $left + 20.0, 1500.0, 1200.0);
        }

        self::assertSame([], $this->countFigures([], [], $grid));
    }

    public function testTheWideDiagramsOfRecordedPagesAreFigures(): void
    {
        $flowDiagram = $this->recordedImages('gr-24.1391.01-list.txt');
        $tableAsPicture = $this->recordedImages('gr-25.1220.01-list.txt');

        self::assertSame([10 => 1], $this->countFigures($flowDiagram), 'without the drawing');
        self::assertSame([9 => 1, 10 => 1], $this->countFigures($flowDiagram, [], $this->recordedPlaces('gr-24.1391.01-page-9.svg', 8)));
        self::assertSame([8 => 1], $this->countFigures($tableAsPicture), 'without the drawing');
        self::assertSame([4 => 1, 8 => 1], $this->countFigures($tableAsPicture, [], $this->recordedPlaces('gr-25.1220.01-page-4.svg', 3)));
    }

    public function testThePiecesOfARecordedPhotographAreOneFigure(): void
    {
        $images = $this->recordedImages('newsletter-nhcf-list.txt');

        self::assertSame(1, $this->countFigures($images, [], $this->recordedPlaces('newsletter-nhcf-page-4.svg', 3))[4] ?? 0);
        self::assertSame(1, $this->countFigures($images, [], $this->recordedPlaces('newsletter-nhcf-page-7.svg', 6))[7] ?? 0);
    }

    public function testTheShadowsOfARecordedTitlePanelAreNoFigures(): void
    {
        // The drawing of page 1 places the photograph, which covers the sheet, but not the three shadows. Both title
        // photographs count, because this test gives no lines.
        $counts = $this->countFigures($this->recordedImages('ch-efk-whistleblowing-list.txt'), [], $this->recordedPlaces('ch-efk-whistleblowing-page-1.svg', 0));

        self::assertSame([1 => 1, 5 => 1], $counts);
    }

    public function testTheSketchesCutOutOfARecordedScanAreFigures(): void
    {
        // The list gives the size of the whole scan, which covers the page; only the drawing knows the cut.
        $images = $this->recordedImages('de-skript-ulm-list.txt');
        $pages = $this->a4Pages(44);
        $lineCountsByPage = array_fill(0, 44, 13);

        self::assertArrayNotHasKey(42, $this->countFigures($images, $pages, lineCountsByPage: $lineCountsByPage), 'without the drawing');
        self::assertSame(2, $this->countFigures($images, $pages, $this->recordedPlaces('de-skript-ulm-page-42.svg', 41), lineCountsByPage: $lineCountsByPage)[42] ?? 0);
    }

    public function testATitlePhotographOfARecordedPageIsAFigure(): void
    {
        // Page 11 has four lines.
        $lineCountsByPage = [...array_fill(0, 10, 0), 4];
        $counts = $this->countFigures($this->recordedImages('bl-afp-2027-2030-list.txt'), [], $this->recordedPlaces('bl-afp-2027-2030-page-11.svg', 10), lineCountsByPage: $lineCountsByPage);

        self::assertSame(1, $counts[11] ?? 0);
    }

    public function testARecordedBackgroundIsNoFigure(): void
    {
        // Letterhead paper under 18 lines of text.
        $counts = $this->countFigures($this->recordedImages('de-karlsruhe-ns-list.txt'), [], $this->recordedPlaces('de-karlsruhe-ns-page-1.svg', 0), lineCountsByPage: [18]);

        self::assertArrayNotHasKey(1, $counts);
    }

    public function testAPictureAndAGraphicSixPointsApartAreOneFigure(): void
    {
        $draft = $this->draftWith([$this->placeOfThePhotograph()], [$this->photograph()]);
        $touching = $this->graphic();
        $apart = $this->graphic(top: 309.1);

        self::assertSame([$touching], $this->graphicsInFigures($draft, [$touching]));
        self::assertSame([1 => 1], $this->countWithGraphics($draft, [$touching]));
        self::assertSame([], $this->graphicsInFigures($draft, [$apart]));
        self::assertSame([1 => 1], $this->countWithGraphics($draft, []), 'the photograph alone');
    }

    public function testAPictureThatOverlapsAGraphicByAnyShareIsOneFigureWithIt(): void
    {
        $draft = $this->draftWith([$this->placeOfThePhotograph()], [$this->photograph()]);
        $graphic = $this->graphic(top: 290.0);

        self::assertSame([$graphic], $this->graphicsInFigures($draft, [$graphic]));
        self::assertSame([1 => 1], $this->countWithGraphics($draft, [$graphic]));
    }

    public function testAPictureUnderAnInchMakesAGraphicAFigure(): void
    {
        $draft = $this->draftWith([new PlacedImage(0, 50, 50, 400.0, 200.0, 450.0, 250.0, 918.0, 1188.0)]);
        $graphic = $this->graphic();

        self::assertSame([$graphic], $this->graphicsInFigures($draft, [$graphic]));
        self::assertSame([1 => 1], $this->countWithGraphics($draft, [$graphic]));
        self::assertSame([], $this->countWithGraphics($draft, []), 'without the graphic');
    }

    public function testARepeatedImageMakesNoGraphicAFigure(): void
    {
        $onThreePages = array_map(static fn(int $page): PdfImage => new PdfImage($page, 600, 400, 150, 150, 1), [1, 2, 3]);
        $draft = $this->draftWith([$this->placeOfThePhotograph()], $onThreePages);

        self::assertSame([], $this->graphicsInFigures($draft, [$this->graphic()]));
        self::assertSame([], $this->countWithGraphics($draft, [$this->graphic()]));
    }

    public function testTheSoftMaskOfARepeatedImageDoesNotMakeAGraphicAFigure(): void
    {
        $logoOnThreePages = array_map(static fn(int $page): PdfImage => new PdfImage($page, 600, 400, 150, 150, 1), [1, 2, 3]);
        $itsSoftMask = new PdfImage(1, 600, 400, 150, 150, 2, isSoftMask: true);
        $draft = $this->draftWith([$this->placeOfThePhotograph()], [...$logoOnThreePages, $itsSoftMask]);

        self::assertSame([], $this->graphicsInFigures($draft, [$this->graphic()]));
    }

    public function testTheBackgroundOfThePageMakesNoGraphicAFigure(): void
    {
        $graphic = $this->graphic();
        $underThirteenLines = $this->draftWith([$this->placeFromTheTopEdgeTo(1188.0)], lineCountsByPage: [13]);
        $underTwelveLines = $this->draftWith([$this->placeFromTheTopEdgeTo(1188.0)], lineCountsByPage: [12]);

        self::assertSame([], $this->graphicsInFigures($underThirteenLines, [$graphic]));
        self::assertSame([], $this->countWithGraphics($underThirteenLines, [$graphic]));
        self::assertSame([$graphic], $this->graphicsInFigures($underTwelveLines, [$graphic]));
        self::assertSame([1 => 1], $this->countWithGraphics($underTwelveLines, [$graphic]));
    }

    public function testAPictureThatTouchesTwoGraphicsIsOneFigureWithBoth(): void
    {
        $draft = $this->draftWith([$this->placeOfThePhotograph()]);
        $below = $this->graphic();
        $beside = $this->graphicAt(100.0, 409.0, 290.0, 700.0);

        self::assertSame([$beside, $below], $this->graphicsInFigures($draft, [$beside, $below]), 'in the order given');
        self::assertSame([1 => 1], $this->countWithGraphics($draft, [$beside, $below]));
    }

    public function testTwoPicturesOnOneGraphicAreOneFigure(): void
    {
        $draft = $this->draftWith([$this->placeOfThePhotograph(), $this->placeOfThePhotograph(top: 609.0)]);

        self::assertSame([1 => 1], $this->countWithGraphics($draft, [$this->graphic()]));
        self::assertSame([1 => 2], $this->countWithGraphics($draft, []), 'without the graphic');
    }

    public function testTwoGraphicsThatTouchAreOneFigureWithTheirPictures(): void
    {
        $draft = $this->draftWith([$this->placeOfThePhotograph(), $this->placeOfThePhotograph(top: 909.0)]);
        $graphicEndingAt900 = fn(float $top): VectorRegion => $this->graphicAt($top, 100.0, 900.0, 400.0);

        self::assertSame([1 => 1], $this->countWithGraphics($draft, [$this->graphic(), $graphicEndingAt900(609.0)]));
        self::assertSame([1 => 2], $this->countWithGraphics($draft, [$this->graphic(), $graphicEndingAt900(609.1)]));
    }

    public function testAGraphicThatTouchesAFigureOnlyThroughAnotherGraphicIsNotPartOfIt(): void
    {
        $draft = $this->draftWith([$this->placeOfThePhotograph()]);
        $withThePicture = $this->graphic();
        $behindIt = $this->graphicAt(609.0, 100.0, 900.0, 400.0);

        self::assertSame([$withThePicture], $this->graphicsInFigures($draft, [$withThePicture, $behindIt]));
        self::assertSame([1 => 1], $this->countWithGraphics($draft, [$withThePicture]));
    }

    public function testAPictureApartFromTheFigureCountsBesideIt(): void
    {
        $draft = $this->draftWith([$this->placeOfThePhotograph(), $this->placeOfThePhotograph(top: 700.0)]);

        self::assertSame([1 => 2], $this->countWithGraphics($draft, [$this->graphic()]));
    }

    public function testAGraphicThatNoPictureTouchesAddsNothingToTheCount(): void
    {
        $graphic = $this->graphic(top: 400.0);

        self::assertSame([1 => 1], $this->countWithGraphics($this->draftWith([$this->placeOfThePhotograph()]), [$graphic]));
        self::assertSame([], $this->countWithGraphics($this->draftWith([]), [$graphic]), 'a page without a picture');
    }

    public function testAnEntryOfTheListWithoutAPlaceCountsBesideTheFigure(): void
    {
        $draft = $this->draftWith([$this->placeOfThePhotograph()], [$this->photograph(), new PdfImage(1, 800, 800, 150, 150, 2)]);

        self::assertSame([1 => 2], $this->countWithGraphics($draft, [$this->graphic()]));
    }

    public function testInAScanAndOnAnEmptiedPageNoGraphicIsPartOfAFigure(): void
    {
        [$images, $places] = $this->scanWithAMargin();
        $scan = $this->draftWith($places, $images, $this->a4Pages(10));
        $emptied = $this->draftWith([$this->placeOfThePhotograph()], emptiedPageIndexes: [0]);
        $graphic = $this->graphic();

        foreach (['a scan' => $scan, 'an emptied page' => $emptied] as $name => $draft) {
            self::assertSame([], $this->graphicsInFigures($draft, [$graphic]), $name);
            self::assertSame([], $this->countWithGraphics($draft, [$graphic]), $name);
        }
    }

    public function testOnAPageSetSidewaysThePictureIsTurnedBeforeItIsCompared(): void
    {
        // The sheet and the turned boxes of PageTurnTest. The graphics stand in the positions of the turned page.
        $place = new PlacedImage(0, 60, 600, 200.0, 100.0, 500.0, 130.0, 600.0, 900.0);
        $directionsAndGraphics = [
            'text read from the bottom up' => [TextDirection::QuarterTurnLeft, $this->graphicAt(139.0, 400.0, 300.0, 700.0)],
            'text read from the top down' => [TextDirection::QuarterTurnRight, $this->graphicAt(300.0, 200.0, 461.0, 500.0)],
        ];

        foreach ($directionsAndGraphics as $name => [$direction, $graphic]) {
            $turned = $this->draftWith([$place], pageTurns: [new PageTurn($direction, 600.0, 900.0)]);

            self::assertSame([$graphic], $this->graphicsInFigures($turned, [$graphic]), $name);
            self::assertSame([1 => 1], $this->countWithGraphics($turned, [$graphic]), $name);
            self::assertSame([], $this->graphicsInFigures($this->draftWith([$place]), [$graphic]), $name . ', without the turn');
        }
    }

    public function testAGraphicOfAnotherPageIsNotTouched(): void
    {
        $draft = $this->draftWith([$this->placeOfThePhotograph()]);
        $onPageTwo = new VectorRegion(1, 309.0, 100.0, 600.0, 400.0, 6, 1188.0);

        self::assertSame([], $this->graphicsInFigures($draft, [$onPageTwo]));
        self::assertSame([1 => 1], $this->countWithGraphics($draft, [$onPageTwo]));

        $smallPicture = $this->draftWith([new PlacedImage(0, 50, 50, 400.0, 200.0, 450.0, 250.0, 918.0, 1188.0)]);
        self::assertSame([], $this->countWithGraphics($smallPicture, [$onPageTwo]), 'a picture under an inch stays none');
    }

    public function testTheMapOfARecordedPageIsOneFigure(): void
    {
        $drawing = (new SvgDrawingReader())->readDrawing((string) file_get_contents(__DIR__ . '/../../fixtures/svg/gr-25.2044.01-page-6.svg'), 5);
        $graphics = array_values(array_filter($drawing->regions, static fn(VectorRegion $region): bool => !$region->rasterOnly));
        $draft = $this->draftWith($drawing->placedImages, $this->recordedImages('gr-25.2044.01-list.txt'));

        self::assertNotSame([], $graphics);
        self::assertSame($graphics, $this->graphicsInFigures($draft, $graphics));
        self::assertSame(1, $this->countWithGraphics($draft, $graphics)[6] ?? 0);
    }

    /**
     * @param list<PlacedImage>    $placedImages
     * @param list<PdfImage>       $images
     * @param list<PageSize>       $pageSizes
     * @param list<int>            $emptiedPageIndexes
     * @param list<int>            $lineCountsByPage
     * @param array<int, PageTurn> $pageTurns
     */
    private function draftWith(array $placedImages, array $images = [], array $pageSizes = [], array $emptiedPageIndexes = [], array $lineCountsByPage = [], array $pageTurns = []): StructureDraft
    {
        return new StructureDraft(
            [],
            [],
            images: $images,
            pageSizes: $pageSizes,
            emptiedPageIndexes: $emptiedPageIndexes,
            placedImages: $placedImages,
            lineCountsByPage: $lineCountsByPage,
            pageTurns: $pageTurns,
        );
    }

    /**
     * @param list<VectorRegion> $graphics
     *
     * @return list<VectorRegion>
     */
    private function graphicsInFigures(StructureDraft $draft, array $graphics): array
    {
        return (new FigureFilter())->graphicsInFigures($draft, $graphics);
    }

    /**
     * @param list<VectorRegion> $graphics
     *
     * @return array<int, int> page (from 1) => number of figures on it
     */
    private function countWithGraphics(StructureDraft $draft, array $graphics): array
    {
        return (new FigureFilter())->figureCountsByPage($draft->withGraphicsInFigures($graphics));
    }

    /**
     * A drawn graphic of page 1 below the photograph, 9 pixels from it.
     */
    private function graphic(float $top = 309.0): VectorRegion
    {
        return $this->graphicAt($top, 100.0, 600.0, 400.0);
    }

    private function graphicAt(float $top, float $left, float $bottom, float $right): VectorRegion
    {
        return new VectorRegion(0, $top, $left, $bottom, $right, 6, 1188.0);
    }

    /**
     * @param list<PdfImage>    $images
     * @param list<PageSize>    $pageSizes
     * @param list<PlacedImage> $placedImages
     * @param list<int>         $emptiedPageIndexes
     * @param list<int>         $lineCountsByPage
     *
     * @return array<int, int> page (from 1) => number of figures on it
     */
    private function countFigures(array $images, array $pageSizes = [], array $placedImages = [], array $emptiedPageIndexes = [], array $lineCountsByPage = []): array
    {
        return (new FigureFilter())->figureCountsByPage($this->draftWith($placedImages, $images, $pageSizes, $emptiedPageIndexes, $lineCountsByPage));
    }

    /**
     * An entry of the list for a photograph of 4 by 2.7 inches on page 1.
     */
    private function photograph(int $objectId = 1): PdfImage
    {
        return new PdfImage(1, 600, 400, 150, 150, $objectId);
    }

    private function placeOfThePhotograph(float $top = 100.0, int $pageIndex = 0): PlacedImage
    {
        return new PlacedImage($pageIndex, 600, 400, $top, 100.0, $top + 200.0, 400.0, 918.0, 1188.0);
    }

    /**
     * The photograph over the whole width of the first sheet, which is 1188 pixels high.
     */
    private function placeFromTheTopEdgeTo(float $bottom): PlacedImage
    {
        return new PlacedImage(0, 600, 400, 0.0, 0.0, $bottom, 918.0, 918.0, 1188.0);
    }

    /**
     * The scan of testADocumentWithOneImageOfItsOwnOnAlmostEveryPageIsAScan, 5.8 by 8.2 inches on ten pages of A4, with
     * the places of its images.
     *
     * @return array{list<PdfImage>, list<PlacedImage>}
     */
    private function scanWithAMargin(): array
    {
        $images = [];
        $places = [];
        foreach (range(1, 10) as $page) {
            $images[] = new PdfImage($page, 1750, 2450, 300, 300, 100 + $page);
            $places[] = new PlacedImage($page - 1, 1750, 2450, 100.0, 100.0, 982.0, 730.0, 893.0, 1263.0);
        }

        return [$images, $places];
    }

    /**
     * A strip of 300 by 50 pixels on the sheet, less than an inch high.
     */
    private function placeOfAStrip(float $top): PlacedImage
    {
        return new PlacedImage(0, 600, 100, $top, 100.0, $top + 50.0, 400.0, 918.0, 1188.0);
    }

    private function band(int $page, int $objectId = 7): PdfImage
    {
        return new PdfImage($page, 940, 180, 150, 150, $objectId);
    }

    /**
     * A made-up image like the flow diagram of 24.1391.01, page 9 (941 x 189 pixels): 6.3 by 1.2 inches, 5.2 times as
     * long as wide.
     */
    private function wideImage(): PdfImage
    {
        return new PdfImage(9, 940, 180, 150, 150, 25);
    }

    private function placeOfTheWideImage(): PlacedImage
    {
        return new PlacedImage(8, 940, 180, 999.0, 93.0, 1134.0, 798.0, 893.0, 1263.0);
    }

    /**
     * @return list<PdfImage>
     */
    private function recordedImages(string $name): array
    {
        return (new PdfImageListReader())->read($this->fixture($name));
    }

    /**
     * @return list<PlacedImage>
     */
    private function recordedPlaces(string $name, int $pageIndex): array
    {
        return (new SvgDrawingReader())->readDrawing((string) file_get_contents(__DIR__ . '/../../fixtures/svg/' . $name), $pageIndex)->placedImages;
    }

    /**
     * @return list<PageSize>
     */
    private function a4Pages(int $count): array
    {
        return array_fill(0, $count, new PageSize(8.27, 11.69));
    }

    private function fixture(string $name): string
    {
        return (string) file_get_contents(__DIR__ . '/../../fixtures/images/' . $name);
    }
}
