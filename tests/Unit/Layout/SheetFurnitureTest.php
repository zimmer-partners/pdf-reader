<?php

declare(strict_types=1);

namespace PdfReader\Tests\Unit\Layout;

use PdfReader\Layout\FragmentRows;
use PdfReader\Layout\PageTurn;
use PdfReader\Layout\SheetFurniture;
use PdfReader\Layout\TextDirection;
use PdfReader\Layout\TextFragment;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The place of the upright text of a sheet on its turned page. Unless a test says otherwise, the sheet has 600 x 900 px,
 * so the page has 900 x 600 px, and an upright fragment is a number of 24 x 28 px that keeps a gap of 14 px.
 */
final class SheetFurnitureTest extends TestCase
{
    public function testMovesTheUpperHalfUpUntilItClearsTheTurnedText(): void
    {
        self::assertSame([1.0], self::placeAndReadTops([self::number(top: 20.0)], self::turnedText(43.0, 509.0)));
    }

    public function testKeepsTheDistanceToTheUpperEdgeWhereTheTurnedTextLeavesRoom(): void
    {
        self::assertSame([20.0], self::placeAndReadTops([self::number(top: 20.0)], self::turnedText(100.0, 509.0)));
    }

    public function testKeepsTheDistanceToTheLowerEdgeWhereTheTurnedTextLeavesRoom(): void
    {
        self::assertSame([550.0], self::placeAndReadTops([self::number(top: 850.0)], self::turnedText(43.0, 509.0)));
    }

    public function testMovesTheLowerHalfDownUntilItClearsTheTurnedText(): void
    {
        self::assertSame([564.0], self::placeAndReadTops([self::number(top: 850.0)], self::turnedText(43.0, 550.0)));
    }

    /**
     * @return iterable<string, array{float, float}>
     */
    public static function provideLeftEdges(): iterable
    {
        yield 'on the left' => [43.0, 82.5];
        yield 'on the right' => [533.0, 817.5];
    }

    #[DataProvider('provideLeftEdges')]
    public function testKeepsTheShareOfTheWidthOfTheMiddle(float $leftOnTheSheet, float $middleOnThePage): void
    {
        $placed = self::place([self::number(top: 20.0, left: $leftOnTheSheet)], self::turnedText(43.0, 509.0));

        self::assertCount(1, $placed);
        self::assertSame([$middleOnThePage - 12.0, $middleOnThePage + 12.0], [$placed[0]->left, $placed[0]->right]);
    }

    public function testKeepsTheGapBetweenFragmentsSideBySideOnANarrowerPage(): void
    {
        $placed = self::placeOnANarrowerPage([self::number(top: 20.0, left: 130.0), self::number(top: 24.0, left: 100.0)]);

        self::assertCount(2, $placed);
        self::assertEqualsWithDelta(112.0 / 900.0 * 600.0, ($placed[1]->left + $placed[1]->right) / 2, 0.001);
        self::assertEqualsWithDelta(6.0, $placed[0]->left - $placed[1]->right, 0.001);
    }

    public function testKeepsTheSharesOfTheWidthOfFragmentsSideBySideOnAWiderPage(): void
    {
        $placed = self::place([self::number(top: 20.0, left: 43.0), self::number(top: 20.0, left: 533.0)], []);

        self::assertSame([70.5, 805.5], self::leftEdgesOf($placed));
    }

    public function testKeepsNoMoreThanOneHeightOfTheFragmentBeforeBetweenFragmentsPushedApart(): void
    {
        $placed = self::placeOnANarrowerPage([self::number(top: 20.0, left: 100.0, height: 20.0), self::number(top: 24.0, left: 164.0, height: 12.0)]);

        self::assertCount(2, $placed);
        self::assertEqualsWithDelta(20.0, $placed[1]->left - $placed[0]->right, 0.001);
    }

    public function testKeepsFragmentsInTheOuterCornersOfAWideSheetOnThePage(): void
    {
        $placed = self::placeOnANarrowerPage([self::number(top: 20.0, left: 78.0), self::number(top: 20.0, left: 678.0)]);

        self::assertEqualsWithDelta([48.0, 448.0], self::leftEdgesOf($placed), 0.001);
    }

