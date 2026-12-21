<?php

declare(strict_types=1);

namespace PdfReader\Tests\Unit\Completeness;

use PdfReader\Completeness\WordBag;
use PdfReader\Completeness\WordComparison;
use PHPUnit\Framework\TestCase;

final class WordComparisonTest extends TestCase
{
    public function testEqualBagsLoseNothing(): void
    {
        $difference = (new WordComparison())->compare($this->bag('Der Rat tagt'), $this->bag('tagt Der Rat'));

        self::assertSame([3, 0, 0, 0, 0], [$difference->found, $difference->joined, $difference->split, $difference->lost, $difference->surplus]);
    }

    public function testAWordThatIsRarerIsLostThatOften(): void
    {
        $difference = (new WordComparison())->compare($this->bag('Lohn Lohn Lohn', 'Lohn'), $this->bag('Lohn Lohn'));

        self::assertSame(2, $difference->lost);
        self::assertSame(['Lohn' => 2], $difference->lostWords);
    }

    public function testAHyphenatedWordThatWasJoinedIsNotLost(): void
    {
        $difference = (new WordComparison())->compare($this->bag("Aus-\nschuss tagt"), $this->bag('Ausschuss tagt'));

        self::assertSame([1, 2, 0, 0, 0], [$difference->found, $difference->joined, $difference->split, $difference->lost, $difference->surplus]);
    }

    public function testAWordCutIntoPiecesIsSplitNotLost(): void
    {
        $difference = (new WordComparison())->compare($this->bag("f\u{00FC}r Ausschuss"), $this->bag("f\u{00A8}ur Aus schuss"));

        self::assertSame([0, 0, 2, 0, 0], [$difference->found, $difference->joined, $difference->split, $difference->lost, $difference->surplus]);
    }

    public function testThreePartsAreReconciledFourAreNot(): void
    {
        $three = (new WordComparison())->compare($this->bag('abcdef'), $this->bag('ab cd ef'));
        $four = (new WordComparison())->compare($this->bag('abcdefgh'), $this->bag('ab cd ef gh'));

        self::assertSame(1, $three->split);
        self::assertSame([1, 4], [$four->lost, $four->surplus]);
    }

    public function testThreeJoinedWordsAreReconciled(): void
    {
        $difference = (new WordComparison())->compare($this->bag('Bau und Verkehr'), $this->bag('BauundVerkehr'));

        self::assertSame([3, 0, 0], [$difference->joined, $difference->lost, $difference->surplus]);
    }

    public function testTheSamePartTwiceNeedsItTwice(): void
    {
        $difference = (new WordComparison())->compare($this->bag('ha ha'), $this->bag('haha'));
        $once = (new WordComparison())->compare($this->bag('ha'), $this->bag('haha'));

        self::assertSame(2, $difference->joined);
        self::assertSame([1, 1], [$once->lost, $once->surplus]);
    }

    public function testAJoinedWordThatOccursTwiceTakesItsPartsTwice(): void
    {
        $difference = (new WordComparison())->compare($this->bag('Aus schuss Aus schuss Aus'), $this->bag('Ausschuss Ausschuss'));

        self::assertSame([4, 1, 0], [$difference->joined, $difference->lost, $difference->surplus]);
        self::assertSame(['Aus' => 1], $difference->lostWords);
    }

    public function testCaseIsNotReconciled(): void
    {
        $difference = (new WordComparison())->compare($this->bag('aus schuss'), $this->bag('Ausschuss'));

        self::assertSame([0, 2, 1], [$difference->joined, $difference->lost, $difference->surplus]);
    }

    public function testSurplusWordsAreCounted(): void
    {
        $difference = (new WordComparison())->compare($this->bag('Leitsatz'), $this->bag('Leitsatz Leitsatz neu'));

        self::assertSame(2, $difference->surplus);
        self::assertSame(['Leitsatz' => 1, 'neu' => 1], $difference->surplusWords);
    }

    public function testALostWordIsOnThePageWithTheShortfall(): void
    {
        $earlier = WordBag::fromTexts([1 => 'Lohn Stufe', 2 => 'Lohn Stufe', 3 => 'Lohn']);
        $later = WordBag::fromTexts([1 => 'Lohn Stufe', 3 => 'Lohn']);

        $difference = (new WordComparison())->compare($earlier, $later);

        self::assertSame([2 => ['Lohn' => 1, 'Stufe' => 1]], $difference->lostByPage);
    }

