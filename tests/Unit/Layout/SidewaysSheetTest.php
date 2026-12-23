<?php

declare(strict_types=1);

namespace PdfReader\Tests\Unit\Layout;

use PdfReader\Layout\PageTurn;
use PdfReader\Layout\RotatedWord;
use PdfReader\Layout\SidewaysSheet;
use PdfReader\Layout\TextDirection;
use PdfReader\Layout\TextFragment;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Which sheet is set sideways. All texts are made up; only the number of their characters counts.
 */
final class SidewaysSheetTest extends TestCase
{
    private const float SHEET_WIDTH = 600.0;
    private const float SHEET_HEIGHT = 900.0;

    /**
     * @return iterable<string, array{TextDirection}>
     */
    public static function provideDirections(): iterable
    {
        yield 'text read from the bottom up' => [TextDirection::QuarterTurnLeft];
        yield 'text read from the top down' => [TextDirection::QuarterTurnRight];
    }

    #[DataProvider('provideDirections')]
    public function testTurnsASheetWithFourFifthsOfItsTextSetSideways(TextDirection $direction): void
    {
        $turn = self::findTurn([self::uprightText(20)], [self::rotatedWord(80, $direction)]);

        self::assertEquals(new PageTurn($direction, self::SHEET_WIDTH, self::SHEET_HEIGHT), $turn);
    }

    #[DataProvider('provideDirections')]
    public function testLeavesASheetWithLessTextSetSideways(TextDirection $direction): void
    {
        self::assertNull(self::findTurn([self::uprightText(21)], [self::rotatedWord(79, $direction)]));
    }

    public function testLeavesASheetWhoseRotatedTextRunsBothWays(): void
    {
        $words = [self::rotatedWord(50, TextDirection::QuarterTurnLeft), self::rotatedWord(50, TextDirection::QuarterTurnRight)];

        self::assertNull(self::findTurn([], $words));
    }

    public function testTurnsASheetTheWayMostOfItsTextRuns(): void
    {
        $words = [self::rotatedWord(10, TextDirection::QuarterTurnRight), self::rotatedWord(85, TextDirection::QuarterTurnLeft)];

        self::assertSame(TextDirection::QuarterTurnLeft, self::findTurn([self::uprightText(5)], $words)?->direction);
    }

    public function testLeavesASheetWithoutRotatedWords(): void
    {
        self::assertNull(self::findTurn([self::uprightText(100)], []));
        self::assertNull(self::findTurn([], []));
    }

    public function testLeavesASheetWithManyRotatedLabelsAboveAnUprightCaption(): void
    {
        $labels = array_fill(0, 108, self::rotatedWord(4, TextDirection::QuarterTurnLeft));

        self::assertNull(self::findTurn([self::uprightText(270)], $labels));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function provideWhiteSpace(): iterable
    {
        yield 'a space' => [' '];
        yield 'a no-break space' => ["\u{00A0}"];
        yield 'a narrow no-break space' => ["\u{202F}"];
    }

    #[DataProvider('provideWhiteSpace')]
    public function testDoesNotCountWhiteSpace(string $space): void
    {
        $spaces = str_repeat($space, 50);
        $left = TextDirection::QuarterTurnLeft;

        self::assertNotNull(self::findTurn([self::upright('aa' . $spaces)], [self::rotated('bbbbbbbb', $left)]));
        self::assertNull(self::findTurn([self::upright('aaa')], [self::rotated('bbbb' . $spaces . 'bbb', $left)]));
        self::assertNull(self::findTurn([], [self::rotated($spaces, $left)]));
    }

    public function testCountsCharactersAndNotBytes(): void
    {
        $words = [self::rotated(str_repeat('b', 80), TextDirection::QuarterTurnLeft)];

        self::assertNotNull(self::findTurn([self::upright(str_repeat('ä', 20))], $words));
    }

    /**
     * @return iterable<string, array{float, float}>
     */
    public static function provideMissingSizes(): iterable
    {
        yield 'no width' => [0.0, 900.0];
        yield 'no height' => [600.0, 0.0];
        yield 'a negative width' => [-600.0, 900.0];
        yield 'a negative height' => [600.0, -900.0];
    }

    #[DataProvider('provideMissingSizes')]
    public function testLeavesASheetWithoutASize(float $sheetWidth, float $sheetHeight): void
    {
        $words = [self::rotatedWord(100, TextDirection::QuarterTurnLeft)];

        self::assertNull(SidewaysSheet::findTurn($sheetWidth, $sheetHeight, [], $words));
    }

    /**
     * @param list<TextFragment> $uprightFragments
     * @param list<RotatedWord>  $rotatedWords
     */
    private static function findTurn(array $uprightFragments, array $rotatedWords): ?PageTurn
    {
        return SidewaysSheet::findTurn(self::SHEET_WIDTH, self::SHEET_HEIGHT, $uprightFragments, $rotatedWords);
    }

    private static function uprightText(int $characterCount): TextFragment
    {
        return self::upright(str_repeat('a', $characterCount));
    }

    private static function rotatedWord(int $characterCount, TextDirection $direction): RotatedWord
    {
        return self::rotated(str_repeat('b', $characterCount), $direction);
    }

    private static function upright(string $text): TextFragment
    {
        return new TextFragment($text, false, false, top: 50.0, left: 100.0, right: 500.0, height: 12.0, fontSize: 12.0, bold: false);
    }

    private static function rotated(string $text, TextDirection $direction): RotatedWord
    {
        return new RotatedWord($text, left: 100.0, top: 200.0, right: 112.0, bottom: 700.0, direction: $direction, lineIndex: 0, style: null);
    }
}
