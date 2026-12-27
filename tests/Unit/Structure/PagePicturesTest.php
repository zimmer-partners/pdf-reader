<?php

declare(strict_types=1);

namespace PdfReader\Tests\Unit\Structure;

use PdfReader\Layout\PdfImage;
use PdfReader\Layout\PlacedImage;
use PdfReader\Structure\PagePictures;
use PdfReader\Structure\Picture;
use PHPUnit\Framework\TestCase;

final class PagePicturesTest extends TestCase
{
    private const SHEET_WIDTH = 918.0;
    private const SHEET_HEIGHT = 1188.0;

    public function testTwoImagesSixPointsApartAreOnePicture(): void
    {
        // 6 pt are 9 pixels; the photograph ends at 300.
        $photograph = $this->imageAt(100.0, 100.0, 300.0, 400.0);

        self::assertEquals(
            [$this->picture(100.0, 100.0, 509.0, 400.0)],
            $this->picturesOf([$photograph, $this->imageAt(309.0, 100.0, 509.0, 400.0)]),
        );
        self::assertEquals(
            [$this->picture(100.0, 100.0, 300.0, 400.0), $this->picture(309.1, 100.0, 509.1, 400.0)],
            $this->picturesOf([$photograph, $this->imageAt(309.1, 100.0, 509.1, 400.0)]),
        );
    }

    public function testAChainOfImagesIsOnePicture(): void
    {
        $row = [$this->imageAt(100.0, 100.0, 200.0, 200.0), $this->imageAt(100.0, 209.0, 200.0, 309.0), $this->imageAt(100.0, 318.0, 200.0, 418.0)];

        self::assertEquals([$this->picture(100.0, 100.0, 200.0, 418.0)], $this->picturesOf($row));
    }

    public function testAnImageThatTouchesTwoGroupsMakesThemOnePicture(): void
    {
        $left = $this->imageAt(100.0, 100.0, 200.0, 200.0);
        $right = $this->imageAt(100.0, 500.0, 200.0, 600.0);
        $below = $this->imageAt(205.0, 100.0, 300.0, 600.0);

        self::assertEquals([$this->picture(100.0, 100.0, 300.0, 600.0)], $this->picturesOf([$left, $right, $below]));
    }

    public function testAnImageInsideTheBoxOfAPictureThatTouchesNoneOfItsImagesIsApart(): void
    {
        // Two strips that form a corner; the third image lies in the empty part of the box around them.
        $upright = $this->imageAt(100.0, 100.0, 600.0, 150.0);
        $flat = $this->imageAt(550.0, 100.0, 600.0, 600.0);
        $inTheCorner = $this->imageAt(200.0, 300.0, 300.0, 400.0);

        self::assertEquals(
            [$this->picture(100.0, 100.0, 600.0, 600.0), $this->picture(200.0, 300.0, 300.0, 400.0)],
            $this->picturesOf([$upright, $flat, $inTheCorner]),
        );
    }

    public function testTheOrderInWhichTheDrawingPlacesTheImagesDoesNotMatter(): void
    {
        $top = $this->imageAt(100.0, 100.0, 300.0, 400.0);
        $farBelow = $this->imageAt(900.0, 100.0, 1000.0, 400.0);
        $touchesTheTop = $this->imageAt(309.0, 100.0, 509.0, 400.0);

        self::assertEquals(
            [$this->picture(100.0, 100.0, 509.0, 400.0), $this->picture(900.0, 100.0, 1000.0, 400.0)],
            $this->picturesOf([$top, $farBelow, $touchesTheTop]),
        );
    }

    public function testAnImageApartFromAPictureDoesNotEndIt(): void
    {
        // In both cases the image on the right starts below a part of the picture on the left and above its last image.
        $photograph = $this->imageAt(100.0, 100.0, 300.0, 400.0);
        $sixPointsBelow = $this->imageAt(309.0, 100.0, 509.0, 400.0);

        self::assertEquals(
            [$this->picture(100.0, 100.0, 509.0, 400.0), $this->picture(305.0, 700.0, 400.0, 800.0)],
            $this->picturesOf([$photograph, $this->imageAt(305.0, 700.0, 400.0, 800.0), $sixPointsBelow]),
            'less than 6 pt below the first image',
        );

        $upright = $this->imageAt(100.0, 100.0, 600.0, 150.0);
        $shortBesideIt = $this->imageAt(110.0, 150.0, 160.0, 300.0);
        $atItsFoot = $this->imageAt(500.0, 150.0, 600.0, 300.0);

        self::assertEquals(
            [$this->picture(100.0, 100.0, 600.0, 300.0), $this->picture(400.0, 700.0, 450.0, 800.0)],
            $this->picturesOf([$upright, $shortBesideIt, $this->imageAt(400.0, 700.0, 450.0, 800.0), $atItsFoot]),
            'far below one image of the picture, beside another',
        );
    }

    public function testGivesThePicturesFromTopToBottomThenLeftToRight(): void
    {
        $low = $this->imageAt(500.0, 100.0, 600.0, 200.0);
        $highOnTheRight = $this->imageAt(100.0, 500.0, 200.0, 600.0);
        $highOnTheLeft = $this->imageAt(100.0, 100.0, 200.0, 200.0);

        self::assertEquals(
            [$this->picture(100.0, 100.0, 200.0, 200.0), $this->picture(100.0, 500.0, 200.0, 600.0), $this->picture(500.0, 100.0, 600.0, 200.0)],
            $this->picturesOf([$low, $highOnTheRight, $highOnTheLeft]),
        );
    }

