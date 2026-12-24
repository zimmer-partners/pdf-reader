<?php

declare(strict_types=1);

namespace PdfReader\Tests\Unit\Structure;

use PdfReader\Layout\RotatedWord;
use PdfReader\Layout\TextDirection;
use PdfReader\Structure\LineJoiner;
use PdfReader\Structure\RotatedLabel;
use PdfReader\Structure\RotatedLabelFinder;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Made-up pages. The words have no style: the finder needs none.
 */
final class RotatedLabelFinderTest extends TestCase
{
    private const LEFT = TextDirection::QuarterTurnLeft;
    private const RIGHT = TextDirection::QuarterTurnRight;

    public function testMakesOneLabelOfOneLineWithTheBoxAroundItsWords(): void
    {
        $labels = self::find([
            self::word('Annual', 0, left: 41.0, top: 260.0, right: 51.0, bottom: 300.0),
            self::word('report', 0, left: 40.0, top: 215.0, right: 50.0, bottom: 255.0),
        ]);

        self::assertEquals([new RotatedLabel(3, 'Annual report', 40.0, 215.0, 51.0, 300.0, self::LEFT, 11.0, ['Annual report'])], $labels);
    }

    public function testFindsNoLabelOnAPageWithoutRotatedWords(): void
    {
        self::assertSame([], self::find([]));
    }

    public function testReadsTouchingLinesTurnedLeftFromLeftToRight(): void
    {
        $labels = self::find([
            self::word('second line', 0, left: 52.0, top: 200.0, right: 62.0, bottom: 290.0),
            self::word('First and', 1, left: 40.0, top: 210.0, right: 50.0, bottom: 300.0),
        ]);

        self::assertEquals(
            [new RotatedLabel(3, 'First and second line', 40.0, 200.0, 62.0, 300.0, self::LEFT, 10.0, ['First and', 'second line'])],
            $labels,
        );
    }

    public function testReadsTouchingLinesTurnedRightFromRightToLeft(): void
    {
        $labels = self::find([
            self::word('second line', 0, left: 40.0, top: 200.0, right: 50.0, bottom: 290.0, direction: self::RIGHT),
            self::word('First and', 1, left: 52.0, top: 210.0, right: 62.0, bottom: 300.0, direction: self::RIGHT),
        ]);

        self::assertEquals(
            [new RotatedLabel(3, 'First and second line', 40.0, 200.0, 62.0, 300.0, self::RIGHT, 10.0, ['First and', 'second line'])],
            $labels,
        );
    }

    public function testKeepsLinesThreeLetterHeightsApartAsTwoLabels(): void
    {
        self::assertSame(['Source', 'Photo'], self::textsOf(self::find([
            self::word('Source', 0, left: 40.0, right: 50.0),
            self::word('Photo', 1, left: 80.0, right: 90.0),
        ])));
    }

    public function testJoinsLinesUpToOneLetterHeightApart(): void
    {
        $first = self::word('one', 0, left: 40.0, right: 50.0);

        self::assertSame(['one two'], self::textsOf(self::find([$first, self::word('two', 1, left: 60.0, right: 70.0)])));
        self::assertSame(['one', 'two'], self::textsOf(self::find([$first, self::word('two', 1, left: 60.5, right: 70.5)])));
    }

    public function testMeasuresTheGapInTheHeightOfTheSmallerLetters(): void
    {
        // 15 pixels apart: less than the height of the large letters, more than that of the small ones.
        self::assertSame(['Heading', 'note'], self::textsOf(self::find([
            self::word('Heading', 0, left: 40.0, right: 70.0),
            self::word('note', 1, left: 85.0, right: 95.0),
        ])));
    }

    public function testKeepsLinesOfOppositeDirectionsApart(): void
    {
        self::assertSame(['up', 'down'], self::textsOf(self::find([
            self::word('up', 0, left: 40.0, right: 50.0),
            self::word('down', 1, left: 52.0, right: 62.0, direction: self::RIGHT),
        ])));
    }

    public function testKeepsLinesOnTheSameBaseLineApart(): void
    {
        // The second pair ends where the first begins: boxes that only meet do not overlap.
        self::assertSame(['upper', 'middle', 'lower'], self::textsOf(self::find([
            self::word('lower', 0, top: 300.0, bottom: 400.0),
            self::word('middle', 1, top: 200.0, bottom: 300.0),
            self::word('upper', 2, top: 80.0, bottom: 180.0),
        ])));
    }

    public function testClosesAWordHyphenatedAtTheEndOfALine(): void
    {
        $labels = self::find([
            self::word('Verwal-', 0, left: 40.0, right: 50.0),
            self::word('tung', 1, left: 52.0, right: 62.0),
        ]);

        self::assertSame(['Verwaltung'], self::textsOf($labels));
        self::assertSame(['Verwal-', 'tung'], $labels[0]->textsOfLines);
    }

