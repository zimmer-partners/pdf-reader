<?php

declare(strict_types=1);

namespace PdfReader\Tests\Unit\Layout;

use PdfReader\Layout\DrawnPage;
use PdfReader\Layout\PageFragments;
use PdfReader\Layout\TextFragment;
use PdfReader\Layout\Watermarks;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Which large texts are watermarks. The pages are made up: the body has the size 12, the word "ENTWURF" lies between the
 * heights 400 and 470.
 */
final class WatermarksTest extends TestCase
{
    private const string PALE = '#d5d5d5';
    private const string BLACK = '#000000';
    private const string WHITE = '#ffffff';

    public function testFindsALevelWordUnderTwoLinesOfTheBody(): void
    {
        self::assertWatermarks([[0]], [self::page(self::word(), self::bodyLine(410.0), self::bodyLine(430.0), self::bodyLine(600.0))]);
    }

    public function testFindsASlantedWordInOnePiece(): void
    {
        $slantedWord = self::fragment('ENTWURF', 200.0, 300.0, 600.0, height: 400.0, fontSize: 60.0);

        self::assertWatermarks([[1]], [self::page(self::bodyLine(320.0), [$slantedWord, self::PALE], self::bodyLine(680.0))]);
    }

    public function testFindsEveryPieceOfARisingWord(): void
    {
        $textsOnThePage = [];

        foreach (['EN', 'T', 'WU', 'R', 'F'] as $index => $text) {
            $top = 700.0 - 80.0 * $index;
            $textsOnThePage[] = [self::fragment($text, 200.0 + 80.0 * $index, $top, 270.0 + 80.0 * $index, height: 70.0, fontSize: 60.0), self::PALE];
            $textsOnThePage[] = self::bodyLine($top + 30.0);
        }

        self::assertWatermarks([[0, 2, 4, 6, 8]], [self::page(...$textsOnThePage)]);
    }

    /**
     * @return iterable<string, array{array{TextFragment, ?string}}>
     */
    public static function provideLargeTextsThatAreNoWatermarks(): iterable
    {
        yield 'dark (brightness 0.44)' => [self::word('#707070')];
        yield 'a little darker than the palest dark text allows (brightness 0.66)' => [self::word('#a8a8a8')];
        yield 'white' => [self::word(self::WHITE)];
        yield 'nearly white (brightness 0.96)' => [self::word('#f5f5f5')];
        yield 'of a strong blue, whose brightness is 0.11' => [self::word('#0000ff')];
        yield 'only 2.5 times as large as the body' => [self::word(fontSize: 30.0)];
        yield '3.5 times as large as the body, as the largest measured heading' => [self::word(fontSize: 42.0)];
        yield 'without a colour' => [self::word(null)];
        yield 'with a colour in another notation' => [self::word('d5d5d5')];
        yield 'without a width' => [[self::fragment('ENTWURF', 200.0, 400.0, 200.0, height: 70.0, fontSize: 60.0), self::PALE]];
        yield 'with a negative width' => [[self::fragment('ENTWURF', 600.0, 400.0, 200.0, height: 70.0, fontSize: 60.0), self::PALE]];
    }

    /**
     * @param array{TextFragment, ?string} $largeText
     */
    #[DataProvider('provideLargeTextsThatAreNoWatermarks')]
    public function testLeavesALargeTextWithoutTheSignsWhereItStands(array $largeText): void
    {
        self::assertWatermarks([[]], [self::page($largeText, self::bodyLine(430.0), self::bodyLine(600.0))]);
    }

