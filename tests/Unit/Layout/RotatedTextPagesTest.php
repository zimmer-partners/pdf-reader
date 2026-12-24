<?php

declare(strict_types=1);

namespace PdfReader\Tests\Unit\Layout;

use PdfReader\Layout\MarginFurniture;
use PdfReader\Layout\PageFragments;
use PdfReader\Layout\PopplerXmlLayoutReader;
use PdfReader\Layout\RotatedTextPages;
use PdfReader\Layout\TextFragment;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Which pages have to be asked for their word boxes. The pages are made up, 900 pixels wide and 1200 high, so the outer
 * tenth ends at 90 and starts at 810.
 */
final class RotatedTextPagesTest extends TestCase
{
    private const float PAGE_WIDTH = 900.0;
    private const float PAGE_HEIGHT = 1200.0;

    public function testNamesThePagesWithAFragmentWithoutAWidthInAscendingOrder(): void
    {
        $upright = self::fragment('Kosten', left: 400.0, width: 50.0);
        $rotated = self::fragment('Termine', left: 400.0);

        self::assertSame([1, 3], RotatedTextPages::find([
            self::page($upright),
            self::page($upright, $rotated),
            self::page(),
            self::page($rotated, $upright),
        ]));
    }

    public function testNamesAPageWithAWidthFarTooNarrowForTheLetters(): void
    {
        self::assertSame([0], RotatedTextPages::find([self::page(self::fragment('GITHUB-SQUARE', left: 400.0, width: 9.0))]));
    }

    /**
     * @return iterable<string, array{TextFragment}>
     */
    public static function provideFragmentsThatNeedNoWordBoxes(): iterable
    {
        yield 'a width that fits the letters' => [self::fragment('I.I.', left: 400.0, width: 11.0)];
        yield 'unreadably small' => [self::fragment('x', left: 400.0, height: PopplerXmlLayoutReader::MAX_UNREADABLE_HEIGHT)];
        yield 'left of the page' => [self::fragment('Termine', left: -1.0)];
        yield 'right of the page' => [self::fragment('Termine', left: 901.0)];
        yield 'above the page' => [self::fragment('Termine', left: 400.0, top: -20.0)];
        yield 'below the page' => [self::fragment('Termine', left: 400.0, top: 1200.0)];
    }

    #[DataProvider('provideFragmentsThatNeedNoWordBoxes')]
    public function testNamesNoPageForAFragmentThatNeedsNoWordBoxes(TextFragment $fragment): void
    {
        self::assertSame([], RotatedTextPages::find([self::page($fragment)]));
    }

    /**
     * @return iterable<string, array{TextFragment}>
     */
    public static function provideFragmentsAtTheEdgesOfThePage(): iterable
    {
        yield 'left edge' => [self::fragment('Termine', left: 0.0)];
        yield 'right edge' => [self::fragment('Termine', left: 900.0)];
        yield 'over the left edge' => [self::fragment('GITHUB-SQUARE', left: -4.0, width: 9.0)];
        yield 'over the right edge' => [self::fragment('GITHUB-SQUARE', left: 895.0, width: 9.0)];
        yield 'upper edge' => [self::fragment('Termine', left: 400.0, top: -19.0)];
        yield 'lower edge' => [self::fragment('Termine', left: 400.0, top: 1199.0)];
        yield 'just high enough to be read' => [self::fragment('x', left: 400.0, height: PopplerXmlLayoutReader::MAX_UNREADABLE_HEIGHT + 1.0)];
    }

    #[DataProvider('provideFragmentsAtTheEdgesOfThePage')]
    public function testNamesThePageOfAFragmentJustInsideTheBounds(TextFragment $fragment): void
    {
        self::assertSame([0], RotatedTextPages::find([self::page($fragment)]));
    }

    public function testNamesThePageOfAFragmentWithANegativeWidth(): void
    {
        self::assertSame([0], RotatedTextPages::find([self::page(self::fragment('Termine', left: 400.0, width: -18.0))]));
    }

    public function testKeepsEveryFragmentOfAPageWithoutAHeight(): void
    {
        self::assertSame([0], RotatedTextPages::find([new PageFragments(self::PAGE_WIDTH, 0.0, [self::fragment('Termine', left: 400.0)])]));
    }

    public function testKeepsEveryFragmentOfAPageWithoutASize(): void
    {
        $page = new PageFragments(0.0, 0.0, [self::fragment('Termine', left: 850.0)]);

        self::assertSame([0, 1, 2], RotatedTextPages::find([$page, $page, $page]));
    }

    /**
     * @return iterable<string, array{TextFragment}>
     */
    public static function provideFurnitureOfTheMargin(): iterable
    {
        yield 'at the right edge' => [self::fragment('BKB', left: 810.0)];
        yield 'at the left edge' => [self::fragment('BKB', left: 90.0)];
        yield 'far too narrow at the right edge' => [self::fragment('GITHUB-SQUARE', left: 810.0, width: 9.0)];
        yield 'far too narrow at the left edge' => [self::fragment('GITHUB-SQUARE', left: 81.0, width: 9.0)];
    }

    #[DataProvider('provideFurnitureOfTheMargin')]
    public function testNamesNoPageForFurnitureOfTheMarginOnThreePages(TextFragment $furniture): void
    {
        self::assertSame([], RotatedTextPages::find([self::page($furniture), self::page(), self::page($furniture), self::page($furniture)]));
    }