    /**
     * @param non-empty-list<float> $heightsOfLines
     */
    #[DataProvider('provideLetterHeightsOfTheLines')]
    public function testTheLetterHeightOfALabelIsTheMedianOfItsLines(array $heightsOfLines, float $expectedHeight): void
    {
        $words = [];
        $left = 40.0;

        foreach ($heightsOfLines as $lineIndex => $height) {
            $words[] = self::word('line', $lineIndex, left: $left, right: $left + $height);
            $left += $height + 2.0;
        }

        self::assertSame([$expectedHeight], array_column(self::find($words), 'letterHeight'));
    }

    /**
     * @return iterable<string, array{non-empty-list<float>, float}>
     */
    public static function provideLetterHeightsOfTheLines(): iterable
    {
        yield 'the middle one of three' => [[10.0, 12.0, 16.0], 12.0];
        yield 'the mean of two' => [[10.0, 12.0], 11.0];
    }

    /**
     * @param list<int> $order
     */
    #[DataProvider('provideOrdersOfThreeLines')]
    public function testMakesOneLabelOfAChainOfLinesInWhateverOrderTheyCome(array $order): void
    {
        // The first and the last line do not touch each other, only the middle one touches both.
        $places = [['one', 40.0, 50.0], ['two', 52.0, 62.0], ['three', 64.0, 78.0]];
        $words = [];

        foreach ($order as $lineIndex => $place) {
            [$text, $left, $right] = $places[$place];
            $words[] = self::word($text, $lineIndex, left: $left, right: $right);
        }

        $labels = self::find($words);

        self::assertEquals([new RotatedLabel(3, 'one two three', 40.0, 200.0, 78.0, 300.0, self::LEFT, 10.0, ['one', 'two', 'three'])], $labels);
    }

    /**
     * @return iterable<string, array{list<int>}>
     */
    public static function provideOrdersOfThreeLines(): iterable
    {
        yield 'as read' => [[0, 1, 2]];
        yield 'middle last' => [[0, 2, 1]];
        yield 'middle first' => [[1, 0, 2]];
        yield 'middle first, then backwards' => [[1, 2, 0]];
        yield 'last first, middle last' => [[2, 0, 1]];
        yield 'backwards' => [[2, 1, 0]];
    }

    public function testReadsLinesAtTheSamePlaceInTheOrderOfTheirLineIndexes(): void
    {
        $first = self::word('one', 0);
        $second = self::word('two', 1);

        self::assertSame(['one two'], self::textsOf(self::find([$first, $second])));
        self::assertSame(['one two'], self::textsOf(self::find([$second, $first])));
    }

    /**
     * @param list<string> $expectedTexts
     */
    #[DataProvider('provideDirectionsWithTheLinesInReadingOrder')]
    public function testReadsLinesOnTheSameBaseLineInTheDirectionOfTheText(TextDirection $direction, array $expectedTexts): void
    {
        // The long line beside the two makes one label of the three.
        $labels = self::find([
            self::word('upper', 0, left: 40.0, top: 100.0, right: 50.0, bottom: 180.0, direction: $direction),
            self::word('lower', 1, left: 40.0, top: 220.0, right: 50.0, bottom: 300.0, direction: $direction),
            self::word('beside', 2, left: 52.0, top: 100.0, right: 62.0, bottom: 300.0, direction: $direction),
        ]);

        self::assertCount(1, $labels);
        self::assertSame($expectedTexts, $labels[0]->textsOfLines);
    }

    /**
     * @return iterable<string, array{TextDirection, list<string>}>
     */
    public static function provideDirectionsWithTheLinesInReadingOrder(): iterable
    {
        yield 'turned left, read from the bottom up' => [self::LEFT, ['lower', 'upper', 'beside']];
        yield 'turned right, read from the top down' => [self::RIGHT, ['beside', 'upper', 'lower']];
    }

    public function testListsTheLabelsFromTopToBottomThenFromLeftToRight(): void
    {
        self::assertSame(['top', 'left', 'right'], self::textsOf(self::find([
            self::word('right', 0, left: 300.0, top: 200.0, right: 310.0),
            self::word('left', 1, left: 40.0, top: 200.0, right: 50.0),
            self::word('top', 2, left: 500.0, top: 100.0, right: 510.0),
        ])));
    }

    /**
     * @param list<RotatedWord> $words
     *
     * @return list<RotatedLabel>
     */
    private static function find(array $words): array
    {
        return new RotatedLabelFinder(new LineJoiner())->findOnPage(3, $words);
    }

    /**
     * @param list<RotatedLabel> $labels
     *
     * @return list<string>
     */
    private static function textsOf(array $labels): array
    {
        return array_map(static fn(RotatedLabel $label): string => $label->text, $labels);
    }

    private static function word(
        string $text,
        int $lineIndex,
        float $left = 40.0,
        float $top = 200.0,
        float $right = 50.0,
        float $bottom = 300.0,
        TextDirection $direction = self::LEFT,
    ): RotatedWord {
        return new RotatedWord($text, $left, $top, $right, $bottom, $direction, $lineIndex, null);
    }
}