    public function testFindsAWordOf4Point8TimesTheBodyAsTheSmallestMeasuredWatermark(): void
    {
        self::assertWatermarks([[0]], [self::page(self::word(fontSize: 57.6), self::bodyLine(430.0), self::bodyLine(600.0))]);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function providePaleColours(): iterable
    {
        yield 'as in the measured watermarks, the darkest' => ['#bfbfbf'];
        yield 'as in the measured watermarks, the palest' => ['#d6d6d6'];
        yield 'a pale red in capital letters' => ['#FFB0B0'];
        yield 'a strong yellow' => ['#ffff00'];
    }

    #[DataProvider('providePaleColours')]
    public function testMeasuresTheBrightnessOfTheColour(string $colour): void
    {
        self::assertWatermarks([[0]], [self::page(self::word($colour), self::bodyLine(430.0), self::bodyLine(600.0))]);
    }

    public function testMeasuresTheBodyByItsCharactersAndNotByItsPieces(): void
    {
        $captions = array_fill(0, 5, [self::fragment('1', 100.0, 50.0, 106.0, height: 8.0, fontSize: 6.0), self::BLACK]);
        $wordOfFiveTimesTheCaptions = self::word(fontSize: 30.0);

        self::assertWatermarks([[]], [self::page($wordOfFiveTimesTheCaptions, self::bodyLine(430.0), ...$captions)]);
    }

    public function testMeasuresTheBodyWithoutTextThatIsFarTooNarrow(): void
    {
        $rotatedText = [self::fragment(str_repeat('Rotated text ', 30), 20.0, 100.0, 20.0, height: 40.0, fontSize: 40.0), self::BLACK];

        self::assertWatermarks([[0]], [self::page(self::word(), self::bodyLine(430.0), $rotatedText)]);
    }

    /**
     * @return iterable<string, array{array{TextFragment, ?string}}>
     */
    public static function provideTextsThatDoNotLieOverTheWord(): iterable
    {
        yield 'above' => [self::bodyLine(385.0)];
        yield 'below' => [self::bodyLine(470.0)];
        yield 'on the left' => [[self::fragment('A label', 100.0, 430.0, 200.0), self::BLACK]];
        yield 'on the right' => [[self::fragment('A label', 600.0, 430.0, 700.0), self::BLACK]];
        yield 'rotated, without a width' => [[self::fragment('A label', 300.0, 430.0, 300.0), self::BLACK]];
        yield 'of the same size' => [[self::fragment('ENTWURF', 210.0, 410.0, 610.0, height: 70.0, fontSize: 60.0), self::BLACK]];
    }

    /**
     * @param array{TextFragment, ?string} $otherText
     */
    #[DataProvider('provideTextsThatDoNotLieOverTheWord')]
    public function testAPaleWordWithNothingOverItStays(array $otherText): void
    {
        self::assertWatermarks([[]], [self::page(self::word(), $otherText, self::bodyLine(600.0), self::bodyLine(620.0))]);
    }

    public function testAPaleWordWithNothingOverItIsFoundByTheWatermarkOfAnotherPage(): void
    {
        self::assertWatermarks([[0], [1]], [
            self::page(self::word(), self::bodyLine(600.0)),
            self::page(self::bodyLine(430.0), self::word(), self::bodyLine(600.0)),
        ]);
    }

    /**
     * @return iterable<string, array{array{TextFragment, ?string}}>
     */
    public static function provideOtherTextsThanTheWatermarkOfAnotherPage(): iterable
    {
        yield 'another word' => [[self::fragment('KAPITEL', 200.0, 400.0, 600.0, height: 70.0, fontSize: 60.0), self::PALE]];
        yield 'another size' => [self::word(fontSize: 64.0)];
        yield 'a dark colour' => [self::word(self::BLACK)];
        yield 'without a width' => [[self::fragment('ENTWURF', 200.0, 400.0, 200.0, height: 70.0, fontSize: 60.0), self::PALE]];
    }

    /**
     * @param array{TextFragment, ?string} $largeText
     */
    #[DataProvider('provideOtherTextsThanTheWatermarkOfAnotherPage')]
    public function testAnotherTextThanTheWatermarkOfAnotherPageStays(array $largeText): void
    {
        self::assertWatermarks([[], [0]], [
            self::page($largeText, self::bodyLine(600.0)),
            self::page(self::word(), self::bodyLine(430.0), self::bodyLine(600.0)),
        ]);
    }

    public function testTheWatermarkOfTheSamePageIsNoProofForAnotherText(): void
    {
        $secondWord = [self::fragment('ENTWURF', 200.0, 800.0, 600.0, height: 70.0, fontSize: 60.0), self::PALE];

        self::assertWatermarks([[0]], [self::page(self::word(), self::bodyLine(430.0), $secondWord)]);
    }

    public function testAWordAsLargeAsTheBodyIsNoWatermarkBesideTheWatermarkOfAnotherPage(): void
    {
        $slideText = [self::fragment('A slide set in letters of thirty', 100.0, 700.0, 800.0, height: 36.0, fontSize: 30.0), self::BLACK];

        self::assertWatermarks([[], [0]], [
            self::page(self::word(), $slideText),
            self::page(self::word(), self::bodyLine(430.0), self::bodyLine(600.0)),
        ]);
    }

    public function testAPageWhoseOnlyTextIsAWatermarkKeepsIt(): void
    {
        self::assertWatermarks([[]], [self::page(self::word())]);
    }

    public function testAWordThatIsTheMostTextOfItsPageIsFoundByTheWatermarkOfAnotherPage(): void
    {
        $pageNumber = [self::fragment('3', 440.0, 1100.0, 446.0), self::BLACK];

        self::assertWatermarks([[0], [0], [0]], [
            self::page(self::word()),
            self::page(self::word(), self::bodyLine(430.0), self::bodyLine(600.0)),
            self::page(self::word(), $pageNumber),
        ]);
    }

    public function testFindsNothingOnPagesWithoutAMeasurableBody(): void
    {
        $textOfAnUnknownFont = [self::fragment('A text of an unknown font', 100.0, 430.0, 700.0, fontSize: 0.0), self::BLACK];
        $rotatedText = [self::fragment('Rotated', 20.0, 100.0, 20.0), self::BLACK];

        self::assertWatermarks([[], [], []], [self::page(), self::page($rotatedText), self::page(self::word(), $textOfAnUnknownFont)]);
        self::assertSame([], Watermarks::findIndexes([]));
    }

    public function testAPageWithoutColoursHasNoWatermarks(): void
    {
        $page = self::page(self::word(), self::bodyLine(430.0), self::bodyLine(600.0));

        self::assertWatermarks([[]], [new DrawnPage($page->page, $page->rawTexts)]);
    }

    /**
     * @param list<list<int>> $expectedIndexesOfPages the indexes of the watermarks on each page
     * @param list<DrawnPage> $pages
     */
    private static function assertWatermarks(array $expectedIndexesOfPages, array $pages): void
    {
        self::assertSame($expectedIndexesOfPages, array_map(array_keys(...), Watermarks::findIndexes($pages)));
    }

    /**
     * @param array{TextFragment, ?string} ...$textsWithColours
     */
    private static function page(array ...$textsWithColours): DrawnPage
    {
        $fragments = array_column($textsWithColours, 0);

        return new DrawnPage(
            new PageFragments(900.0, 1200.0, $fragments),
            array_map(static fn(TextFragment $fragment): string => $fragment->text, $fragments),
            array_column($textsWithColours, 1),
        );
    }

    /**
     * @return array{TextFragment, ?string}
     */
    private static function word(?string $colour = self::PALE, float $fontSize = 60.0): array
    {
        return [self::fragment('ENTWURF', 200.0, 400.0, 600.0, height: 70.0, fontSize: $fontSize), $colour];
    }

    /**
     * @return array{TextFragment, ?string}
     */
    private static function bodyLine(float $top): array
    {
        return [self::fragment('A line of the body that runs over the whole width of the page.', 100.0, $top, 800.0), self::BLACK];
    }

    private static function fragment(string $text, float $left, float $top, float $right, float $height = 15.0, float $fontSize = 12.0): TextFragment
    {
        return new TextFragment($text, false, false, $top, $left, $right, $height, $fontSize, false);
    }
}
