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

    public function testAWordOfThreeLettersSpacedIsReconciledByThePartsRule(): void
    {
        $difference = (new WordComparison())->compare($this->bag('abc'), $this->bag('a b c'));

        self::assertSame([1, 0, 0], [$difference->split, $difference->lost, $difference->surplus]);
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
