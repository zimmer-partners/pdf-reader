<?php

declare(strict_types=1);

namespace PdfReader\Tests\Unit\Layout;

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

    public function testKeepsTwoNumbersSideBySideInOrderOnANarrowerPage(): void
    {
        $placed = SheetFurniture::place(
            [self::number(top: 20.0, left: 100.0), self::number(top: 20.0, left: 130.0)],
            new PageTurn(TextDirection::QuarterTurnLeft, 900.0, 600.0),
            self::turnedText(100.0, 800.0),
        );

        self::assertCount(2, $placed);
        self::assertEqualsWithDelta([62.667, 82.667], [$placed[0]->left, $placed[1]->left], 0.001);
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

    public function testPutsTheUpperHalfBelowATurnedTextWithoutRoomAbove(): void
    {
        self::assertSame([414.0], self::placeAndReadTops([self::number(top: 20.0)], self::turnedText(5.0, 400.0)));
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

    public function testKeepsTheSheetDistanceWhereTheOtherHalfTakesTheRoom(): void
    {
        $fragments = [self::number(top: 20.0), self::number(top: 850.0)];

        self::assertSame([20.0, 550.0], self::placeAndReadTops($fragments, self::turnedText(5.0, 400.0)));
    }

    public function testPutsNoHalfOverAnotherOneThatFoundNoRoom(): void
    {
        $fragments = [self::number(top: 20.0, height: 10.0), self::number(top: 872.0)];

        self::assertSame([20.0, 572.0], self::placeAndReadTops($fragments, self::turnedText(5.0, 560.0)));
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

    private static function number(float $top, float $left = 43.0, float $height = 28.0): TextFragment
    {
        return new TextFragment('12', false, false, $top, $left, $left + 24.0, $height, 17.0, false);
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