    public function testTheLargestShortfallTakesALostWordFirst(): void
    {
        // The later state holds the word on another page, so the earlier pages all fall short.
        $earlier = WordBag::fromTexts([1 => 'Lohn', 2 => 'Lohn Lohn', 4 => 'Lohn']);
        $later = WordBag::fromTexts([3 => 'Lohn Lohn']);

        $difference = (new WordComparison())->compare($earlier, $later);

        self::assertSame([2 => ['Lohn' => 2]], $difference->lostByPage);
    }

    public function testEqualShortfallsGoToTheEarlierPage(): void
    {
        $earlier = WordBag::fromTexts([2 => 'Lohn', 1 => 'Lohn']);
        $later = WordBag::fromTexts([3 => 'Lohn']);

        self::assertSame([1 => ['Lohn' => 1]], (new WordComparison())->compare($earlier, $later)->lostByPage);
    }

    public function testEveryEarlierWordIsInExactlyOneNumber(): void
    {
        $earlier = $this->bag("Aus-\nschuss f\u{00FC}r Lohn Lohn 2024", 'Der Rat');
        $later = $this->bag("Ausschuss f\u{00A8}ur Lohn Rat neu");

        $difference = (new WordComparison())->compare($earlier, $later);

        self::assertSame($earlier->total(), $difference->found + $difference->joined + $difference->split + $difference->lost);
    }

    public function testEveryEarlierWordIsInExactlyOneNumberWithALetterSpacedWord(): void
    {
        $earlier = $this->bag("unver\u{00E4}ndert Lohn f\u{00FC}r Ausschuss", 'abc');
        $later = $this->bag("u n v e r \u{00E4} n d e r t f\u{00A8}ur Aus schuss a b c x y");

        $difference = (new WordComparison())->compare($earlier, $later);

        self::assertSame($earlier->total(), $difference->found + $difference->joined + $difference->split + $difference->lost);
    }

    public function testALetterSpacedWordIsSplitNotLost(): void
    {
        $difference = (new WordComparison())->compare($this->bag("Text unver\u{00E4}ndert"), $this->bag("Text u n v e r \u{00E4} n d e r t"));

        self::assertSame([1, 0, 1, 0, 0], [$difference->found, $difference->joined, $difference->split, $difference->lost, $difference->surplus]);
    }

    public function testALetterSpacedWordWithALetterMissingIsLostAndItsLettersStay(): void
    {
        $difference = (new WordComparison())->compare($this->bag("unver\u{00E4}ndert"), $this->bag("u n v e r \u{00E4} n d e r"));

        self::assertSame([0, 1, 10], [$difference->split, $difference->lost, $difference->surplus]);
        self::assertSame(["unver\u{00E4}ndert" => 1], $difference->lostWords);
    }

    public function testAWordOfThreeLettersSpacedIsLost(): void
    {
        // Single letters only: the cuts allow one part of a single character, and the spaced rule needs four letters.
        $difference = (new WordComparison())->compare($this->bag('abc'), $this->bag('a b c'));

        self::assertSame([0, 1, 3], [$difference->split, $difference->lost, $difference->surplus]);
    }

    public function testAWordOfTwoSingleLettersIsNotReconciled(): void
    {
        $split = (new WordComparison())->compare($this->bag('zu'), $this->bag('z u'));
        $joined = (new WordComparison())->compare($this->bag('z u'), $this->bag('zu'));

        self::assertSame([0, 1, 2], [$split->split, $split->lost, $split->surplus]);
        self::assertSame([0, 2, 1], [$joined->joined, $joined->lost, $joined->surplus]);
    }

    public function testACutWithOneSingleCharacterIsReconciled(): void
    {
        $difference = (new WordComparison())->compare($this->bag('abcd'), $this->bag('a bc d'));
        $one = (new WordComparison())->compare($this->bag('abcd'), $this->bag('a bcd'));

        self::assertSame([0, 1, 3], [$difference->split, $difference->lost, $difference->surplus]);
        self::assertSame([1, 0, 0], [$one->split, $one->lost, $one->surplus]);
    }

