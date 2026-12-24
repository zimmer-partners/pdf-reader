<?php

declare(strict_types=1);

namespace PdfReader\Tests\Unit\Layout;

use PdfReader\Corpus\NarrowFragments;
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
        self::assertEquals(new RotatedTextOfPage([], [0], [], [], [], []), $this->matchRecordedPage('de-skript-ulm-page-7'));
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

        self::assertEquals(new RotatedTextOfPage([], [], [], [], [], []), $text);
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
        self::assertNotNull($text->words[0]->style);
    }

    /**
     * The side tabs of bs-budget-2027 hold a second, upright layer of their text at the edge of the page.
     *
     * @return iterable<string, array{BoxedWord, BoxedWord, TextFragment}>
     */
    public static function uprightWordsBesideATurnedOne(): iterable
    {
        yield 'page 23, a digit' => [new BoxedWord('1', 883.4, 178.8, 889.1, 188.5), new BoxedWord('1', 876.1, 173.9, 885.7, 179.6), self::fragment('1', 884, 172, 10)];
        yield 'the same page with a number as wide as the turned line is thick' => [new BoxedWord('10', 883.4, 178.8, 894.8, 188.5), new BoxedWord('10', 876.1, 168.2, 885.7, 179.6), self::fragment('10', 884, 172, 10)];
        yield 'page 265, a word cut by the edge of the page' => [new BoxedWord('GERIC', 867.1, 767.2, 899.8, 776.9), new BoxedWord('GERICHTE', 876.2, 724.1, 885.9, 777.4), self::fragment('GERICHTE', 884, 770, 10)];
    }

    #[DataProvider('uprightLinesUnderTheStartOfATurnedText')]
    public function testDoesNotTurnAnUprightLineThatIsNotAsThickAsTheFragmentIsHigh(BoxedLine $line, TextFragment $fragment): void
    {
        self::assertSame([], $this->match([$line], [$fragment])->words);
    }

    /**
     * The upright layers of the side tabs of bs-budget-2027, as if pdftotext had no word for the turned layer.
     *
     * @return iterable<string, array{BoxedLine, TextFragment}>
     */
    public static function uprightLinesUnderTheStartOfATurnedText(): iterable
    {
        yield 'narrower' => [self::line(new BoxedWord('1', 883.4, 178.8, 889.1, 188.5)), self::fragment('1', 884, 172, 10)];
        yield 'wider' => [self::line(new BoxedWord('GERIC', 867.1, 767.2, 899.8, 778.4)), self::fragment('GERICHTE', 884, 770, 10)];
        yield 'as thick, but of two words beside each other' => [self::line(new BoxedWord('1', 883.4, 178.8, 888.4, 188.5), new BoxedWord('0', 889.8, 178.8, 894.8, 188.5)), self::fragment('10', 884, 172, 10)];
    }

    public function testDoesNotTurnAnUprightWordAtTheStartOfATurnedLineOfSeveralWords(): void
    {
        $upright = $this->line($this->word('10', 883.4, 178.8, 894.8, 188.5));
        $turned = $this->line($this->word('10', 876.1, 168.2, 885.7, 179.6), $this->word('GERICHTE', 876.1, 110.0, 885.7, 165.4));

        $text = $this->match([$upright, $turned], [$this->fragment('10 GERICHTE', 884, 172, 10)]);

        self::assertSame(['10', 'GERICHTE'], $this->textsOf($text->words));
    }

    public function testDoesNotTurnAnUprightWordBesideATurnedOneThatIsDrawnTwiceInOnePlace(): void
    {
        $upright = $this->line($this->word('10', 883.4, 178.8, 894.8, 188.5));
        $turned = $this->line($this->word('10', 876.1, 168.2, 885.7, 179.6));

        $text = $this->match([$upright, $turned], [$this->fragment('10', 884, 172, 10), $this->fragment('10', 884, 172, 10)]);

        self::assertSame([1], $this->lineIndexesOf($text->words));
    }

    public function testReadsBothLayersOfATabWhoseFragmentsAreNearestToTheSameLayer(): void
    {
        $front = $this->line($this->word('BKB', 834.9, 209.0, 875.6, 266.6));
        $back = $this->line($this->word('BKB', 836.4, 209.3, 877.1, 266.9));

        $text = $this->match([$front, $back], [$this->fragment('BKB', 867, 234.6, 40), $this->fragment('BKB', 868, 234.6, 40)]);

        self::assertSame([0, 1], $this->lineIndexesOf($text->words));
        self::assertNotNull($text->words[0]->style);
        self::assertNotNull($text->words[1]->style);
    }

    public function testDoesNotTurnAWordAtAnUnreadablySmallSpeck(): void
    {
        $word = $this->line($this->word('x', 100, 100, 104, 104));

        self::assertSame([], $this->match([$word], [$this->fragment('x', 101, 97, 4)])->words);
        self::assertCount(1, $this->match([$word], [$this->fragment('x', 101, 96, 5.1)])->words);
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

    public function testReadsALineThatRunsDownWithoutAFragment(): void
    {
        $text = $this->match([$this->line($this->word('two', 100, 140, 114, 160), $this->word('words', 100, 164, 114, 200))], []);

        self::assertSame(['two', 'words'], $this->textsOf($text->words));
        self::assertSame([TextDirection::QuarterTurnRight], $this->directionsOf($text->words));
    }

    /**
     * @param non-empty-list<BoxedWord> $words
     */
    #[DataProvider('linesThatOnlySeemToRunUpOrDown')]
    public function testDoesNotTurnALineWhoseWordsDoNotShareItsEdges(array $words): void
    {
        self::assertSame([], $this->match([$this->line(...$words)], [])->words);
    }

    /**
     * @return iterable<string, array{non-empty-list<BoxedWord>}>
     */
    public static function linesThatOnlySeemToRunUpOrDown(): iterable
    {
        yield 'de-skript-ulm, page 49: a piece of a large brace and the full stop behind it, which stands higher' => [[new BoxedWord("\u{F8EC}", 136.2, 202.0, 150.5, 212.5), new BoxedWord('.', 152.3, 185.6, 156.8, 200.1)]];
        yield '26.0939.01, page 17: a slanted street name' => [[new BoxedWord('g', 493.9, 902.8, 502.4, 905.0), new BoxedWord('Gu', 495.5, 897.1, 505.7, 902.3)]];
        yield 'an operator over its lower limit' => [[new BoxedWord('∑', 100, 100, 118, 116), new BoxedWord('i=1', 102, 118, 116, 126)]];
        yield 'numbers above each other that end at one edge' => [[new BoxedWord('10', 100, 100, 112, 110), new BoxedWord('5', 106, 112, 112, 122)]];
    }

    public function testDoesNotTurnALineWhoseWordsDoNotShareItsEdgesAtAFragmentWithAWidth(): void
    {
        $operatorOverItsLimit = $this->line($this->word('∑', 100, 100, 118, 116), $this->word('i=1', 102, 118, 116, 126));

        self::assertEquals(new RotatedTextOfPage([], [], [], [0], [], []), $this->match([$operatorOverItsLimit], [$this->fragment('HOUSE-CHIMNEY', 102, 87, 16, width: 11)]));
    }

    public function testReadsALineWithASmallerRaisedWordWhenAFragmentConfirmsIt(): void
    {
        $line = $this->line($this->word('text', 100, 180, 114, 200), $this->word('1', 100, 174, 108, 178));

        $text = $this->match([$line], [$this->fragment('text', 111, 189, 14)]);

        self::assertSame(['text', '1'], $this->textsOf($text->words));
    }

    public function testDoesNotReadALineByAFragmentThatStandsBesideIt(): void
    {
        $line = $this->line($this->word('text', 100, 180, 114, 200), $this->word('1', 100, 174, 108, 178));

        self::assertSame([], $this->match([$line], [$this->fragment('text', 211, 189, 14)])->words);
    }

    public function testDoesNotReadALineAgainstTheDirectionOfItsFragment(): void
    {
        // The words run down, the fragment starts at the lower edge, as text that runs up does.
        $line = $this->line($this->word('text', 100, 100, 114, 120), $this->word('1', 100, 124, 108, 130));

        self::assertSame([], $this->match([$line], [$this->fragment('text', 111, 119, 14)])->words);
    }

    public function testKeepsATextFarBeforeTheNextWordAsALostTextInSpiteOfItsSpace(): void
    {
        $line = $this->line($this->word('of', 100, 180, 114, 200), $this->word('ice', 100, 100, 114, 120));

        $text = $this->match([$line], [$this->fragment('of', 111, 189, 14), $this->fragment('f', 111, 158.8, 14, spaceBefore: true)]);

        self::assertSame(['of', 'f', 'ice'], $this->textsOf($text->words));
    }

    public function testGivesAFragmentToTheLineItStartsInAndNotToTheOneThatEndsThere(): void
    {
        $before = $this->line($this->word('a', 100, 180, 114, 200), $this->word('b', 100, 160, 114, 176));
        $after = $this->line($this->word('c', 100, 140, 114, 160.5), $this->word('d', 100, 120, 114, 136));

        $text = $this->match([$before, $after], [$this->fragment('a b', 111, 189, 14), $this->fragment('c d', 111, 147.8, 14, bold: true)]);

        self::assertSame([false, false, true, true], array_map(static fn(RotatedWord $word): ?bool => $word->style?->isBold, $text->words));
    }

    public function testKeepsAFragmentBeforeTheStartOfALineOutOfIt(): void
    {
        $line = $this->line($this->word('two', 100, 180, 114, 200), $this->word('words', 100, 140, 114, 176));

        $text = $this->match([$line], [$this->fragment('x', 111, 194, 14)]);

        self::assertSame([0], $text->unplacedFragmentIndexes);
        self::assertNull($text->words[0]->style);
    }

    public function testMakesNoLostTextOfAFragmentBehindTheEndOfALine(): void
    {
        $line = $this->line($this->word('two', 100, 180, 114, 200), $this->word('words', 100, 140, 114, 176));

        // The fragment starts 5 pixels behind the end of the line, farther than its tolerance without the space.
        $text = $this->match([$line], [$this->fragment('two words', 111, 188.8, 14), $this->fragment('x', 111, 123.8, 14, spaceBefore: true)]);

        self::assertSame(['two', 'words'], $this->textsOf($text->words));
        self::assertSame([1], $text->unplacedFragmentIndexes);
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

    /**
     * @param array{BoxedLine, BoxedLine} $lines
     */
    #[DataProvider('linesThatPdftohtmlJoins')]
    public function testStylesBothLinesOfATextThatPdftohtmlJoins(array $lines, TextFragment $fragment, TextDirection $direction): void
    {
        $text = $this->match($lines, [$fragment]);

        self::assertSame(['First', 'header', 'second', 'line'], $this->textsOf($text->words));
        self::assertSame([$direction], $this->directionsOf($text->words));
        self::assertSame([true, true, true, true], array_map(static fn(RotatedWord $word): ?bool => $word->style?->isBold, $text->words));
        self::assertSame([], $text->unplacedFragmentIndexes);
        self::assertSame([[0, 1]], $text->lineIndexesOfFragments);
    }

    public function testNamesTheLineOfEveryFragmentThatIsAPieceOfOne(): void
    {
        $upright = $this->line($this->word('text', 100, 100, 130, 116));
        $label = $this->line($this->word('Alpha', 102, 200, 116, 240), $this->word('beta', 102, 160, 116, 195));
        $tab = $this->line($this->word('Gamma', 302, 200, 316, 240));

        $text = $this->match([$upright, $label, $tab], [
            $this->fragment('nowhere', 500, 300, 14),
            $this->fragment('Gamma', 313, 229, 14),
            $this->fragment('beta', 113, 184, 14),
            $this->fragment('Alpha', 113, 229, 14),
        ]);

        self::assertSame([1 => [2], 2 => [1], 3 => [1]], $text->lineIndexesOfFragments);
        self::assertSame([1, 1, 2], array_map(static fn(RotatedWord $word): int => $word->lineIndex, $text->words));
        self::assertSame([0], $text->unplacedFragmentIndexes);
    }

    public function testDoesNotTakeAJoinedTextThatStartsInALineOfOneWordForSqueezed(): void
    {
        // The fragment starts in the turned "GERICHTE" and crosses the base line of the line of two words beside it.
        $lineOfOneWord = $this->line($this->word('GERICHTE', 287.1, 690.0, 303.7, 750.0));
        $lineOfTwoWords = $this->line($this->word('second', 302.1, 690.0, 318.7, 750.0), $this->word('line', 302.1, 650.0, 318.7, 684.0));

        $text = $this->match([$lineOfOneWord, $lineOfTwoWords], [$this->fragment('GERICHTE second line', 300, 737, 17, width: 15)]);

        self::assertSame(['second', 'line'], $this->textsOf($text->words));
        self::assertSame([0], $text->unplacedFragmentIndexes);
        self::assertSame([], $text->squeezedFragmentIndexes);
    }

    /**
     * Two lines of 12 points, 10 points apart: pdftohtml joins them to one fragment from the base line of the one to the
     * base line of the other (the places are those of poppler 26.10 for a page made for this purpose).
     *
     * @return iterable<string, array{array{BoxedLine, BoxedLine}, TextFragment, TextDirection}>
     */
    public static function linesThatPdftohtmlJoins(): iterable
    {
        $upperLeft = self::line(new BoxedWord('First', 287.1, 706.0, 303.7, 750.0), new BoxedWord('header', 287.1, 640.0, 303.7, 700.0));
        $lowerLeft = self::line(new BoxedWord('second', 302.1, 690.0, 318.7, 750.0), new BoxedWord('line', 302.1, 650.0, 318.7, 684.0));
        $lowerLeftFartherOut = self::line(new BoxedWord('second', 302.1, 696.0, 318.7, 756.0), new BoxedWord('line', 302.1, 656.0, 318.7, 690.0));
        $upperRight = self::line(new BoxedWord('First', 296.3, 150.0, 312.9, 194.0), new BoxedWord('header', 296.3, 200.0, 312.9, 260.0));
        $lowerRight = self::line(new BoxedWord('second', 281.3, 150.0, 297.9, 210.0), new BoxedWord('line', 281.3, 216.0, 297.9, 250.0));

        yield 'turned left' => [[$upperLeft, $lowerLeft], self::fragment('First header second line', 300, 737, 17, bold: true, width: 15), TextDirection::QuarterTurnLeft];
        yield 'turned left, the second line starts before the first' => [[$upperLeft, $lowerLeftFartherOut], self::fragment('First header second line', 300, 737, 23, bold: true, width: 15), TextDirection::QuarterTurnLeft];
        yield 'turned right, the second line drawn first' => [[$upperRight, $lowerRight], self::fragment('second line First header', 285, 137, 17, bold: true, width: 15), TextDirection::QuarterTurnRight];
    }

    #[DataProvider('linesThatAJoinedTextDoesNotCross')]
    public function testDoesNotStyleALineThatAJoinedTextDoesNotCross(BoxedLine $line, BoxedLine $joined, TextFragment $fragment): void
    {
        $text = $this->match([$line, $joined], [$fragment]);

        self::assertSame([null, null, true, true], array_map(static fn(RotatedWord $word): ?bool => $word->style?->isBold, $text->words));
    }

    /**
     * @return iterable<string, array{BoxedLine, BoxedLine, TextFragment}>
     */
    public static function linesThatAJoinedTextDoesNotCross(): iterable
    {
        $left = [self::line(new BoxedWord('First', 287.1, 706.0, 303.7, 750.0), new BoxedWord('header', 287.1, 640.0, 303.7, 700.0)), self::fragment('First header second line', 300, 737, 17, bold: true, width: 15)];
        $right = [self::line(new BoxedWord('second', 281.3, 150.0, 297.9, 210.0), new BoxedWord('line', 281.3, 216.0, 297.9, 250.0)), self::fragment('second line First header', 285, 137, 17, bold: true, width: 15)];

        yield 'turned left, the next line on the right' => [self::line(new BoxedWord('third', 314.0, 706.0, 330.6, 750.0), new BoxedWord('line', 314.0, 640.0, 330.6, 700.0)), ...$left];
        yield 'turned left, the line before on the left' => [self::line(new BoxedWord('other', 283.0, 706.0, 299.6, 750.0), new BoxedWord('line', 283.0, 640.0, 299.6, 700.0)), ...$left];
        yield 'turned left, a line farther up' => [self::line(new BoxedWord('other', 302.1, 500.0, 318.7, 540.0), new BoxedWord('line', 302.1, 460.0, 318.7, 494.0)), ...$left];
        yield 'turned left, a line that starts 0.7 heights farther up' => [self::line(new BoxedWord('other', 302.1, 694.7, 318.7, 738.7), new BoxedWord('line', 302.1, 654.7, 318.7, 688.7)), ...$left];
        yield 'turned left, a line that ends 0.7 heights farther down' => [self::line(new BoxedWord('other', 302.1, 802.5, 318.7, 842.5), new BoxedWord('line', 302.1, 762.5, 318.7, 796.5)), ...$left];
        yield 'turned left, a line that runs down' => [self::line(new BoxedWord('other', 302.1, 740.0, 318.7, 780.0), new BoxedWord('line', 302.1, 786.0, 318.7, 820.0)), ...$left];
        yield 'turned right, the next line on the right' => [self::line(new BoxedWord('third', 311.3, 150.0, 327.9, 194.0), new BoxedWord('line', 311.3, 200.0, 327.9, 260.0)), ...$right];
        yield 'turned right, the line before on the left' => [self::line(new BoxedWord('other', 270.0, 150.0, 286.6, 194.0), new BoxedWord('line', 270.0, 200.0, 286.6, 260.0)), ...$right];
    }

    public function testDoesNotTurnAWordOfOneLineAtAFragmentWithAWidth(): void
    {
        $line = $this->line($this->word('GERICHTE', 876.2, 724.1, 885.9, 777.4));

        self::assertEquals(new RotatedTextOfPage([], [], [], [0], [], []), $this->match([$line], [$this->fragment('GERICHTE', 884, 770, 10, width: 1)]));
    }

    public function testKeepsAFragmentWithAWidthOutOfALineOfOneWord(): void
    {
        $line = $this->line($this->word('GERICHTE', 876.2, 724.1, 885.9, 777.4));

        $text = $this->match([$line], [$this->fragment('GERICHTE', 884, 770, 10), $this->fragment('GERICHTE', 884, 770, 10, width: 1)]);

        self::assertSame(['GERICHTE'], $this->textsOf($text->words));
        self::assertSame([1], $text->unplacedFragmentIndexes);
    }

    public function testTakesTheNameOfAGlyphThatIsLargerThanTheTextBesideItForSqueezed(): void
    {
        // awesome-coverletter, page 1: the icon before the address of the homepage.
        $line = $this->line($this->word('homepage: www.posquit0.com', 586.9, 114.8, 688.0, 126.7));

        self::assertEquals(new RotatedTextOfPage([], [], [], [], [0], []), $this->match([$line], [$this->fragment('HOUSE-CHIMNEY', 587, 107, 20, width: 11)]));
    }

    public function testDoesNotTakeATextThatStartsInAWordTurnedToTheRightForSqueezed(): void
    {
        $line = $this->line($this->word('GERICHTE', 281.3, 150.0, 297.9, 210.0));

        self::assertEquals(new RotatedTextOfPage([], [], [], [0], [], []), $this->match([$line], [$this->fragment('GERICHTE second line', 285, 137, 17, width: 15)]));
    }

    /**
     * @param list<BoxedLine> $lines
     */
    #[DataProvider('joinedTextsThatStartInAShortTurnedWord')]
    public function testDoesNotTakeAJoinedTextThatStartsInAShortTurnedWordForSqueezed(array $lines, TextFragment $fragment): void
    {
        $text = $this->match($lines, [$fragment]);

        self::assertSame([], $text->squeezedFragmentIndexes);
        self::assertSame([0], $text->unplacedFragmentIndexes);
    }

    /**
     * The first word is no longer than its letters are high, so its box fits into the height of the fragment.
     *
     * @return iterable<string, array{list<BoxedLine>, TextFragment}>
     */
    public static function joinedTextsThatStartInAShortTurnedWord(): iterable
    {
        $shortWord = self::line(new BoxedWord('in', 287.1, 739.0, 303.7, 750.0));
        $lineWithARaisedNumber = self::line(new BoxedWord('a', 100.0, 192.0, 114.0, 200.0), new BoxedWord('text', 100.0, 165.0, 114.0, 188.0), new BoxedWord('1', 100.0, 158.0, 108.0, 162.0));

        yield 'beside a line of several words' => [
            [$shortWord, self::line(new BoxedWord('second', 302.1, 690.0, 318.7, 750.0), new BoxedWord('line', 302.1, 650.0, 318.7, 684.0))],
            self::fragment('in second line', 300, 737, 17, width: 15),
        ];
        yield 'beside a line of one long word' => [
            [$shortWord, self::line(new BoxedWord('Bruttolohnanteilen', 302.1, 600.0, 318.7, 750.0))],
            self::fragment('in Bruttolohnanteilen', 300, 737, 17, width: 15),
        ];
        yield 'in a line of several words that do not share its edges' => [
            [$lineWithARaisedNumber, self::line(new BoxedWord('second', 115.0, 150.0, 129.0, 200.0), new BoxedWord('line', 115.0, 118.0, 129.0, 145.0))],
            self::fragment('a text1 second line', 111, 189, 14, width: 15),
        ];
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
        yield 'left of the page' => [self::fragment('facing page', -40, 300, 14), new RotatedTextOfPage([], [], [0], [], [], [])];
        yield 'right of the page' => [self::fragment('facing page', 901, 300, 14), new RotatedTextOfPage([], [], [0], [], [], [])];
        yield 'above the page' => [self::fragment('facing page', 300, -20, 14), new RotatedTextOfPage([], [], [0], [], [], [])];
        yield 'below the page' => [self::fragment('facing page', 300, 1190, 14), new RotatedTextOfPage([], [], [0], [], [], [])];
        yield 'on the page' => [self::fragment('nowhere', 300, 300, 14), new RotatedTextOfPage([], [], [], [0], [], [])];
        yield 'inside an upright word' => [self::fragment('x', 115, 100, 16), new RotatedTextOfPage([], [0], [], [], [], [])];
        yield 'a letter with combining marks inside an upright word' => [self::fragment("a\u{0323}\u{0302}", 115, 100, 16), new RotatedTextOfPage([], [0], [], [], [], [])];
        yield 'several letters inside an upright word' => [self::fragment('Umsatz in Mio.', 115, 100, 16), new RotatedTextOfPage([], [], [], [0], [], [])];
        yield 'with a negative width inside an upright word' => [self::fragment('x', 115, 100, 16, width: -10), new RotatedTextOfPage([], [], [], [0], [], [])];
        yield 'as high as an upright word but beside it' => [self::fragment('x', 132, 100, 16), new RotatedTextOfPage([], [], [], [0], [], [])];
        yield 'far too narrow and on no word' => [self::fragment('HOUSE-CHIMNEY', 300, 300, 20, width: 11), new RotatedTextOfPage([], [], [], [0], [], [])];
        yield 'far too narrow, an upright word begins above it' => [self::fragment('HOUSE-CHIMNEY', 110, 102, 20, width: 11), new RotatedTextOfPage([], [], [], [0], [], [])];
        yield 'far too narrow, an upright word ends below it' => [self::fragment('HOUSE-CHIMNEY', 110, 94, 20, width: 11), new RotatedTextOfPage([], [], [], [0], [], [])];
        yield 'far too narrow, starts before an upright word of its height' => [self::fragment('HOUSE-CHIMNEY', 95, 98, 20, width: 11), new RotatedTextOfPage([], [], [], [0], [], [])];
        yield 'far too narrow, beside an upright word of its height' => [self::fragment('HOUSE-CHIMNEY', 132, 98, 20, width: 11), new RotatedTextOfPage([], [], [], [0], [], [])];
        yield 'squeezed over an upright word' => [self::fragment('HOUSE-CHIMNEY', 110, 98, 20, width: 11), new RotatedTextOfPage([], [], [], [], [0], [])];
        yield 'squeezed and outside the page' => [self::fragment('HOUSE-CHIMNEY', 901, 300, 20, width: 11), new RotatedTextOfPage([], [], [0], [], [], [])];
        yield 'lower than an upright word begins' => [self::fragment('x', 115, 104, 16), new RotatedTextOfPage([], [], [], [0], [], [])];
    }

    public function testTakesACharacterOfAnUprightWordForUprightAlsoWhereItStandsOutsideThePage(): void
    {
        $text = $this->match([$this->line($this->word('text', 880, 100, 930, 116))], [$this->fragment('x', 905, 100, 16)]);

        self::assertEquals(new RotatedTextOfPage([], [0], [], [], [], []), $text);
    }

    #[DataProvider('recordedPages')]
    public function testGivesEveryFragmentOnePlace(string $page): void
    {
        $text = $this->matchRecordedPage($page);
        $placed = [
            ...$text->uprightFragmentIndexes,
            ...$text->outsideFragmentIndexes,
            ...$text->unplacedFragmentIndexes,
            ...$text->squeezedFragmentIndexes,
            ...array_keys($text->lineIndexesOfFragments),
        ];
        sort($placed);

        self::assertSame(array_keys($this->recordedFragments($page)->fragments), $placed);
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
        return NarrowFragments::readPages((string) file_get_contents(self::fixturePath($name) . '.xml'))[0];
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

    private static function line(BoxedWord $firstWord, BoxedWord ...$furtherWords): BoxedLine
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

    private static function fragment(string $text, float $left, float $top, float $height, bool $bold = false, bool $spaceBefore = false, float $width = 0.0): TextFragment
    {
        return new TextFragment($text, $spaceBefore, false, $top, $left, $left + $width, $height, 12.0, $bold);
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
