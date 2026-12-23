<?php

declare(strict_types=1);

namespace PdfReader\Tests\Unit\Layout;

use PdfReader\Layout\PageTurn;
use PdfReader\Layout\RotatedWord;
use PdfReader\Layout\RotatedWordStyle;
use PdfReader\Layout\TextDirection;
use PdfReader\Layout\TextFragment;
use PdfReader\Layout\TurnedText;
use PdfReader\Layout\TurnedTextBuilder;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The fragments of a page that is turned upright. All words are made up. The words of a line are 12 px thick and, unless
 * a test says otherwise, run up a sheet of 600 x 900 px, so a word further down the sheet is read first.
 */
final class TurnedTextBuilderTest extends TestCase
{
    public function testJoinsWordsThatStandCloseTogether(): void
    {
        $fragments = self::build([
            self::word('alpha', top: 300.0, bottom: 360.0),
            self::word('beta', top: 257.6, bottom: 297.6),
        ])->fragments;

        self::assertEquals([self::fragment('alpha beta', left: 540.0, right: 642.4)], $fragments);
    }

    public function testCutsWordsThatStandOneThicknessApart(): void
    {
        $fragments = self::build([
            self::word('alpha', top: 300.0, bottom: 360.0),
            self::word('beta', top: 248.0, bottom: 288.0),
        ])->fragments;

        self::assertEquals([
            self::fragment('alpha', left: 540.0, right: 600.0),
            self::fragment('beta', left: 612.0, right: 652.0),
        ], $fragments);
    }

    public function testCutsWordsThatStandOneThicknessApartOnAPageReadFromTheTopDown(): void
    {
        $words = [
            self::word('alpha', top: 300.0, bottom: 360.0, direction: TextDirection::QuarterTurnRight),
            self::word('beta', top: 372.0, bottom: 412.0, direction: TextDirection::QuarterTurnRight),
        ];

        self::assertSame(['alpha', 'beta'], self::textsOf(self::build($words, direction: TextDirection::QuarterTurnRight)));
    }

    public function testSetsNoSpaceAtAChangeOfStyleBehindAWideGap(): void
    {
        $fragments = self::build([
            self::word('alpha', top: 300.0, bottom: 360.0),
            self::word('beta', top: 248.0, bottom: 288.0, style: self::boldStyle()),
        ])->fragments;

        self::assertSame([false, false], array_map(static fn(TextFragment $fragment): bool => $fragment->spaceAfter, $fragments));
    }

    public function testMeasuresTheGapInThicknessesOfTheWordBefore(): void
    {
        $thinWord = self::word('alpha', top: 300.0, bottom: 360.0, right: 48.0);
        $thickWord = self::word('beta', top: 250.0, bottom: 290.0);
        $thinWordBehind = self::word('gamma', top: 200.0, bottom: 240.0, right: 48.0);

        self::assertSame(['alpha', 'beta gamma'], self::textsOf(self::build([$thinWord, $thickWord, $thinWordBehind])));
    }

    /**
     * @return iterable<string, array{RotatedWordStyle}>
     */
    public static function provideOtherStyles(): iterable
    {
        yield 'bold' => [new RotatedWordStyle(11.0, true, false)];
        yield 'italic' => [new RotatedWordStyle(11.0, false, true)];
        yield 'larger' => [new RotatedWordStyle(12.0, false, false)];
    }

    #[DataProvider('provideOtherStyles')]
    public function testStartsAFragmentAtAChangeOfStyleAndKeepsTheSpace(RotatedWordStyle $otherStyle): void
    {
        $fragments = self::build([
            self::word('alpha', top: 300.0, bottom: 360.0),
            self::word('beta', top: 259.0, bottom: 299.0, style: $otherStyle),
        ])->fragments;

        self::assertEquals([
            self::fragment('alpha', left: 540.0, right: 600.0, hasSpaceAfter: true),
            self::fragment('beta', left: 601.0, right: 641.0, style: $otherStyle),
        ], $fragments);
    }

