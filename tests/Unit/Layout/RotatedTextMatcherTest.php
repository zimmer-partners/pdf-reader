<?php

declare(strict_types=1);

namespace PdfReader\Tests\Unit\Layout;

use PdfReader\Layout\BoxedLine;
use PdfReader\Layout\BoxedWord;
use PdfReader\Layout\PageFragments;
use PdfReader\Layout\PageWordBoxes;
use PdfReader\Layout\RotatedTextMatcher;
use PdfReader\Layout\RotatedTextOfPage;
use PdfReader\Layout\RotatedWord;
use PdfReader\Layout\RotatedWordStyle;
use PdfReader\Layout\TextDirection;
use PdfReader\Layout\TextFragment;
use PdfReader\Layout\WordBoxReader;
use PdfReader\Tools\FragmentsWithoutWidth;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class RotatedTextMatcherTest extends TestCase
{
    private const float PAGE_WIDTH = 900.0;
    private const float PAGE_HEIGHT = 1200.0;
    private const float TOLERANCE_IN_PIXELS = 0.05;

    public function testReadsTheSideLabelOfAFormFromTheBottomUp(): void
    {
        $text = $this->matchRecordedPage('w9-page-1');

        self::assertSame(['Print', 'or', 'type.', 'See', 'Specific', 'Instructions', 'on', 'page', '3.'], $this->textsOf($text->words));
        self::assertSame([TextDirection::QuarterTurnLeft], $this->directionsOf($text->words));
        self::assertCount(2, $this->lineIndexesOf($text->words));
        self::assertBox([66.768, 364.232, 81.084, 410.012], $this->wordWith('Specific', $text));
    }

    public function testStylesAWordByItsOwnFragmentAndNotByABoldSpaceBesideIt(): void
    {
        $text = $this->matchRecordedPage('w9-page-1');

        self::assertEquals(new RotatedWordStyle(12.0, isBold: true, isItalic: true), $this->wordWith('Specific', $text)->style);
        self::assertEquals(new RotatedWordStyle(12.0, isBold: true, isItalic: true), $this->wordWith('Instructions', $text)->style);
        self::assertEquals(new RotatedWordStyle(12.0, isBold: false, isItalic: false), $this->wordWith('See', $text)->style);
        self::assertEquals(new RotatedWordStyle(12.0, isBold: false, isItalic: false), $this->wordWith('on', $text)->style);
    }

    public function testKeepsALigatureThatPdftotextLostAtItsPlaceInTheLine(): void
    {
        $text = $this->matchRecordedPage('zp-lebenslauf-page-3');
        $lineOfOffice = $this->wordsOfLine($this->wordWith('MS', $text)->lineIndex, $text);

        self::assertSame([TextDirection::QuarterTurnRight], $this->directionsOf($text->words));
        self::assertSame(['MS', 'O', 'ﬃ', 'ce'], $this->textsOf($lineOfOffice));
        self::assertBox([172.433, 893.6, 189.898, 902.1], $lineOfOffice[2]);
        self::assertEquals(new RotatedWordStyle(15.0, isBold: false, isItalic: false), $lineOfOffice[2]->style);
        self::assertCount(3, array_keys($this->textsOf($text->words), 'ﬃ', true));
    }

    public function testReadsTurnedColumnHeadsAndATabDrawnTwice(): void
    {
        $text = $this->matchRecordedPage('bl-afp-2027-2030-page-137');
        $tabs = array_values(array_filter($text->words, static fn(RotatedWord $word): bool => $word->text === 'BKB'));

        self::assertSame(
            ['Termine', 'Kosten', 'Qualität', 'Jahr', 'in', 'Quartal', 'Termin', 'Landrat/', 'Vollzug/', 'Abstim-', 'mung', 'BKB', 'BKB'],
            $this->textsOf($text->words),
        );
        self::assertCount(2, $this->lineIndexesOf($tabs));
        self::assertTrue($this->wordWith('Termine', $text)->style?->isBold);
        self::assertFalse($this->wordWith('Quartal', $text)->style?->isBold);
        self::assertNotContains(null, array_map(static fn(RotatedWord $word): ?RotatedWordStyle => $word->style, $text->words));
    }

    public function testStylesEachLayerOfATabDrawnTwiceByItsOwnFragment(): void
    {
        $text = $this->matchRecordedPage('bl-afp-2027-2030-page-137');
        $fontSizeByLeft = [];

        foreach ($text->words as $word) {
            if ($word->text === 'BKB') {
                $fontSizeByLeft[(int) $word->left] = $word->style?->fontSize;
            }
        }

        self::assertSame([834 => 30.0, 851 => 29.0], $fontSizeByLeft);
    }

    public function testTakesInvisibleSpecksForUprightText(): void
    {
        $fragments = $this->recordedFragments('bl-afp-2027-2030-page-137')->fragments;
        $text = $this->matchRecordedPage('bl-afp-2027-2030-page-137');

        self::assertSame(['t', 't'], array_map(static fn(int $index): string => $fragments[$index]->text, $text->uprightFragmentIndexes));
    }

    public function testMakesNoWordOfAFragmentThatStartsWithTheSpaceBeforeItsWord(): void
    {
        $text = $this->matchRecordedPage('de-kindergeld-form-page-1');

        self::assertSame(['W', '=', 'weiblich', 'M', '=', 'männlich'], $this->textsOf($text->words));
    }

    public function testTakesTheStrokeOfAFormulaForUprightText(): void
    {
        self::assertEquals(new RotatedTextOfPage([], [0], [], []), $this->matchRecordedPage('de-skript-ulm-page-7'));
    }

    public function testStylesTheWordBehindTheSpaceThatAFragmentStartsWith(): void
    {
        // The second line of the side note of de-kindergeld-form, page 1, with a style of its own for the last word.
        $line = $this->line($this->word('M', 427.8, 871.4, 436.1, 878.9), $this->word('=', 427.8, 863.6, 436.1, 868.9), $this->word('männlich', 427.8, 825.0, 436.1, 861.1));

        $text = $this->match([$line], [$this->fragment('M =', 434, 872, 8), $this->fragment('männl', 434, 857, 8, bold: true, spaceBefore: true)]);

        self::assertSame([false, false, true], array_map(static fn(RotatedWord $word): ?bool => $word->style?->isBold, $text->words));
    }

    #[DataProvider('wordsBehindASpace')]
    public function testFindsATurnedWordWhoseFragmentStartsWithTheSpaceBeforeIt(BoxedWord $word, TextFragment $fragment, TextDirection $direction): void
    {
        $text = $this->match([$this->line($word)], [$fragment]);

        self::assertSame([$direction], $this->directionsOf($text->words));
        self::assertSame(['männlich'], $this->textsOf($text->words));
    }

    /**
     * @return iterable<string, array{BoxedWord, TextFragment, TextDirection}>
     */
    public static function wordsBehindASpace(): iterable
    {
        yield 'up' => [new BoxedWord('männlich', 427.8, 825.0, 436.1, 861.1), self::fragment('männl', 434, 857, 8, spaceBefore: true), TextDirection::QuarterTurnLeft];
        yield 'down' => [new BoxedWord('männlich', 427.8, 825.0, 436.1, 861.1), self::fragment('männl', 430, 816, 8, spaceBefore: true), TextDirection::QuarterTurnRight];
    }

    public function testDoesNotTurnAnUprightWordThatIsTallerThanWide(): void
    {
        $text = $this->match([$this->line($this->word('II.', 100, 100, 108, 116))], []);

        self::assertEquals(new RotatedTextOfPage([], [], [], []), $text);
    }

    public function testReadsTheDirectionOfALineOfOneWordFromThePlaceOfItsFragment(): void
    {
        $up = $this->line($this->word('GERICHTE', 876.2, 724.1, 885.9, 777.4));
        $down = $this->line($this->word('Unix', 661.4, 855.1, 678.9, 885.4));

        $text = $this->match([$up, $down], [$this->fragment('GERICHTE', 884, 770, 10), $this->fragment('Unix', 665, 841, 17)]);

        self::assertSame([TextDirection::QuarterTurnLeft, TextDirection::QuarterTurnRight], array_map(static fn(RotatedWord $word): TextDirection => $word->direction, $text->words));
        self::assertSame([0, 1], $this->lineIndexesOf($text->words));
    }

    #[DataProvider('uprightWordsBesideATurnedOne')]
    public function testDoesNotTurnAnUprightWordAtTheStartOfATurnedOne(BoxedWord $upright, BoxedWord $turned, TextFragment $fragment): void
    {
        $text = $this->match([$this->line($upright), $this->line($turned)], [$fragment]);

        self::assertSame([1], $this->lineIndexesOf($text->words));
    }

    /**
     * The side tabs of bs-budget-2027 hold a second, upright layer of their text at the edge of the page.
     *
     * @return iterable<string, array{BoxedWord, BoxedWord, TextFragment}>
     */
    public static function uprightWordsBesideATurnedOne(): iterable
    {
        yield 'page 23, a digit' => [new BoxedWord('1', 883.4, 178.8, 889.1, 188.5), new BoxedWord('1', 876.1, 173.9, 885.7, 179.6), self::fragment('1', 884, 172, 10)];
        yield 'page 265, a word cut by the edge of the page' => [new BoxedWord('GERIC', 867.1, 767.2, 899.8, 776.9), new BoxedWord('GERICHTE', 876.2, 724.1, 885.9, 777.4), self::fragment('GERICHTE', 884, 770, 10)];
    }

    public function testReadsSmallTurnedNumbersInSpiteOfTheRoundedPlacesOfTheirFragments(): void
    {
        // bs-budget-2027, page 31: a label of a chart, 6 pixels high, in fragments of one or two characters.
        $line = $this->line($this->word('-203', 146.7, 459.3, 153.2, 476.8));

        $text = $this->match([$line], [$this->fragment('-2', 153, 471, 6), $this->fragment('0', 153, 463, 6), $this->fragment('3', 153, 458, 6)]);

        self::assertSame(['-203'], $this->textsOf($text->words));
        self::assertSame([], $text->unplacedFragmentIndexes);
    }

    public function testFindsATurnedWordWhoseFragmentStartsNearlyTwoPixelsAway(): void
    {
        // bs-budget-2027, page 32: the box ends at 375.4, the fragment starts at 369 + 0.8 * 6 = 373.8.
        $text = $this->match([$this->line($this->word('1949', 211.0, 355.9, 217.4, 375.4))], [$this->fragment('1', 217, 369, 6)]);

        self::assertSame(['1949'], $this->textsOf($text->words));
    }

    public function testMakesNoWordOfAFragmentThatStartsWithTheLastCharacterOfAWord(): void
    {
        // bl-afp-2027-2030, page 34: the source below a chart, cut before the comma.
        $line = $this->line($this->word('BFS,', 419.1, 378.0, 426.7, 390.4), $this->word('Polizeiliche', 419.1, 348.0, 426.7, 376.2));

        $text = $this->match([$line], [$this->fragment('BFS', 425, 384, 8), $this->fragment(', P', 425, 373, 8), $this->fragment('ol', 425, 367, 8)]);

        self::assertSame(['BFS,', 'Polizeiliche'], $this->textsOf($text->words));
    }

    public function testAllowsLargeTextToStartFartherFromItsBoxThanSmallText(): void
    {
        $large = $this->line($this->word('BKB', 100, 100, 140, 160));
        $small = $this->line($this->word('BKB', 200, 100, 214, 160));

        // Both fragments start 4 pixels before their box.
        $text = $this->match([$large, $small], [$this->fragment('BKB', 131, 132, 40), $this->fragment('BKB', 211, 152.8, 14)]);

        self::assertSame([0], $this->lineIndexesOf($text->words));
        self::assertSame([1], $text->unplacedFragmentIndexes);
    }

    public function testKeepsALostTextBehindAWordThatEndsWithTheSameCharacter(): void
    {
        $line = $this->line($this->word('of', 100, 180, 114, 200), $this->word('ice', 100, 140, 114, 160));

        $text = $this->match([$line], [$this->fragment('of', 111, 189, 14), $this->fragment('f', 111, 161.8, 14), $this->fragment('ice', 111, 148.8, 14)]);

        self::assertSame(['of', 'f', 'ice'], $this->textsOf($text->words));
    }

    public function testKeepsALineThatRunsUpWithoutAFragmentAndWithoutAStyle(): void
    {
        $text = $this->match([$this->line($this->word('two', 100, 180, 114, 200), $this->word('words', 100, 140, 114, 176))], []);

        self::assertEquals([
            new RotatedWord('two', 100, 180, 114, 200, TextDirection::QuarterTurnLeft, 0, null),
            new RotatedWord('words', 100, 140, 114, 176, TextDirection::QuarterTurnLeft, 0, null),
        ], $text->words);
    }

    public function testDoesNotTurnALineWhoseWordsStandBesideEachOther(): void
    {
        // de-skript-ulm, page 49: a piece of a large brace and the full stop behind it, which stands higher.
        $line = $this->line($this->word("\u{F8EC}", 136.2, 202.0, 150.5, 212.5), $this->word('.', 152.3, 185.6, 156.8, 200.1));

        self::assertSame([], $this->match([$line], [])->words);
    }

    public function testStylesAWordByTheFirstOfTheFragmentsThatStartInIt(): void
    {
        $line = $this->line($this->word('mixed', 100, 140, 114, 180));

        $text = $this->match([$line], [$this->fragment('xed', 111, 150, 14), $this->fragment('mi', 111, 169, 14, bold: true)]);

        self::assertTrue($text->words[0]->style?->isBold);
    }

    public function testStylesAWordByTheFragmentThatRunsIntoIt(): void
    {
        $line = $this->line($this->word('a', 100, 180, 114, 200), $this->word('b', 100, 160, 114, 176), $this->word('c', 100, 140, 114, 156));

        $text = $this->match([$line], [$this->fragment('a b', 111, 189, 14, bold: true), $this->fragment('c', 111, 145, 14)]);

        self::assertSame([true, true, false], array_map(static fn(RotatedWord $word): ?bool => $word->style?->isBold, $text->words));
    }

    public function testStylesAWordBeforeAllFragmentsByTheNearestOne(): void
    {
        $line = $this->line($this->word('a', 100, 180, 114, 200), $this->word('b', 100, 160, 114, 176), $this->word('c', 100, 140, 114, 156));

        $text = $this->match([$line], [$this->fragment('c', 111, 145, 14), $this->fragment('b', 111, 165, 14, bold: true)]);

        self::assertTrue($text->words[0]->style?->isBold);
    }

    #[DataProvider('fragmentsInNoLine')]
    public function testTellsWhereAFragmentInNoLineStands(TextFragment $fragment, RotatedTextOfPage $expected): void
    {
        self::assertEquals($expected, $this->match([$this->line($this->word('text', 100, 100, 130, 116))], [$fragment]));
    }

    /**
     * @return iterable<string, array{TextFragment, RotatedTextOfPage}>
     */
    public static function fragmentsInNoLine(): iterable
    {
        yield 'left of the page' => [self::fragment('facing page', -40, 300, 14), new RotatedTextOfPage([], [], [0], [])];
        yield 'right of the page' => [self::fragment('facing page', 901, 300, 14), new RotatedTextOfPage([], [], [0], [])];
        yield 'above the page' => [self::fragment('facing page', 300, -20, 14), new RotatedTextOfPage([], [], [0], [])];
        yield 'below the page' => [self::fragment('facing page', 300, 1190, 14), new RotatedTextOfPage([], [], [0], [])];
        yield 'on the page' => [self::fragment('nowhere', 300, 300, 14), new RotatedTextOfPage([], [], [], [0])];
        yield 'inside an upright word' => [self::fragment('x', 115, 100, 16), new RotatedTextOfPage([], [0], [], [])];
        yield 'lower than an upright word begins' => [self::fragment('x', 115, 104, 16), new RotatedTextOfPage([], [], [], [0])];
    }

    #[DataProvider('recordedPages')]
    public function testGivesEveryFragmentOnePlaceAtMost(string $page): void
    {
        $text = $this->matchRecordedPage($page);
        $placed = [...$text->uprightFragmentIndexes, ...$text->outsideFragmentIndexes, ...$text->unplacedFragmentIndexes];

        self::assertSame($placed, array_values(array_unique($placed)));
        self::assertSame([], $text->unplacedFragmentIndexes);
        self::assertSame([], $text->outsideFragmentIndexes);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function recordedPages(): iterable
    {
        foreach (['w9-page-1', 'zp-lebenslauf-page-3', 'bl-afp-2027-2030-page-137', 'de-kindergeld-form-page-1', 'de-skript-ulm-page-7'] as $page) {
            yield $page => [$page];
        }
    }

    private function matchRecordedPage(string $name): RotatedTextOfPage
    {
        $boxes = new WordBoxReader()->readPages((string) file_get_contents(self::fixturePath($name) . '.bbox.xhtml'), 0);
        $page = $this->recordedFragments($name);

        return new RotatedTextMatcher()->match($boxes[0], $page->fragments, $page->width, $page->height);
    }

    private function recordedFragments(string $name): PageFragments
    {
        return FragmentsWithoutWidth::readPages((string) file_get_contents(self::fixturePath($name) . '.xml'))[0];
    }

    private static function fixturePath(string $name): string
    {
        return __DIR__ . '/../../fixtures/word-boxes/' . $name;
    }

    /**
     * @param list<BoxedLine>    $lines
     * @param list<TextFragment> $fragments
     */
    private function match(array $lines, array $fragments): RotatedTextOfPage
    {
        return new RotatedTextMatcher()->match(new PageWordBoxes($lines), $fragments, self::PAGE_WIDTH, self::PAGE_HEIGHT);
    }

    private function line(BoxedWord $firstWord, BoxedWord ...$furtherWords): BoxedLine
    {
        $words = [$firstWord, ...array_values($furtherWords)];

        return new BoxedLine(
            min(array_map(static fn(BoxedWord $word): float => $word->left, $words)),
            min(array_map(static fn(BoxedWord $word): float => $word->top, $words)),
            max(array_map(static fn(BoxedWord $word): float => $word->right, $words)),
            max(array_map(static fn(BoxedWord $word): float => $word->bottom, $words)),
            $words,
        );
    }

    private function word(string $text, float $left, float $top, float $right, float $bottom): BoxedWord
    {
        return new BoxedWord($text, $left, $top, $right, $bottom);
    }

    private static function fragment(string $text, float $left, float $top, float $height, bool $bold = false, bool $spaceBefore = false): TextFragment
    {
        return new TextFragment($text, $spaceBefore, false, $top, $left, $left, $height, 12.0, $bold);
    }

    /**
     * @param array{float, float, float, float} $expected left, top, right and bottom
     */
    private static function assertBox(array $expected, RotatedWord $word): void
    {
        self::assertEqualsWithDelta($expected, [$word->left, $word->top, $word->right, $word->bottom], self::TOLERANCE_IN_PIXELS);
    }

    private function wordWith(string $text, RotatedTextOfPage $page): RotatedWord
    {
        foreach ($page->words as $word) {
            if ($word->text === $text) {
                return $word;
            }
        }

        self::fail('No rotated word ' . $text);
    }

    /**
     * @return list<RotatedWord>
     */
    private function wordsOfLine(int $lineIndex, RotatedTextOfPage $page): array
    {
        return array_values(array_filter($page->words, static fn(RotatedWord $word): bool => $word->lineIndex === $lineIndex));
    }

    /**
     * @param list<RotatedWord> $words
     *
     * @return list<string>
     */
    private function textsOf(array $words): array
    {
        return array_map(static fn(RotatedWord $word): string => $word->text, $words);
    }

    /**
     * @param list<RotatedWord> $words
     *
     * @return list<TextDirection> each direction once
     */
    private function directionsOf(array $words): array
    {
        return array_values(array_unique(array_map(static fn(RotatedWord $word): TextDirection => $word->direction, $words), SORT_REGULAR));
    }

    /**
     * @param list<RotatedWord> $words
     *
     * @return list<int> each index once
     */
    private function lineIndexesOf(array $words): array
    {
        return array_values(array_unique(array_map(static fn(RotatedWord $word): int => $word->lineIndex, $words)));
    }
}