    #[DataProvider('provideFurnitureOfTheMargin')]
    public function testNamesBothPagesOfAMarginTextOnTwoPagesOfThree(TextFragment $marginText): void
    {
        self::assertSame([0, 1], RotatedTextPages::find([self::page($marginText), self::page($marginText), self::page()]));
    }

    #[DataProvider('provideFurnitureOfTheMargin')]
    public function testNamesNoPageForFurnitureOnBothPagesOfADocumentOfTwo(TextFragment $furniture): void
    {
        self::assertSame([], RotatedTextPages::find([self::page($furniture), self::page($furniture)]));
    }

    public function testCountsAMarginTextDrawnTwiceOnAPageOnce(): void
    {
        $tab = self::fragment('BKB', left: 850.0);

        self::assertSame([0, 1], RotatedTextPages::find([self::page($tab, $tab), self::page($tab, $tab), self::page()]));
    }

    /**
     * @return iterable<string, array{TextFragment}>
     */
    public static function provideFurnitureOfOnePage(): iterable
    {
        yield 'the text of a tab off its place' => [self::fragment('BKB', left: 844.0)];
        yield 'another text on the base line of the tabs' => [self::fragment('BVD', left: 850.0, top: 700.0)];
    }

    #[DataProvider('provideFurnitureOfOnePage')]
    public function testNamesNoPageForFurnitureKnownFromOtherPages(TextFragment $furniture): void
    {
        $tab = self::fragment('BKB', left: 850.0);

        self::assertSame([], RotatedTextPages::find([self::page($tab), self::page($tab), self::page($tab), self::page($furniture)]));
    }

    public function testNamesNoPageForPageNumbersOfTheMargin(): void
    {
        self::assertSame([], RotatedTextPages::find([
            self::page(self::fragment('5', left: 14.0)),
            self::page(self::fragment('6', left: 20.0)),
            self::page(self::fragment('7', left: 14.0)),
        ]));
    }

    public function testTakesTheFurnitureThatIsKnownAlready(): void
    {
        $tab = self::page(self::fragment('BKB', left: 850.0));
        $furniture = MarginFurniture::find([$tab, $tab, $tab]);

        self::assertSame([], RotatedTextPages::find([$tab], $furniture));
    }

    /**
     * @return iterable<string, array{TextFragment}>
     */
    public static function provideTextThatReachesOutOfTheMargin(): iterable
    {
        yield 'in the middle' => [self::fragment('Termine', left: 400.0)];
        yield 'just left of the right margin' => [self::fragment('Termine', left: 809.0)];
        yield 'just right of the left margin' => [self::fragment('Termine', left: 91.0)];
        yield 'over the start of the right margin' => [self::fragment('GITHUB-SQUARE', left: 805.0, width: 9.0)];
        yield 'over the end of the left margin' => [self::fragment('GITHUB-SQUARE', left: 85.0, width: 9.0)];
    }

    #[DataProvider('provideTextThatReachesOutOfTheMargin')]
    public function testNamesThePagesOfARepeatedTextOutsideTheMargin(TextFragment $label): void
    {
        self::assertSame([0, 1, 2], RotatedTextPages::find([self::page($label), self::page($label), self::page($label)]));
    }

    /**
     * @return iterable<string, array{TextFragment}>
     */
    public static function provideOtherTextsOfTheMargin(): iterable
    {
        yield 'another text' => [self::fragment('BVD', left: 850.0)];
        yield 'another left' => [self::fragment('BKB', left: 851.0)];
        yield 'another top' => [self::fragment('BKB', left: 850.0, top: 301.0)];
    }

    #[DataProvider('provideOtherTextsOfTheMargin')]
    public function testTakesOnlyTheSameTextAtTheSamePlaceForARepetition(TextFragment $other): void
    {
        $tab = self::fragment('BKB', left: 850.0);

        self::assertSame([0, 1, 2], RotatedTextPages::find([self::page($tab), self::page($tab), self::page($other)]));
    }

    public function testNamesAPageWithFurnitureAndAnotherRotatedText(): void
    {
        $tab = self::fragment('BKB', left: 850.0);

        self::assertSame([1], RotatedTextPages::find([
            self::page($tab),
            self::page($tab, self::fragment('Termine', left: 400.0)),
            self::page($tab),
        ]));
    }

    public function testMeasuresTheMarginOnEachPageByItself(): void
    {
        $tab = self::fragment('BKB', left: 850.0);
        $pageTwiceAsWide = new PageFragments(2 * self::PAGE_WIDTH, self::PAGE_HEIGHT, [$tab]);

        self::assertSame([3], RotatedTextPages::find([self::page($tab), self::page($tab), self::page($tab), $pageTwiceAsWide]));
        self::assertSame([0, 1, 2], RotatedTextPages::find([self::page($tab), self::page($tab), $pageTwiceAsWide]));
    }

    private static function page(TextFragment ...$fragments): PageFragments
    {
        return new PageFragments(self::PAGE_WIDTH, self::PAGE_HEIGHT, array_values($fragments));
    }

    private static function fragment(string $text, float $left, float $width = 0.0, float $top = 300.0, float $height = 20.0): TextFragment
    {
        return new TextFragment($text, false, false, $top, $left, $left + $width, $height, 12.0, false);
    }
}