    public function testASpacedWordOfThreeLettersIsNotReconciledOneOfFourIs(): void
    {
        $three = (new WordComparison())->compare($this->bag('Rat'), $this->bag('R a t'));
        $four = (new WordComparison())->compare($this->bag('Rate'), $this->bag('R a t e'));

        self::assertSame([0, 1, 3], [$three->split, $three->lost, $three->surplus]);
        self::assertSame([1, 0, 0], [$four->split, $four->lost, $four->surplus]);
    }

    public function testASpacedNumberIsNotReconciledByItsDigits(): void
    {
        $difference = (new WordComparison())->compare($this->bag('1234'), $this->bag('1 2 3 4'));

        self::assertSame([0, 1, 4], [$difference->split, $difference->lost, $difference->surplus]);
    }

    public function testASpacedWordWhoseLettersStandOnItsPageIsSplit(): void
    {
        $difference = (new WordComparison())->compare($this->bag('Text', 'Rente'), $this->bag('Text', 'R e n t e'));

        self::assertSame([1, 0, 1, 0, 0], [$difference->found, $difference->joined, $difference->split, $difference->lost, $difference->surplus]);
    }

    public function testASpacedWordWhoseLettersStandOnAnotherPageIsLost(): void
    {
        $difference = (new WordComparison())->compare($this->bag('Rente', 'Text'), $this->bag('', 'Text R e n t e'));

        self::assertSame([0, 1, 5], [$difference->split, $difference->lost, $difference->surplus]);
        self::assertSame([1 => ['Rente' => 1]], $difference->lostByPage);
    }

    public function testASpacedWordOnAnUnknownPageTakesOnlyLettersOfAnUnknownPage(): void
    {
        $earlier = WordBag::fromPages([0 => ['Rente'], 1 => ['Rente']]);
        $later = WordBag::fromPages([0 => ['R', 'e', 'n', 't', 'e'], 2 => ['R', 'e', 'n', 't', 'e']]);

        $difference = (new WordComparison())->compare($earlier, $later);

        self::assertSame([1, 1, 5], [$difference->split, $difference->lost, $difference->surplus]);
        self::assertSame([1 => ['Rente' => 1]], $difference->lostByPage);
    }

    public function testALongerSpacedWordTakesItsLettersBeforeAShorterOneThatTheyAlsoSpell(): void
    {
        // A running header word "rate" missing on the page would otherwise take the letters of the spaced "Gerate".
        $difference = (new WordComparison())->compare($this->bag('rate Gerate'), $this->bag('G e r a t e'));

        self::assertSame([1, 1, 0], [$difference->split, $difference->lost, $difference->surplus]);
        self::assertSame(['rate' => 1], $difference->lostWords);
    }

    public function testTwoSpacedWordsOnTwoPagesTakeTheLettersOfTheirOwnPage(): void
    {
        $difference = (new WordComparison())->compare($this->bag('rente', 'ernte'), $this->bag('r e n t e', 'e r n t e x'));

        self::assertSame([2, 0, 1], [$difference->split, $difference->lost, $difference->surplus]);
        self::assertSame(['x' => 1], $difference->surplusWords);
    }

    public function testASpacedWordIsLostOnThePageWhoseLettersAreMissing(): void
    {
        $difference = (new WordComparison())->compare($this->bag('rente', 'rente'), $this->bag('r e n t e', 'r e n t'));

        self::assertSame([1, 1, 4], [$difference->split, $difference->lost, $difference->surplus]);
        self::assertSame([2 => ['rente' => 1]], $difference->lostByPage);
    }

    public function testEveryEarlierWordIsInExactlyOneNumberWithSpacedWordsOnSeveralPages(): void
    {
        $earlier = $this->bag('Rente Lohn', "unver\u{00E4}ndert Rente", 'Rente');
        $later = $this->bag('R e n t e', "u n v e r a n d e r t Lohn", 'R e n t e R e n t e');

        $difference = (new WordComparison())->compare($earlier, $later);

        self::assertSame($earlier->total(), $difference->found + $difference->joined + $difference->split + $difference->lost);
        self::assertSame([3, 1, 5], [$difference->split, $difference->lost, $difference->surplus]);
    }

    public function testEachLetterOfASpacedWordNeedsAnOpenLetter(): void
    {
        $difference = (new WordComparison())->compare($this->bag('Rente Rente'), $this->bag('R e n t e'));

        self::assertSame([1, 1, 0], [$difference->split, $difference->lost, $difference->surplus]);
    }