    public function testMovesARowThatEndsBeyondTheRightEdgeBackOntoThePage(): void
    {
        $placed = self::placeOnANarrowerPage([self::number(top: 20.0, left: 810.0), self::number(top: 20.0, left: 870.0)]);

        self::assertEqualsWithDelta([524.0, 576.0], self::leftEdgesOf($placed), 0.001);
    }

    public function testMovesOnlyTheFragmentsThatWouldLeaveThePage(): void
    {
        $placed = SheetFurniture::place(
            [self::number(top: 20.0, left: 10.0, width: 440.0), self::number(top: 20.0, left: 1200.0, width: 16.0)],
            new PageTurn(TextDirection::QuarterTurnLeft, 1262.0, 892.0),
            self::turnedText(100.0, 800.0),
        );

        self::assertEqualsWithDelta([0.0, 1208.0 / 1262.0 * 892.0 - 8.0], self::leftEdgesOf($placed), 0.001);
    }

    public function testLetsFragmentsGiveWayToOneThatIsMovedBackFromTheRightEdge(): void
    {
        $placed = self::placeOnANarrowerPage([
            self::number(top: 20.0, left: 10.0),
            self::number(top: 20.0, left: 520.0),
            self::number(top: 20.0, left: 560.0, width: 330.0),
        ]);

        self::assertEqualsWithDelta([2.667, 230.0, 270.0], self::leftEdgesOf($placed), 0.001);
    }

    public function testLetsFragmentsGiveWayToOneThatIsMovedToTheLeftEdge(): void
    {
        $placed = self::placeOnANarrowerPage([
            self::number(top: 20.0, left: 10.0, width: 330.0),
            self::number(top: 20.0, left: 356.0),
            self::number(top: 20.0, left: 800.0),
        ]);

        self::assertEqualsWithDelta([0.0, 346.0, 529.333], self::leftEdgesOf($placed), 0.001);
    }

    public function testPlacesARowThatJustFitsFromEdgeToEdge(): void
    {
        $placed = self::placeOnANarrowerPage([self::number(top: 20.0, left: 10.0, width: 300.0), self::number(top: 20.0, left: 500.0, width: 272.0)]);

        self::assertEqualsWithDelta([0.0, 328.0], self::leftEdgesOf($placed), 0.001);
    }

    public function testStartsARowWiderThanThePageAtTheLeftEdge(): void
    {
        $placed = self::placeOnANarrowerPage([self::number(top: 20.0, left: 50.0, width: 400.0), self::number(top: 20.0, left: 460.0, width: 400.0)]);

        self::assertEqualsWithDelta([0.0, 410.0], self::leftEdgesOf($placed), 0.001);
    }

    public function testDoesNotStartARowLeftOfThePage(): void
    {
        self::assertSame([0.0], self::leftEdgesOf(self::placeOnANarrowerPage([self::number(top: 20.0, left: 10.0, width: 300.0)])));
    }

    public function testTakesLinesBesideATallFragmentForOneRow(): void
    {
        $placed = self::placeOnANarrowerPage([
            self::number(top: 12.0, left: 130.0, height: 12.0),
            self::number(top: 40.0, left: 160.0, height: 12.0),
            self::number(top: 10.0, left: 100.0, height: 60.0),
        ]);

        self::assertEqualsWithDelta([92.667, 122.667, 62.667], self::leftEdgesOf($placed), 0.001);
    }

    public function testDoesNotPushAFragmentOfAnotherRow(): void
    {
        $placed = self::placeOnANarrowerPage([self::number(top: 20.0, left: 78.0), self::number(top: 48.0, left: 108.0)]);

        self::assertEqualsWithDelta([48.0, 68.0], self::leftEdgesOf($placed), 0.001);
    }

    public function testDoesNotWidenAnOverlapOfTheSheet(): void
    {
        $placed = self::place([self::number(top: 20.0, left: 100.0), self::number(top: 20.0, left: 120.0)], []);

        self::assertSame([156.0, 176.0], self::leftEdgesOf($placed));
    }

