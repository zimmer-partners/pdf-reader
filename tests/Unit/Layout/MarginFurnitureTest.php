<?php

declare(strict_types=1);

namespace PdfReader\Tests\Unit\Layout;

use PdfReader\Completeness\RemovalReason;
use PdfReader\Layout\MarginFurniture;
use PdfReader\Layout\PageFragments;
use PdfReader\Layout\PopplerXmlLayoutReader;
use PdfReader\Layout\TextFragment;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Which rotated texts of the margin are furniture of the page. The pages are made up, 900 pixels wide and 1200 high, so
 * the outer tenth ends at 90 and starts at 810.
 */
final class MarginFurnitureTest extends TestCase
{
    private const float PAGE_WIDTH = 900.0;
    private const float PAGE_HEIGHT = 1200.0;

    public function testNamesATextAtTheSamePlaceOnThreePages(): void
    {
        $tab = self::fragment('BKB', left: 884.0);

        self::assertFurniture([[0], [], [0], [0]], [self::page($tab), self::page(), self::page($tab), self::page($tab)]);
    }

    public function testNamesNoTextAtTheSamePlaceOnTwoPagesOfFive(): void
    {
        $label = self::fragment('National', left: 40.0);

        self::assertFurniture([[], [], [], [], []], [self::page($label), self::page($label), self::page(), self::page(), self::page()]);
    }

    public function testCountsATextDrawnTwiceOnAPageOnce(): void
    {
        $label = self::fragment('National', left: 40.0);

        self::assertFurniture([[], [], []], [self::page($label, $label), self::page($label, $label), self::page()]);
    }

    public function testNamesATextAtTheSamePlaceOnBothPagesOfADocumentOfTwo(): void
    {
        $lineOfThePrinter = self::fragment('VerDate Sep 11 2014', left: 20.0);

        self::assertFurniture([[0], [0]], [self::page($lineOfThePrinter), self::page($lineOfThePrinter)]);
    }

    public function testNamesNoTextOnOnlyOneOfTwoPages(): void
    {
        self::assertFurniture([[], []], [self::page(self::fragment('National', left: 40.0)), self::page()]);
    }

    public function testNamesNoTextOfADocumentOfOnePage(): void
    {
        $label = self::fragment('National', left: 40.0);

        self::assertFurniture([[]], [self::page($label, $label)]);
    }

    /**
     * @return iterable<string, array{TextFragment}>
     */
    public static function provideTheTextOfFurnitureAtAnotherPlace(): iterable
    {
        yield 'a few pixels off its place' => [self::fragment('BKB', left: 878.0)];
        yield 'at another height, in another size' => [self::fragment('BKB', left: 850.0, top: 700.0, fontSize: 14.0)];
        yield 'in the other margin' => [self::fragment('BKB', left: 20.0)];
    }

    #[DataProvider('provideTheTextOfFurnitureAtAnotherPlace')]
    public function testNamesTheTextOfFurnitureAnywhereInTheMargin(TextFragment $tabOffItsPlace): void
    {
        $tab = self::fragment('BKB', left: 884.0);

        self::assertFurniture([[0], [0], [0], [0]], [self::page($tab), self::page($tab), self::page($tab), self::page($tabOffItsPlace)]);
    }

    public function testNamesATextOnTheBaseLineOfFurnitureInItsSizeAndWeight(): void
    {
        $tabOfOnePage = self::fragment('2', left: 884.0, top: 500.0, fontSize: 10.0, isBold: true);

        self::assertFurniture([[0], [0], [0], [0]], [...self::pagesOfTheTabOfChapterOne(), self::page($tabOfOnePage)]);
    }

    /**
     * @return iterable<string, array{TextFragment}>
     */
    public static function provideTextsBesideTheBaseLineOrInAnotherFont(): iterable
    {
        yield 'another size' => [self::fragment('2', left: 884.0, top: 500.0, fontSize: 11.0, isBold: true)];
        yield 'another weight' => [self::fragment('2', left: 884.0, top: 500.0, fontSize: 10.0)];
        yield 'another left' => [self::fragment('2', left: 883.0, top: 500.0, fontSize: 10.0, isBold: true)];
    }

    #[DataProvider('provideTextsBesideTheBaseLineOrInAnotherFont')]
    public function testNamesNoTextBesideTheBaseLineOfFurnitureOrInAnotherFont(TextFragment $label): void
    {
        self::assertFurniture([[0], [0], [0], []], [...self::pagesOfTheTabOfChapterOne(), self::page($label)]);
    }