    public function testWordsOfDigitsKeepTheirText(): void
    {
        $difference = (new WordComparison())->compare($this->bag('2024 2025'), $this->bag('2024'));

        self::assertSame(['2025' => 1], $difference->lostWords);
        self::assertSame('2025', (string) array_key_first($difference->lostWords));
    }

    public function testANumberCutApartIsNotReconciled(): void
    {
        $difference = (new WordComparison())->compare($this->bag('120000'), $this->bag('120 000'));

        self::assertSame([0, 1, 2], [$difference->split, $difference->lost, $difference->surplus]);
    }

    public function testNumbersGluedTogetherAreNotReconciled(): void
    {
        $difference = (new WordComparison())->compare($this->bag('20 24'), $this->bag('2024'));

        self::assertSame([0, 2, 1], [$difference->joined, $difference->lost, $difference->surplus]);
    }

    public function testUnrelatedNumbersDoNotMatchByChance(): void
    {
        $difference = (new WordComparison())->compare($this->bag('20 24 7 7'), $this->bag('2024 77'));

        self::assertSame([0, 4, 2], [$difference->joined, $difference->lost, $difference->surplus]);
    }

    public function testADigitGluedToLettersIsReconciled(): void
    {
        $difference = (new WordComparison())->compare($this->bag('1 er'), $this->bag('1er'));

        self::assertSame([2, 0, 0], [$difference->joined, $difference->lost, $difference->surplus]);
    }

    public function testAWordCutBeforeItsDigitIsReconciled(): void
    {
        $difference = (new WordComparison())->compare($this->bag('Statistik3'), $this->bag('Statistik 3'));

        self::assertSame([1, 0, 0], [$difference->split, $difference->lost, $difference->surplus]);
    }

    public function testAWordLongerThanTheLimitIsNotReconciled(): void
    {
        $tooLong = $this->wordOfLength(WordComparison::MAX_LENGTH_OF_A_RESHAPED_WORD + 1);
        $difference = (new WordComparison())->compare($this->bag($tooLong), $this->bag(substr($tooLong, 0, 50) . ' ' . substr($tooLong, 50)));

        self::assertSame([0, 1, 2], [$difference->split, $difference->lost, $difference->surplus]);
    }

    public function testAWordAsLongAsTheLimitIsReconciled(): void
    {
        $longest = $this->wordOfLength(WordComparison::MAX_LENGTH_OF_A_RESHAPED_WORD);
        $difference = (new WordComparison())->compare($this->bag(substr($longest, 0, 50) . ' ' . substr($longest, 50)), $this->bag($longest));

        self::assertSame([2, 0, 0], [$difference->joined, $difference->lost, $difference->surplus]);
    }

    public function testTheOrderOfTheWordsDoesNotChangeTheResult(): void
    {
        // Three spaced words of one length compete for the same letters: who takes them first must not depend on the
        // order the document holds them in (abcd first leaves 2 lost, abef and cdgh first only 1).
        $one = (new WordComparison())->compare($this->bag('abcd abef cdgh', 'Rat'), $this->bag('a b c d e f g h', 'R at'));
        $other = (new WordComparison())->compare($this->bag('cdgh abef abcd', 'Rat'), $this->bag('h g f e d c b a', 'at R'));

        self::assertSame(get_object_vars($one), get_object_vars($other));
    }

    public function testTwoWholesThatCompeteForOnePieceGiveTheSameResultInEitherOrder(): void
    {
        // "anbau" and "bauteil" both need the one "bau": which whole takes it must not depend on the order.
        $one = (new WordComparison())->compare($this->bag('an bau teil'), $this->bag('anbau bauteil'));
        $other = (new WordComparison())->compare($this->bag('teil bau an'), $this->bag('bauteil anbau'));

        self::assertSame(get_object_vars($one), get_object_vars($other));
    }

    private function wordOfLength(int $length): string
    {
        return substr(str_repeat('abcdefghij', intdiv($length, 10) + 1), 0, $length);
    }

    private function bag(string ...$pageTexts): WordBag
    {
        $textByPage = [];

        foreach (array_values($pageTexts) as $index => $text) {
            $textByPage[$index + 1] = $text;
        }

        return WordBag::fromTexts($textByPage);
    }
}