    public function testMovesEverythingThatAWideFragmentOverlapsWithIt(): void
    {
        $placed = self::place([
            self::number(top: 20.0, left: 100.0, width: 100.0),
            self::number(top: 20.0, left: 120.0),
            self::number(top: 20.0, left: 150.0),
        ], []);

        self::assertSame([175.0, 195.0, 225.0], self::leftEdgesOf($placed));
    }

    /**
     * A word in small capitals: a large first letter and, half a pixel behind it, the smaller rest.
     */
    public function testKeepsTheGapOfAWordInTwoFragments(): void
    {
        $word = [self::number(top: 20.0, left: 100.0, width: 8.0), self::number(top: 24.0, left: 108.5, height: 22.0, width: 40.0)];
        $nextWord = self::number(top: 20.0, left: 160.0);
        [$first, $rest, $next] = self::place([...$word, $nextWord], []);

        self::assertSame([152.0, 160.5], [$first->left, $rest->left]);
        self::assertSame(246.0, $next->left);

        [$first, $rest] = self::placeOnANarrowerPage($word);

        self::assertEqualsWithDelta(0.5, $rest->left - $first->right, 0.001);
    }

    public function testKeepsAWordTogetherWhoseFirstFragmentReachesOverALineAboveItsRest(): void
    {
        $placed = self::place([
            self::number(top: 20.0, left: 100.0, width: 10.0),
            self::number(top: 10.0, left: 102.0, height: 12.0, width: 2.0),
            self::number(top: 24.0, left: 111.0, height: 22.0, width: 40.0),
        ], []);

        self::assertSame([152.5, 154.5, 163.5], self::leftEdgesOf($placed));
    }

    /**
     * @return iterable<string, array{bool, bool}>
     */
    public static function provideSpacesBetweenTouchingFragments(): iterable
    {
        yield 'behind the first' => [true, false];
        yield 'before the second' => [false, true];
    }

    #[DataProvider('provideSpacesBetweenTouchingFragments')]
    public function testPlacesTouchingWordsWithASpaceBetweenThemApart(bool $hasSpaceAfterTheFirst, bool $hasSpaceBeforeTheSecond): void
    {
        $placed = self::place([
            new TextFragment('alpha', false, $hasSpaceAfterTheFirst, 20.0, 100.0, 108.0, 28.0, 17.0, false),
            new TextFragment('beta', $hasSpaceBeforeTheSecond, false, 20.0, 108.5, 148.5, 28.0, 17.0, false),
        ], []);

        self::assertSame([152.0, 172.75], self::leftEdgesOf($placed));
    }

    public function testMeasuresTheEndOfARowByTheFragmentThatReachesFurthest(): void
    {
        $placed = self::placeOnANarrowerPage([self::number(top: 20.0, left: 780.0, width: 100.0), self::number(top: 20.0, left: 790.0)]);

        self::assertEqualsWithDelta([500.0, 510.0], self::leftEdgesOf($placed), 0.001);
    }

    public function testMovesTheLinesOfAHalfTogetherAndKeepsTheOrderGiven(): void
    {
        $fragments = [
            self::number(top: 28.0, height: 12.0),
            self::number(top: 850.0),
            self::number(top: 10.0, height: 12.0),
        ];

        self::assertSame([25.0, 550.0, 7.0], self::placeAndReadTops($fragments, self::turnedText(43.0, 509.0)));
    }

    public function testMeasuresTheGapInHeightsOfTheFragmentNearestToTheTurnedText(): void
    {
        $upperHalf = [self::number(top: 14.0, height: 8.0), self::number(top: 24.0, height: 20.0)];
        $lowerHalf = [self::number(top: 850.0, height: 20.0), self::number(top: 875.0, height: 8.0)];

        self::assertSame([3.0, 13.0], self::placeAndReadTops($upperHalf, self::turnedText(43.0, 509.0)));
        self::assertSame([558.0, 583.0], self::placeAndReadTops($lowerHalf, self::turnedText(43.0, 548.0)));
    }

    public function testCountsAFragmentInTheMiddleOfTheSheetToTheLowerHalf(): void
    {
        $fragments = [self::number(top: 435.0), self::number(top: 436.0)];

        self::assertSame([435.0, 136.0], self::placeAndReadTops($fragments, []));
    }