    public function testTakesTheTextOfFurnitureOffItsPlaceForNoNewBaseLine(): void
    {
        $tabOffItsPlace = self::fragment('1', left: 850.0, fontSize: 10.0, isBold: true);
        $labelBesideIt = self::fragment('National', left: 850.0, top: 700.0, fontSize: 10.0, isBold: true);

        self::assertFurniture([[0], [0], [0], [0]], [...self::pagesOfTheTabOfChapterOne(), self::page($tabOffItsPlace, $labelBesideIt)]);
    }

    public function testTakesATextOnTheBaseLineOfFurnitureForNoNewText(): void
    {
        $tabOfOnePage = self::fragment('National', left: 884.0, top: 500.0, fontSize: 10.0, isBold: true);
        $sameTextElsewhere = self::fragment('National', left: 40.0);

        self::assertFurniture([[0], [0], [0], [0]], [...self::pagesOfTheTabOfChapterOne(), self::page($tabOfOnePage, $sameTextElsewhere)]);
    }

    public function testNamesNumbersThatRiseFromPageToPageAsPageNumbers(): void
    {
        $furniture = MarginFurniture::find([
            self::page(self::fragment('5', left: 14.0)),
            self::page(self::fragment('6', left: 20.0, top: 310.0)),
            self::page(self::fragment('7', left: 14.0)),
        ]);

        self::assertSame([0 => RemovalReason::PageNumber], $furniture->reasonsOfPage(0));
        self::assertSame([0 => RemovalReason::PageNumber], $furniture->reasonsOfPage(1));
        self::assertSame([0 => RemovalReason::PageNumber], $furniture->reasonsOfPage(2));
    }

    /**
     * @return iterable<string, array{list<string|null>}>
     */
    public static function provideTextsThatAreNoRunOfNumbers(): iterable
    {
        yield 'a lone number' => [[null, '6', null, null]];
        yield 'two pages only' => [['5', '6', null, null]];
        yield 'rising by two' => [['5', '7', '9', '11']];
        yield 'falling' => [['7', '6', '5', '4']];
        yield 'a page without a number between' => [['5', '6', null, '8', '9']];
        yield 'with a letter behind' => [['5a', '6a', '7a']];
        yield 'with a sign between' => [['5.1', '6.1', '7.1']];
    }

    /**
     * @param list<string|null> $textOfPages
     */
    #[DataProvider('provideTextsThatAreNoRunOfNumbers')]
    public function testNamesNoTextsThatAreNoRunOfNumbers(array $textOfPages): void
    {
        $pages = array_map(
            static fn(?string $text): PageFragments => $text === null ? self::page() : self::page(self::fragment($text, left: 14.0)),
            $textOfPages,
        );

        self::assertFurniture(array_fill(0, count($pages), []), $pages);
    }

    public function testNamesOnlyTheRunAmongTheNumbersOfItsPages(): void
    {
        self::assertFurniture([[0], [0], [1], [], []], [
            self::page(self::fragment('5', left: 14.0)),
            self::page(self::fragment('6', left: 20.0), self::fragment('40', left: 850.0)),
            self::page(self::fragment('90', left: 850.0), self::fragment('7', left: 14.0)),
            self::page(),
            self::page(self::fragment('9', left: 14.0)),
        ]);
    }

    public function testCountsATextThatOnlyStartsWithTheNumberForNoPageOfARun(): void
    {
        self::assertFurniture([[], [], []], [
            self::page(self::fragment('5', left: 14.0)),
            self::page(self::fragment('6a', left: 14.0)),
            self::page(self::fragment('7', left: 14.0)),
        ]);
    }

    public function testNamesNoTextThatOnlyStartsWithTheNumberBesideARun(): void
    {
        self::assertFurniture([[0], [0], [0]], [
            self::page(self::fragment('5', left: 14.0)),
            self::page(self::fragment('6', left: 14.0), self::fragment('6a', left: 850.0)),
            self::page(self::fragment('7', left: 14.0)),
        ]);
    }

    public function testKeepsANumberThatIsATabAsMarginFurniture(): void
    {
        $tab = self::fragment('6', left: 884.0);
        $furniture = MarginFurniture::find([
            self::page($tab, self::fragment('5', left: 14.0)),
            self::page($tab),
            self::page($tab, self::fragment('7', left: 14.0)),
        ]);

        self::assertSame([0 => RemovalReason::MarginFurniture, 1 => RemovalReason::PageNumber], $furniture->reasonsOfPage(0));
        self::assertSame([0 => RemovalReason::MarginFurniture], $furniture->reasonsOfPage(1));
        self::assertSame([0 => RemovalReason::MarginFurniture, 1 => RemovalReason::PageNumber], $furniture->reasonsOfPage(2));
    }