    public function testRemovesSoftHyphensAndWordsThatHoldNothingElse(): void
    {
        $text = self::build([
            self::word("al\u{00AD}pha", top: 300.0, bottom: 360.0),
            self::word("\u{00AD}", top: 295.0, bottom: 298.0, style: self::boldStyle()),
            self::word('beta', top: 250.0, bottom: 290.0),
        ]);

        self::assertEquals([self::fragment('alpha beta', left: 540.0, right: 650.0)], $text->fragments);
        self::assertSame([], $text->wordsLeftOut);
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function provideWhiteSpace(): iterable
    {
        yield 'a tab inside' => ["al\tpha", 'al pha beta'];
        yield 'several spaces inside' => ["al \u{00A0}\u{2003}pha", 'al pha beta'];
        yield 'a space at the end' => ['alpha ', 'alpha beta'];
        yield 'a no-break space at the start' => ["\u{00A0}alpha", 'alpha beta'];
        yield 'spaces around a soft hyphen' => ["al \u{00AD} pha", 'al pha beta'];
    }

    #[DataProvider('provideWhiteSpace')]
    public function testWritesWhiteSpaceAsOneSpace(string $word, string $expectedText): void
    {
        $text = self::build([self::word($word, top: 300.0, bottom: 360.0), self::word('beta', top: 257.0, bottom: 297.0)]);

        self::assertSame([$expectedText], self::textsOf($text));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function provideWordsWithoutText(): iterable
    {
        yield 'a soft hyphen' => ["\u{00AD}"];
        yield 'a tab' => ["\t"];
        yield 'a no-break space' => ["\u{00A0}"];
        yield 'a soft hyphen between spaces' => [" \u{00AD} "];
    }

    #[DataProvider('provideWordsWithoutText')]
    public function testBuildsNothingFromAWordWithoutText(string $word): void
    {
        self::assertEquals(new TurnedText([], []), self::build([self::word($word, top: 300.0, bottom: 303.0)]));
    }

    #[DataProvider('provideWordsWithoutText')]
    public function testTakesNoStyleFromAWordWithoutText(string $word): void
    {
        $fragments = self::build([
            self::word('alpha', top: 300.0, bottom: 360.0, style: null),
            self::word($word, top: 295.0, bottom: 298.0, style: self::boldStyle()),
        ])->fragments;

        self::assertEquals([self::fragment('alpha', left: 540.0, right: 600.0, style: new RotatedWordStyle(12.0, false, false))], $fragments);
    }

    public function testBuildsTheBoxAroundWordsOfDifferentThickness(): void
    {
        $fragments = self::build([
            self::word('alpha', top: 300.0, bottom: 360.0),
            self::word('beta', top: 257.0, bottom: 297.0, left: 38.0, right: 50.0),
        ])->fragments;

        self::assertCount(1, $fragments);
        self::assertSame([38.0, 14.0], [$fragments[0]->top, $fragments[0]->height]);
    }

    public function testTurnsTheBoxOfAPageReadFromTheTopDown(): void
    {
        $words = [
            self::word('alpha', top: 300.0, bottom: 360.0, direction: TextDirection::QuarterTurnRight),
            self::word('beta', top: 363.0, bottom: 403.0, direction: TextDirection::QuarterTurnRight),
        ];

        self::assertEquals(
            [self::fragment('alpha beta', left: 300.0, right: 403.0, top: 548.0)],
            self::build($words, direction: TextDirection::QuarterTurnRight)->fragments,
        );
    }

    public function testGivesAWordWithoutAStyleThatOfTheNearestWordOfItsLine(): void
    {
        $text = self::build([
            self::word('alpha', top: 300.0, bottom: 360.0),
            self::word('beta', top: 250.0, bottom: 290.0, style: null),
            self::word('gamma', top: 205.0, bottom: 245.0, style: self::boldStyle()),
            self::word('delta', top: 300.0, bottom: 360.0, left: 80.0, right: 92.0, lineIndex: 1),
        ]);

        self::assertSame(['alpha', 'beta gamma', 'delta'], self::textsOf($text));
        self::assertSame([false, true, false], array_map(static fn(TextFragment $fragment): bool => $fragment->bold, $text->fragments));
    }

    public function testGivesALineWithoutAStyleTheMostFrequentStyle(): void
    {
        $fragments = self::build([
            self::word('alpha', top: 300.0, bottom: 360.0),
            self::word('beta', top: 300.0, bottom: 360.0, left: 80.0, right: 92.0, lineIndex: 1, style: self::boldStyle()),
            self::word('gamma', top: 250.0, bottom: 290.0, left: 80.0, right: 92.0, lineIndex: 1, style: self::boldStyle()),
            self::word('delta', top: 300.0, bottom: 360.0, left: 120.0, right: 132.0, lineIndex: 2, style: null),
        ])->fragments;

        self::assertEquals(self::fragment('delta', left: 540.0, right: 600.0, top: 120.0, style: self::boldStyle()), $fragments[2]);
    }

    public function testTakesTheHeightForTheFontSizeWhenNoWordHasAStyle(): void
    {
        $fragments = self::build([
            self::word('alpha', top: 300.0, bottom: 360.0, style: null),
            self::word('beta', top: 257.0, bottom: 297.0, style: null),
        ])->fragments;

        self::assertEquals([self::fragment('alpha beta', left: 540.0, right: 643.0, style: new RotatedWordStyle(12.0, false, false))], $fragments);
    }

    public function testLeavesOutWordsOfTheOtherDirection(): void
    {
        $wordOfTheOtherDirection = self::word('beta', top: 300.0, bottom: 360.0, left: 80.0, right: 92.0, lineIndex: 1, direction: TextDirection::QuarterTurnRight);
        $text = self::build([self::word('alpha', top: 300.0, bottom: 360.0), $wordOfTheOtherDirection]);

        self::assertSame(['alpha'], self::textsOf($text));
        self::assertSame([$wordOfTheOtherDirection], $text->wordsLeftOut);
    }

    public function testLeavesOutALineThatUprightFragmentsCover(): void
    {
        $words = [self::word('alpha', top: 300.0, bottom: 360.0), self::word('beta', top: 250.0, bottom: 290.0)];
        $coveringFragments = [self::uprightFragment(top: 320.0), self::uprightFragment(top: 260.0)];

        self::assertEquals(new TurnedText([], $words), self::build($words, $coveringFragments));
    }

    public function testKeepsALineThatUprightFragmentsCoverInPart(): void
    {
        $words = [self::word('alpha', top: 300.0, bottom: 360.0), self::word('beta', top: 250.0, bottom: 290.0)];
        $text = self::build($words, [self::uprightFragment(top: 320.0)]);

        self::assertSame(['alpha beta'], self::textsOf($text));
        self::assertSame([], $text->wordsLeftOut);
    }

    public function testOrdersTheFragmentsFromTopToBottomAndFromLeftToRight(): void
    {
        $text = self::build([
            self::word('alpha', top: 300.0, bottom: 360.0, left: 80.0, right: 92.0),
            self::word('beta', top: 100.0, bottom: 160.0, lineIndex: 1),
            self::word('gamma', top: 500.0, bottom: 560.0, lineIndex: 2),
        ]);

        self::assertSame(['gamma', 'beta', 'alpha'], self::textsOf($text));
        self::assertSame([false, false, false], array_map(static fn(TextFragment $fragment): bool => $fragment->spaceAfter, $text->fragments));
    }

    public function testBuildsNothingWithoutWords(): void
    {
        self::assertEquals(new TurnedText([], []), self::build([]));
    }

    /**
     * @param list<RotatedWord>  $words
     * @param list<TextFragment> $uprightFragments
     */
    private static function build(array $words, array $uprightFragments = [], TextDirection $direction = TextDirection::QuarterTurnLeft): TurnedText
    {
        return TurnedTextBuilder::build($words, new PageTurn($direction, 600.0, 900.0), $uprightFragments);
    }

    /**
     * @return list<string>
     */
    private static function textsOf(TurnedText $text): array
    {
        return array_map(static fn(TextFragment $fragment): string => $fragment->text, $text->fragments);
    }

    private static function word(
        string $text,
        float $top,
        float $bottom,
        float $left = 40.0,
        float $right = 52.0,
        int $lineIndex = 0,
        ?RotatedWordStyle $style = new RotatedWordStyle(11.0, false, false),
        TextDirection $direction = TextDirection::QuarterTurnLeft,
    ): RotatedWord {
        return new RotatedWord($text, $left, $top, $right, $bottom, $direction, $lineIndex, $style);
    }

    private static function boldStyle(): RotatedWordStyle
    {
        return new RotatedWordStyle(11.0, true, false);
    }

    private static function fragment(
        string $text,
        float $left,
        float $right,
        float $top = 40.0,
        bool $hasSpaceAfter = false,
        RotatedWordStyle $style = new RotatedWordStyle(11.0, false, false),
    ): TextFragment {
        return new TextFragment($text, false, $hasSpaceAfter, $top, $left, $right, 12.0, $style->fontSize, $style->isBold, $style->isItalic);
    }

    private static function uprightFragment(float $top): TextFragment
    {
        return new TextFragment('alpha', false, false, top: $top, left: 30.0, right: 70.0, height: 20.0, fontSize: 11.0, bold: false);
    }
}