    /**
     * @return iterable<string, array{float, float}>
     */
    public static function provideStartsOfTheTurnedText(): iterable
    {
        yield 'the full gap does not fit' => [41.0, 0.0];
        yield 'no gap is left' => [28.0, 0.0];
        yield 'the number does not fit' => [27.0, 414.0];
    }

    #[DataProvider('provideStartsOfTheTurnedText')]
    public function testShrinksTheGapBeforeTheUpperHalfLeavesItsSide(float $topOfText, float $expectedTop): void
    {
        self::assertSame([$expectedTop], self::placeAndReadTops([self::number(top: 20.0)], self::turnedText($topOfText, 400.0)));
    }

    /**
     * @return iterable<string, array{float, float}>
     */
    public static function provideEndsOfTheTurnedText(): iterable
    {
        yield 'the full gap does not fit' => [559.0, 572.0];
        yield 'no gap is left' => [572.0, 572.0];
        yield 'the number does not fit' => [573.0, 158.0];
    }

    #[DataProvider('provideEndsOfTheTurnedText')]
    public function testShrinksTheGapBeforeTheLowerHalfLeavesItsSide(float $bottomOfText, float $expectedTop): void
    {
        self::assertSame([$expectedTop], self::placeAndReadTops([self::number(top: 850.0)], self::turnedText(200.0, $bottomOfText)));
    }

    public function testDoesNotMoveAHalfTowardsTheTurnedTextToBringItOntoThePage(): void
    {
        self::assertSame([-2.0], self::placeAndReadTops([self::number(top: -2.0)], self::turnedText(27.0, 400.0)));
        self::assertSame([574.0], self::placeAndReadTops([self::number(top: 874.0)], self::turnedText(200.0, 573.0)));
    }

    public function testPutsTheUpperHalfBelowATurnedTextWithoutRoomAbove(): void
    {
        self::assertSame([414.0], self::placeAndReadTops([self::number(top: 20.0)], self::turnedText(20.0, 400.0)));
    }

    public function testPutsTheLowerHalfAboveATurnedTextWithoutRoomBelow(): void
    {
        self::assertSame([158.0], self::placeAndReadTops([self::number(top: 850.0)], self::turnedText(200.0, 595.0)));
    }

    public function testPutsTheUpperHalfBeyondTheLowerHalf(): void
    {
        $fragments = [self::number(top: 20.0), self::number(top: 700.0)];

        self::assertSame([442.0, 400.0], self::placeAndReadTops($fragments, self::turnedText(5.0, 300.0)));
    }

    public function testPutsTheLowerHalfBeyondTheUpperHalf(): void
    {
        $fragments = [self::number(top: 200.0), self::number(top: 850.0)];

        self::assertSame([200.0, 158.0], self::placeAndReadTops($fragments, self::turnedText(300.0, 595.0)));
    }

    public function testPutsTheUpperHalfBetweenTheTurnedTextAndTheLowerHalf(): void
    {
        $fragments = [self::number(top: 20.0), self::number(top: 850.0)];

        self::assertSame([414.0, 550.0], self::placeAndReadTops($fragments, self::turnedText(5.0, 400.0)));
    }

    public function testPutsTheLowerHalfBetweenTheUpperHalfAndTheTurnedText(): void
    {
        $fragments = [self::number(top: 20.0), self::number(top: 850.0)];

        self::assertSame([20.0, 158.0], self::placeAndReadTops($fragments, self::turnedText(200.0, 595.0)));
    }

    /**
     * @return iterable<string, array{float, float}>
     */
    public static function provideStartsOfTheLowerHalf(): iterable
    {
        yield 'it just fits' => [742.0, 414.0];
        yield 'one pixel is missing' => [741.0, 20.0];
    }

    #[DataProvider('provideStartsOfTheLowerHalf')]
    public function testUsesTheBandBesideTheOtherHalfOnlyWhereItFits(float $topOfLowerHalf, float $expectedTop): void
    {
        $fragments = [self::number(top: 20.0), self::number(top: $topOfLowerHalf), self::number(top: 850.0)];

        self::assertSame([$expectedTop, $topOfLowerHalf - 300.0, 550.0], self::placeAndReadTops($fragments, self::turnedText(5.0, 400.0)));
    }