    /**
     * Each of these stands on every page, so it would be furniture by the first rule.
     *
     * @return iterable<string, array{TextFragment}>
     */
    public static function provideRepeatedTextsThatCannotBeFurniture(): iterable
    {
        yield 'in the middle of the page' => [self::fragment('BKB', left: 400.0)];
        yield 'over the start of the right margin' => [self::fragment('GITHUB-SQUARE', left: 805.0, width: 9.0)];
        yield 'over the end of the left margin' => [self::fragment('GITHUB-SQUARE', left: 85.0, width: 9.0)];
        yield 'wide enough for its letters' => [self::fragment('BKB', left: 850.0, width: 30.0)];
        yield 'unreadably small' => [self::fragment('BKB', left: 884.0, height: PopplerXmlLayoutReader::MAX_UNREADABLE_HEIGHT)];
        yield 'outside the page' => [self::fragment('BKB', left: 901.0)];
    }

    #[DataProvider('provideRepeatedTextsThatCannotBeFurniture')]
    public function testNamesNoRepeatedTextThatCannotBeFurniture(TextFragment $fragment): void
    {
        self::assertFurniture([[], [], []], [self::page($fragment), self::page($fragment), self::page($fragment)]);
    }

    public function testNamesNothingInTheMiddleOfThePageByTheOtherRules(): void
    {
        $tab = self::fragment('BKB', left: 884.0);

        self::assertFurniture([[0], [0], [0]], [
            self::page($tab, self::fragment('BKB', left: 400.0), self::fragment('5', left: 400.0)),
            self::page($tab, self::fragment('6', left: 400.0)),
            self::page($tab, self::fragment('7', left: 400.0)),
        ]);
    }

    /**
     * The base line of furniture lies in the middle of a page twice as wide.
     */
    public function testNamesNoTextOnTheBaseLineOfFurnitureInTheMiddleOfAWiderPage(): void
    {
        $label = self::fragment('National', left: 884.0);
        $tab = self::fragment('BKB', left: 884.0);
        $widerPage = new PageFragments(2 * self::PAGE_WIDTH, self::PAGE_HEIGHT, [$label]);

        self::assertFurniture([[0], [0], [0], []], [self::page($tab), self::page($tab), self::page($tab), $widerPage]);
    }

    /**
     * The shape of 25.0711.01, pages 17 to 20: section labels in the margin that a reader misses.
     */
    public function testNamesNoSectionLabelsThatStandAtOnePlaceOnTwoPagesOfTwenty(): void
    {
        $overview = self::fragment('Überblick', left: 60.0, top: 200.0);
        $national = self::fragment('National', left: 60.0, top: 600.0);
        $emptyPages = array_fill(0, 16, self::page());

        self::assertFurniture(array_fill(0, 20, []), [
            ...$emptyPages,
            self::page($overview),
            self::page($overview, $national),
            self::page($national),
            self::page(),
        ]);
    }

    public function testCountsTheFragmentsOfThePageWithTheUprightOnes(): void
    {
        $upright = self::fragment('Kosten', left: 400.0, width: 50.0);
        $tab = self::fragment('BKB', left: 884.0);

        self::assertFurniture([[1], [0], [2]], [self::page($upright, $tab), self::page($tab), self::page($upright, $upright, $tab)]);
    }

    /**
     * @param list<list<int>>     $expectedIndexesOfPages the indexes of the fragments named on each page
     * @param list<PageFragments> $pages
     */
    private static function assertFurniture(array $expectedIndexesOfPages, array $pages): void
    {
        $furniture = MarginFurniture::find($pages);

        self::assertSame($expectedIndexesOfPages, array_map(
            static fn(int $pageIndex): array => array_keys($furniture->reasonsOfPage($pageIndex)),
            array_keys($pages),
        ));
    }

    /**
     * @return list<PageFragments>
     */
    private static function pagesOfTheTabOfChapterOne(): array
    {
        $tab = self::fragment('1', left: 884.0, fontSize: 10.0, isBold: true);

        return [self::page($tab), self::page($tab), self::page($tab)];
    }

    private static function page(TextFragment ...$fragments): PageFragments
    {
        return new PageFragments(self::PAGE_WIDTH, self::PAGE_HEIGHT, array_values($fragments));
    }

    private static function fragment(
        string $text,
        float $left,
        float $width = 0.0,
        float $top = 300.0,
        float $height = 20.0,
        float $fontSize = 12.0,
        bool $isBold = false,
    ): TextFragment {
        return new TextFragment($text, false, false, $top, $left, $left + $width, $height, $fontSize, $isBold);
    }
}
