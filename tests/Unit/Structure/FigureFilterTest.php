<?php

declare(strict_types=1);

namespace PdfReader\Tests\Unit\Structure;

use PdfReader\Layout\PageSize;
use PdfReader\Layout\PdfImage;
use PdfReader\Layout\PdfImageListReader;
use PdfReader\Layout\PlacedImage;
use PdfReader\Layout\SvgDrawingReader;
use PdfReader\Structure\FigureFilter;
use PHPUnit\Framework\TestCase;

final class FigureFilterTest extends TestCase
{
    public function testFindsTheFiguresOfTheRecordedRatschlag(): void
    {
        // Signatures on page 15, the letterhead logo on pages 17 to 20, icons, strips and masks: none of them counts.
        $images = (new PdfImageListReader())->read($this->fixture('ratschlag-25.0711.01-list.txt'));

        self::assertSame([17 => 3, 19 => 3], (new FigureFilter())->figureCountsByPage($images));
    }

    public function testTheSignaturesOfTheAnfrageAreNoFigures(): void
    {
        $images = (new PdfImageListReader())->read($this->fixture('anfrage-24.5111.02-list.txt'));

        self::assertSame([], (new FigureFilter())->figureCountsByPage($images));
    }

    public function testAFigureIsAtLeastOneInchInBothDirections(): void
    {
        $filter = new FigureFilter();

        self::assertSame([3 => 1], $filter->figureCountsByPage([new PdfImage(3, 150, 150, 150, 150, 1)]));
        self::assertSame([], $filter->figureCountsByPage([new PdfImage(3, 149, 300, 150, 150, 1)]), 'just under an inch wide');
        self::assertSame([], $filter->figureCountsByPage([new PdfImage(3, 300, 149, 150, 150, 1)]), 'just under an inch high');
    }

    public function testAFigureIsAtMostFourTimesAsLongAsItIsWide(): void
    {
        $filter = new FigureFilter();

        self::assertSame([3 => 1], $filter->figureCountsByPage([new PdfImage(3, 600, 150, 150, 150, 1)]));
        self::assertSame([], $filter->figureCountsByPage([new PdfImage(3, 601, 150, 150, 150, 1)]));
    }

    public function testASoftMaskIsNoFigure(): void
    {
        self::assertSame([], (new FigureFilter())->figureCountsByPage([new PdfImage(3, 600, 400, 150, 150, 1, isSoftMask: true)]));
    }

    public function testAnImageOnMoreThanTwoPagesIsNoFigure(): void
    {
        $filter = new FigureFilter();
        $onTwoPages = [new PdfImage(3, 600, 400, 150, 150, 7), new PdfImage(4, 600, 400, 150, 150, 7)];

        self::assertSame([3 => 1, 4 => 1], $filter->figureCountsByPage($onTwoPages));
        self::assertSame([], $filter->figureCountsByPage([...$onTwoPages, new PdfImage(5, 600, 400, 150, 150, 7)]));
    }