    /**
     * @return iterable<string, array{float, float}>
     */
    public static function provideTurnedTextsWithRoom(): iterable
    {
        yield 'above and below' => [43.0, 509.0];
        yield 'above without the full gap' => [28.0, 509.0];
        yield 'between the text and the lower half' => [5.0, 400.0];
    }

    #[DataProvider('provideTurnedTextsWithRoom')]
    public function testJoinsNoRowOfTheTurnedText(float $topOfText, float $bottomOfText): void
    {
        $turnedLines = array_map(
            static fn(float $top): TextFragment => new TextFragment('alpha', false, false, $top, 100.0, 400.0, 12.0, 11.0, false),
            range($topOfText, $bottomOfText - 12.0, 13.0),
        );
        $furniture = self::place([self::number(top: 20.0), self::number(top: 850.0)], $turnedLines);
        $rowsOfFurniture = array_filter(
            FragmentRows::of([...$turnedLines, ...$furniture]),
            static fn(array $row): bool => array_any($row, static fn(TextFragment $fragment): bool => $fragment->text === '12'),
        );

        self::assertSame([1, 1], array_values(array_map(count(...), $rowsOfFurniture)));
    }

    public function testPutsNoUpperHalfOverALowerHalfThatFoundNoRoom(): void
    {
        $fragments = [self::number(top: 20.0, height: 10.0), self::number(top: 872.0)];

        self::assertSame([20.0, 572.0], self::placeAndReadTops($fragments, self::turnedText(5.0, 580.0)));
    }

    public function testPutsNoLowerHalfOverAnUpperHalfThatFoundNoRoom(): void
    {
        $fragments = [self::number(top: 0.0), self::number(top: 850.0, height: 8.0)];

        self::assertSame([0.0, 550.0], self::placeAndReadTops($fragments, self::turnedText(15.0, 595.0)));
    }

    public function testKeepsTheSheetDistancesWhereTheTurnedTextFillsThePage(): void
    {
        $fragments = [self::number(top: 20.0), self::number(top: 850.0)];

        self::assertSame([20.0, 550.0], self::placeAndReadTops($fragments, self::turnedText(0.0, 600.0)));
    }

    public function testKeepsAFragmentOverThePageEdgeThatIsClearOfTheTurnedText(): void
    {
        self::assertSame([-2.0], self::placeAndReadTops([self::number(top: -2.0)], self::turnedText(100.0, 400.0)));
    }

    public function testKeepsTheSheetDistancesWithoutTurnedText(): void
    {
        self::assertSame([20.0, 550.0], self::placeAndReadTops([self::number(top: 20.0), self::number(top: 850.0)], []));
    }

    public function testPlacesNothingWithoutUprightText(): void
    {
        self::assertSame([], self::place([], self::turnedText(43.0, 509.0)));
    }

    public function testKeepsTextStyleSizeAndFlags(): void
    {
        $fragment = new TextFragment('12', true, true, 20.0, 43.0, 67.0, 28.0, 17.0, true, true, true, true);
        $fragmentWithoutFlags = new TextFragment('alpha', false, false, 20.0, 43.0, 67.0, 28.0, 17.0, false);

        self::assertEquals([
            new TextFragment('12', true, true, 1.0, 70.5, 94.5, 28.0, 17.0, true, true, true, true),
            new TextFragment('alpha', false, false, 1.0, 70.5, 94.5, 28.0, 17.0, false),
        ], self::place([$fragment, $fragmentWithoutFlags], self::turnedText(43.0, 509.0)));
    }

    /**
     * @return iterable<string, array{float, float}>
     */
    public static function provideTurnedTextsThatLeaveNoRoom(): iterable
    {
        yield 'the upper half stays' => [20.0, 20.0];
        yield 'the lower half stays' => [850.0, 550.0];
    }