    public function testAnImageDrawnOverItselfIsOnePicture(): void
    {
        $photograph = $this->imageAt(100.0, 100.0, 300.0, 400.0);

        self::assertEquals([$this->picture(100.0, 100.0, 300.0, 400.0)], $this->picturesOf([$photograph, $photograph, $photograph]));
    }

    public function testARepeatedImageIsNoPicture(): void
    {
        $image = $this->imageAt(100.0, 100.0, 300.0, 400.0);
        $onTwoPages = [$this->entry(1, 7), $this->entry(2, 7)];
        $onThreePages = [...$onTwoPages, $this->entry(3, 7)];

        self::assertCount(0, PagePictures::of([$image], $onThreePages)->onPage(0), 'on three pages');
        self::assertCount(1, PagePictures::of([$image], $onTwoPages)->onPage(0), 'on two pages');
        self::assertCount(1, PagePictures::of([$image], [...$onThreePages, $this->entry(1, 8)])->onPage(0), 'another object of its size stands on one page');
        self::assertCount(1, PagePictures::of([$image], [$this->entry(1, 8), ...$onThreePages])->onPage(0), 'in the other order');
        self::assertCount(1, PagePictures::of([$image], [])->onPage(0), 'without an entry');
    }

    public function testOnlyTheEntriesOfItsPageAndItsSizeSayThatAnImageIsRepeated(): void
    {
        $image = $this->imageAt(100.0, 100.0, 300.0, 400.0);
        $onOtherPages = [$this->entry(2, 7), $this->entry(3, 7), $this->entry(4, 7)];
        $ofAnotherSize = [new PdfImage(1, 601, 400, 150, 150, 7), new PdfImage(2, 601, 400, 150, 150, 7), new PdfImage(3, 601, 400, 150, 150, 7)];

        self::assertCount(1, PagePictures::of([$image], $onOtherPages)->onPage(0), 'on other pages');
        self::assertCount(1, PagePictures::of([$image], $ofAnotherSize)->onPage(0), 'of another size');
    }

    public function testLooksOnlyAtTheImagesOfItsOwnPage(): void
    {
        $pictures = PagePictures::of([$this->imageAt(100.0, 100.0, 300.0, 400.0), $this->imageAt(300.0, 100.0, 500.0, 400.0, pageIndex: 1)], []);

        self::assertEquals([$this->picture(100.0, 100.0, 300.0, 400.0)], $pictures->onPage(0));
        self::assertEquals([$this->picture(300.0, 100.0, 500.0, 400.0, pageIndex: 1)], $pictures->onPage(1));
        self::assertSame([], $pictures->onPage(2));
    }

    public function testKnowsTheSizesThatTheDrawingOfAPagePlaces(): void
    {
        $pictures = PagePictures::of([$this->imageAt(100.0, 100.0, 300.0, 400.0)], []);

        self::assertTrue($pictures->placesTheSize(0, 600, 400));
        self::assertFalse($pictures->placesTheSize(0, 601, 400), 'another width');
        self::assertFalse($pictures->placesTheSize(0, 600, 401), 'another height');
        self::assertFalse($pictures->placesTheSize(1, 600, 400), 'another page');
    }

    public function testARepeatedImageIsPlacedToo(): void
    {
        $pictures = PagePictures::of([$this->imageAt(100.0, 100.0, 300.0, 400.0)], [$this->entry(1, 7), $this->entry(2, 7), $this->entry(3, 7)]);

        self::assertSame([], $pictures->onPage(0));
        self::assertTrue($pictures->placesTheSize(0, 600, 400));
    }

    public function testJoinsAPageOfTwoThousandImages(): void
    {
        $grid = [];
        for ($i = 0; $i < 2000; ++$i) {
            $top = 30.0 * intdiv($i, 50);
            $left = 30.0 * ($i % 50);
            $grid[] = $this->imageAt($top, $left, $top + 20.0, $left + 20.0);
        }

        self::assertCount(2000, $this->picturesOf($grid));
    }

    /**
     * @param list<PlacedImage> $placedImages of the first page
     *
     * @return list<Picture>
     */
    private function picturesOf(array $placedImages): array
    {
        return PagePictures::of($placedImages, [])->onPage(0);
    }

    private function imageAt(float $top, float $left, float $bottom, float $right, int $pageIndex = 0): PlacedImage
    {
        return new PlacedImage($pageIndex, 600, 400, $top, $left, $bottom, $right, self::SHEET_WIDTH, self::SHEET_HEIGHT);
    }

    private function picture(float $top, float $left, float $bottom, float $right, int $pageIndex = 0): Picture
    {
        return new Picture($pageIndex, $top, $left, $bottom, $right, self::SHEET_WIDTH, self::SHEET_HEIGHT);
    }

    /**
     * An entry of the list with the size of the images of these tests.
     */
    private function entry(int $page, int $objectId): PdfImage
    {
        return new PdfImage($page, 600, 400, 150, 150, $objectId);
    }
}