    public function testCountsAnObjectOnlyOncePerPageAndSortsByPage(): void
    {
        $result = (new FigureFilter())->figureCountsByPage([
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

        self::assertSame([], (new FigureFilter())->figureCountsByPage($scan, $this->a4Pages(4)));
    }

    public function testARotatedScanPageIsNoFigureWhicheverWayPopplerReportsItsResolution(): void
    {
        // 26.5165.01: the pages are stored as landscape A4 with a rotation of 270 degrees and shown as portrait; the image
        // is the landscape scan. Poppler 20.11 reports the resolution along the shown page (425 by 213 ppi: 8.25 by 11.64
        // inches), poppler 26.10 along the stored one (300 by 300 ppi: 11.69 by 8.27 inches). Both mean the same page.
        $pages = $this->a4Pages(2);
        $reportedAlongTheShownPage = [new PdfImage(1, 3507, 2480, 425, 213, 23), new PdfImage(2, 3507, 2480, 425, 213, 6)];
        $reportedAlongTheStoredPage = [new PdfImage(1, 3507, 2480, 300, 300, 23), new PdfImage(2, 3507, 2480, 300, 300, 6)];

        self::assertSame([], (new FigureFilter())->figureCountsByPage($reportedAlongTheShownPage, $pages));
        self::assertSame([], (new FigureFilter())->figureCountsByPage($reportedAlongTheStoredPage, $pages));
    }

    public function testALandscapeFigureOnAPortraitPageThatDoesNotFillItStaysAFigure(): void
    {
        // A photo of 5.8 by 3.9 inches: turned or not, it fills no page.
        self::assertSame([3 => 1], (new FigureFilter())->figureCountsByPage([new PdfImage(3, 1750, 1170, 300, 300, 1)], $this->a4Pages(20)));
    }

    public function testAnImageThatCoversThePageInOneDirectionOnlyIsAFigure(): void
    {
        $filter = new FigureFilter();
        $pages = $this->a4Pages(20);

        self::assertSame([3 => 1], $filter->figureCountsByPage([new PdfImage(3, 2480, 1500, 300, 300, 1)], $pages), 'full width, half the height');
        self::assertSame([3 => 1], $filter->figureCountsByPage([new PdfImage(3, 1500, 3508, 300, 300, 1)], $pages), 'full height, half the width');
        self::assertSame([], $filter->figureCountsByPage([new PdfImage(3, 2240, 3160, 300, 300, 1)], $pages), 'at least 90 % in both directions');
    }

    public function testAFigureThatAlmostFillsALandscapePageStaysAFigure(): void
    {
        // Ratschlag 25.0711.01, page 27: a slide page of 13.3 by 7.5 inches, the figure covers 81 % by 97 % of it.
        $slidePages = array_fill(0, 30, new PageSize(13.33, 7.5));

        self::assertSame([27 => 1], (new FigureFilter())->figureCountsByPage([new PdfImage(27, 1402, 948, 130, 130, 107)], $slidePages));
    }

    public function testADocumentWithOneImageOfItsOwnOnAlmostEveryPageIsAScan(): void
    {
        // Scanned with a margin: every image covers only about 70 % of its page, but each page has exactly one.
        $images = [];
        foreach (range(1, 10) as $page) {
            $images[] = new PdfImage($page, 1750, 2450, 300, 300, 100 + $page);
        }
        $nineOfTen = array_slice($images, 1);

        self::assertSame([], (new FigureFilter())->figureCountsByPage($images, $this->a4Pages(10)));
        self::assertSame([], (new FigureFilter())->figureCountsByPage($nineOfTen, $this->a4Pages(10)), 'almost every page');
    }

    public function testFiguresOnAFewPagesAndALogoOnEveryPageAreNoScan(): void
    {
        $images = [];
        foreach (range(1, 10) as $page) {
            $images[] = new PdfImage($page, 2171, 392, 1000, 1000, 156);
        }
        $images[] = new PdfImage(3, 600, 400, 150, 150, 1);
        $images[] = new PdfImage(7, 600, 400, 150, 150, 2);

        self::assertSame([3 => 1, 7 => 1], (new FigureFilter())->figureCountsByPage($images, $this->a4Pages(10)));
    }

    public function testAWideImageThatStandsAloneIsAFigure(): void
    {
        self::assertSame([9 => 1], (new FigureFilter())->figureCountsByPage([$this->wideImage()], [], [$this->placeOfTheWideImage()]));
    }

    public function testAWideImageWithoutAKnownPlaceIsNoFigure(): void
    {
        $filter = new FigureFilter();
        $ofAnotherWidth = new PlacedImage(8, 941, 180, 999.0, 93.0, 1134.0, 798.0, 893.0, 1263.0);
        $ofAnotherHeight = new PlacedImage(8, 940, 181, 999.0, 93.0, 1134.0, 798.0, 893.0, 1263.0);

        self::assertSame([], $filter->figureCountsByPage([$this->wideImage()]), 'no placed images');
        self::assertSame([], $filter->figureCountsByPage([$this->wideImage()], [], [$ofAnotherWidth]), 'one of another width only');
        self::assertSame([], $filter->figureCountsByPage([$this->wideImage()], [], [$ofAnotherHeight]), 'one of another height only');
    }

    public function testAWideImageThatAnotherImageTouchesIsNoFigure(): void
    {
        // 6 pt are 9 pixels; the wide image ends at 1134. The other image is in the drawing only, not in the list.
        $filter = new FigureFilter();
        $touching = [$this->placeOfTheWideImage(), $this->placeOfASmallImage(top: 1143.0)];
        $apart = [$this->placeOfTheWideImage(), $this->placeOfASmallImage(top: 1143.1)];

        self::assertSame([], $filter->figureCountsByPage([$this->wideImage()], [], $touching));
        self::assertSame([9 => 1], $filter->figureCountsByPage([$this->wideImage()], [], $apart));
    }

    public function testLooksOnlyAtTheImagesOfItsOwnPage(): void
    {
        $filter = new FigureFilter();
        $touchingOnOtherPages = [$this->placeOfASmallImage(1143.0, pageIndex: 7), $this->placeOfTheWideImage(), $this->placeOfASmallImage(1143.0, pageIndex: 9)];

        self::assertSame([9 => 1], $filter->figureCountsByPage([$this->wideImage()], [], $touchingOnOtherPages));
        self::assertSame([], $filter->figureCountsByPage([$this->wideImage()], [], [$this->placeOfTheWideImage(pageIndex: 9)]), 'placed on the next page only');
    }

    public function testAWideImagePlacedTwiceIsOneFigureWhenBothStandAlone(): void
    {
        $filter = new FigureFilter();
        $place = $this->placeOfTheWideImage();
        $farAbove = new PlacedImage(8, 940, 180, 99.0, 93.0, 234.0, 798.0, 893.0, 1263.0);
        $touchesTheLowerOne = $this->placeOfASmallImage(top: 1143.0);

        self::assertSame([9 => 1], $filter->figureCountsByPage([$this->wideImage()], [], [$place, $farAbove]));
        self::assertSame([], $filter->figureCountsByPage([$this->wideImage()], [], [$place, $this->placeOfTheWideImage()]), 'drawn over itself');
        self::assertSame([], $filter->figureCountsByPage([$this->wideImage()], [], [$place, $farAbove, $touchesTheLowerOne]), 'the first one is touched');
        self::assertSame([], $filter->figureCountsByPage([$this->wideImage()], [], [$farAbove, $place, $touchesTheLowerOne]), 'the second one is touched');
    }

    public function testAWideImageMeetsTheOtherConditionsOfAFigureToo(): void
    {
        $filter = new FigureFilter();
        $flat = new PdfImage(9, 940, 149, 150, 150, 25);
        $onThreePages = [$this->wideImage(), new PdfImage(10, 940, 180, 150, 150, 25), new PdfImage(11, 940, 180, 150, 150, 25)];
        $softMask = new PdfImage(9, 940, 180, 150, 150, 25, isSoftMask: true);

        self::assertSame([], $filter->figureCountsByPage([$flat], [], [new PlacedImage(8, 940, 149, 999.0, 93.0, 1110.0, 798.0, 893.0, 1263.0)]), 'just under an inch high');
        self::assertSame([], $filter->figureCountsByPage($onThreePages, [], [$this->placeOfTheWideImage()]), 'on three pages');
        self::assertSame([], $filter->figureCountsByPage([$softMask], [], [$this->placeOfTheWideImage()]), 'a soft mask');
    }

    public function testAnImageThatIsNotWideIsAFigureWhateverTouchesIt(): void
    {
        $places = [new PlacedImage(8, 600, 400, 834.0, 93.0, 1134.0, 543.0, 893.0, 1263.0), $this->placeOfASmallImage(top: 1134.0)];

        self::assertSame([9 => 1], (new FigureFilter())->figureCountsByPage([new PdfImage(9, 600, 400, 150, 150, 25)], [], $places));
    }

    public function testTheWideDiagramsOfRecordedPagesAreFigures(): void
    {
        $filter = new FigureFilter();
        $flowDiagram = $this->recordedImages('gr-24.1391.01-list.txt');
        $tableAsPicture = $this->recordedImages('gr-25.1220.01-list.txt');

        self::assertSame([10 => 1], $filter->figureCountsByPage($flowDiagram), 'without the drawing');
        self::assertSame([9 => 1, 10 => 1], $filter->figureCountsByPage($flowDiagram, [], $this->recordedPlaces('gr-24.1391.01-page-9.svg', 8)));
        self::assertSame([8 => 1], $filter->figureCountsByPage($tableAsPicture), 'without the drawing');
        self::assertSame([4 => 1, 8 => 1], $filter->figureCountsByPage($tableAsPicture, [], $this->recordedPlaces('gr-25.1220.01-page-4.svg', 3)));
    }

    public function testTheStripsAndShadowsOfRecordedPagesAreNoFigures(): void
    {
        $filter = new FigureFilter();
        $photographInStrips = $filter->figureCountsByPage($this->recordedImages('newsletter-nhcf-list.txt'), [], $this->recordedPlaces('newsletter-nhcf-page-7.svg', 6));
        $shadowsOfATitlePanel = $filter->figureCountsByPage($this->recordedImages('ch-efk-whistleblowing-list.txt'), [], $this->recordedPlaces('ch-efk-whistleblowing-page-1.svg', 0));

        self::assertSame(8, $photographInStrips[7] ?? 0);
        self::assertSame([1 => 1, 5 => 1], $shadowsOfATitlePanel);
    }

    /**
     * A made-up image like the flow diagram of 24.1391.01, page 9 (941 x 189 pixels): 6.3 by 1.2 inches, 5.2 times as
     * long as wide.
     */
    private function wideImage(): PdfImage
    {
        return new PdfImage(9, 940, 180, 150, 150, 25);
    }

    private function placeOfTheWideImage(int $pageIndex = 8): PlacedImage
    {
        return new PlacedImage($pageIndex, 940, 180, 999.0, 93.0, 1134.0, 798.0, 893.0, 1263.0);
    }

    /**
     * An image of 100 by 100 pixels under the wide one, between its left and its right edge.
     */
    private function placeOfASmallImage(float $top, int $pageIndex = 8): PlacedImage
    {
        return new PlacedImage($pageIndex, 100, 100, $top, 200.0, $top + 75.0, 275.0, 893.0, 1263.0);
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