    #[DataProvider('provideTurnedTextsThatLeaveNoRoom')]
    public function testPutsSpacesAroundEveryWordThatStaysAmongTheTurnedText(float $topOnTheSheet, float $topOnThePage): void
    {
        $placed = self::place([
            self::number(top: $topOnTheSheet, left: 100.0, width: 8.0),
            self::number(top: $topOnTheSheet, left: 108.5, width: 40.0),
            self::number(top: $topOnTheSheet, left: 300.0),
        ], self::turnedText(0.0, 600.0));

        self::assertSame([$topOnThePage, $topOnThePage, $topOnThePage], array_map(static fn(TextFragment $fragment): float => $fragment->top, $placed));
        self::assertSame([[true, false], [false, true], [true, true]], self::spacesOf($placed));
    }

    public function testPutsNoSpacesAroundTextThatStaysOutsideTheTurnedText(): void
    {
        $fragments = [self::number(top: 5.0, height: 10.0), self::number(top: 420.0)];

        self::assertSame([[false, false], [true, true]], self::spacesOf(self::place($fragments, self::turnedText(40.0, 580.0))));
    }

    public function testPutsSpacesWhereATurnedTextStartsInsideAWord(): void
    {
        $word = [self::number(top: 20.0, left: 100.0, width: 80.0), self::number(top: 20.0, left: 180.5, width: 40.0)];
        $turnedFragments = [...self::turnedText(0.0, 600.0), new TextFragment('gamma', false, false, 28.0, 200.0, 230.0, 12.0, 11.0, false)];

        self::assertSame([[true, true], [true, true]], self::spacesOf(self::place($word, $turnedFragments)));
    }

    #[DataProvider('provideTurnedTextsWithRoom')]
    public function testPutsNoSpacesAroundTextThatFoundItsPlace(float $topOfText, float $bottomOfText): void
    {
        $placed = self::place([self::number(top: 20.0), self::number(top: 850.0)], self::turnedText($topOfText, $bottomOfText));

        self::assertSame([[false, false], [false, false]], self::spacesOf($placed));
    }

    /**
     * @param list<TextFragment> $fragments
     *
     * @return list<array{bool, bool}> whether a space stands before and behind each of them
     */
    private static function spacesOf(array $fragments): array
    {
        return array_map(static fn(TextFragment $fragment): array => [$fragment->spaceBefore, $fragment->spaceAfter], $fragments);
    }

    /**
     * @param list<TextFragment> $uprightFragments
     * @param list<TextFragment> $turnedFragments
     *
     * @return list<TextFragment>
     */
    private static function place(array $uprightFragments, array $turnedFragments): array
    {
        return SheetFurniture::place($uprightFragments, new PageTurn(TextDirection::QuarterTurnLeft, 600.0, 900.0), $turnedFragments);
    }

    /**
     * @param list<TextFragment> $uprightFragments
     * @param list<TextFragment> $turnedFragments
     *
     * @return list<float>
     */
    private static function placeAndReadTops(array $uprightFragments, array $turnedFragments): array
    {
        return array_map(static fn(TextFragment $fragment): float => $fragment->top, self::place($uprightFragments, $turnedFragments));
    }

    /**
     * @param list<TextFragment> $uprightFragments of a sheet of 900 x 600 px, whose page has 600 x 900 px
     *
     * @return list<TextFragment>
     */
    private static function placeOnANarrowerPage(array $uprightFragments): array
    {
        return SheetFurniture::place($uprightFragments, new PageTurn(TextDirection::QuarterTurnLeft, 900.0, 600.0), self::turnedText(100.0, 800.0));
    }

    /**
     * @param list<TextFragment> $fragments
     *
     * @return list<float>
     */
    private static function leftEdgesOf(array $fragments): array
    {
        return array_map(static fn(TextFragment $fragment): float => $fragment->left, $fragments);
    }

    private static function number(float $top, float $left = 43.0, float $height = 28.0, float $width = 24.0): TextFragment
    {
        return new TextFragment('12', false, false, $top, $left, $left + $width, $height, 17.0, false);
    }

    /**
     * The last line of the text comes first, so that no test rests on the order of the fragments.
     *
     * @return list<TextFragment>
     */
    private static function turnedText(float $top, float $bottom): array
    {
        return [
            new TextFragment('beta', false, false, $bottom - 12.0, 100.0, 400.0, 12.0, 11.0, false),
            new TextFragment('alpha', false, false, $top, 100.0, 400.0, 12.0, 11.0, false),
        ];
    }
}
