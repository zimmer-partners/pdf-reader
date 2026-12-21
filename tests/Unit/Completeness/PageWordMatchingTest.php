<?php

declare(strict_types=1);

namespace PdfReader\Tests\Unit\Completeness;

use PdfReader\Completeness\PageWordMatching;
use PdfReader\Completeness\WordBag;
use PHPUnit\Framework\TestCase;

final class PageWordMatchingTest extends TestCase
{
    public function testTheOrderOfTheWordsDoesNotChangeTheResult(): void
    {
        $one = (new PageWordMatching())->compare(WordBag::fromTexts([1 => 'Zug Antrag Bern', 2 => 'Rat Wahl']), WordBag::fromTexts([1 => 'Tisch Bank', 2 => 'Rat']));
        $other = (new PageWordMatching())->compare(WordBag::fromTexts([1 => 'Bern Antrag Zug', 2 => 'Wahl Rat']), WordBag::fromTexts([1 => 'Bank Tisch', 2 => 'Rat']));

        self::assertSame(get_object_vars($one), get_object_vars($other));
    }

    public function testFindsAWordOnItsOwnPage(): void
    {
        $difference = (new PageWordMatching())->compare(WordBag::fromTexts([1 => 'Antrag Kommission']), WordBag::fromTexts([1 => 'Antrag Kommission']));

        self::assertSame([2, 0, 0, 0, 0], [$difference->found, $difference->joined, $difference->split, $difference->lost, $difference->surplus]);
    }

    public function testDoesNotFindAWordTwoPagesAway(): void
    {
        $difference = (new PageWordMatching())->compare(WordBag::fromTexts([1 => 'Antrag', 3 => '']), WordBag::fromTexts([3 => 'Antrag']));

        self::assertSame(1, $difference->lost);
        self::assertSame([1 => ['Antrag' => 1]], $difference->lostByPage);
        self::assertSame(1, $difference->surplus);
        self::assertSame(['Antrag' => 1], $difference->surplusWords);
    }

    public function testFindsAWordOnTheNeighbouringPage(): void
    {
        $difference = (new PageWordMatching())->compare(WordBag::fromTexts([1 => 'Ende', 2 => 'Absatzes']), WordBag::fromTexts([1 => 'Ende Absatzes']));

        self::assertSame([2, 0], [$difference->found, $difference->lost]);
    }

    public function testTakesTheOwnPageBeforeTheNeighbour(): void
    {
        // "der" is missing once on page 2; page 2 holds it, page 1 holds a surplus one that must stay surplus there.
        $difference = (new PageWordMatching())->compare(WordBag::fromTexts([1 => 'Text', 2 => 'der']), WordBag::fromTexts([1 => 'Text der', 2 => 'der']));

        self::assertSame([2, 0, 1], [$difference->found, $difference->lost, $difference->surplus]);
    }

    public function testMatchesAsManyWordsAsTheNeighbouringPagesAllow(): void
    {
        // A paragraph that starts on page 1 holds the "de" of page 2, one that starts on page 2 the "de" of page 3. Taking
        // the "de" of page 2 for page 2 first would leave page 3 without one and page 1 with a surplus one.
        $difference = (new PageWordMatching())->compare(WordBag::fromTexts([1 => 'a', 2 => 'de', 3 => 'de']), WordBag::fromTexts([1 => 'a de', 2 => 'de']));

        self::assertSame([3, 0, 0], [$difference->found, $difference->lost, $difference->surplus]);
    }

    public function testFindsWordsOfABlockWithoutPage(): void
    {
        $difference = (new PageWordMatching())->compare(WordBag::fromTexts([1 => 'Erster', 7 => 'Siebter']), WordBag::fromTexts([0 => 'Erster Siebter']));

        self::assertSame([2, 0], [$difference->found, $difference->lost]);
    }

    public function testJoinsAWordHyphenatedOverAPageBreak(): void
    {
        // The splitter drops the hyphen: the earlier words are "Der", "Aus" on page 1 and "schuss", "tagt" on page 2, so
        // the two pieces "Aus" and "schuss" count as joined into "Ausschuss".
        $difference = (new PageWordMatching())->compare(WordBag::fromTexts([1 => 'Der Aus-', 2 => 'schuss tagt']), WordBag::fromTexts([1 => 'Der Ausschuss tagt']));

        self::assertSame(0, $difference->lost);
        self::assertSame(2, $difference->joined);
        self::assertSame(2, $difference->found);
        self::assertSame(0, $difference->surplus);
    }

    public function testDoesNotSpellAWordWithLettersOfAFarPage(): void
    {
        $difference = (new PageWordMatching())->compare(WordBag::fromTexts([1 => 'Rente', 5 => '']), WordBag::fromTexts([5 => 'R e n t e']));

        self::assertSame(1, $difference->lost);
    }

    public function testSpellsAWordWithTheLettersOfItsOwnPage(): void
    {
        $difference = (new PageWordMatching())->compare(WordBag::fromTexts([2 => 'Rente']), WordBag::fromTexts([2 => 'R e n t e']));

        self::assertSame([0, 1, 0], [$difference->lost, $difference->split, $difference->surplus]);
    }

    public function testDoesNotJoinAPieceWithAWordTwoPagesAway(): void
    {
        // "schuss" is open on page 3 and "Ausschuss" on page 1: page 3 is no neighbour of page 1, so "Aus" alone does
        // not make the whole and both pieces are lost.
        $difference = (new PageWordMatching())->compare(WordBag::fromTexts([1 => 'Aus', 3 => 'schuss']), WordBag::fromTexts([1 => 'Ausschuss']));

        self::assertSame([0, 2, 1], [$difference->joined, $difference->lost, $difference->surplus]);
        self::assertSame([1 => ['Aus' => 1], 3 => ['schuss' => 1]], $difference->lostByPage);
    }

    public function testAWordTwoPagesAwayIsNoMatchInTheReshapedStep(): void
    {
        // "Antrag" of page 3 must not be found in the surplus of page 1 when page 2 is reshaped (pages 2 and 3 against 1 to 3).
        $difference = (new PageWordMatching())->compare(WordBag::fromTexts([1 => '', 2 => 'Ausschuss', 3 => 'Antrag']), WordBag::fromTexts([1 => 'Antrag', 2 => 'Aus schuss']));

        self::assertSame([0, 1, 1], [$difference->found, $difference->split, $difference->lost]);
        self::assertSame([3 => ['Antrag' => 1]], $difference->lostByPage);
    }

    public function testAWordTwoPagesAwayIsNoMatchInTheReshapedStepWhenThePageBeforeHoldsItMoreOften(): void
    {
        // Page 1 holds "Antrag" twice, page 3 misses it once: none of the two may stand in for it.
        $difference = (new PageWordMatching())->compare(WordBag::fromTexts([1 => '', 2 => 'Ausschuss', 3 => 'Antrag']), WordBag::fromTexts([1 => 'Antrag Antrag', 2 => 'Aus schuss']));

        self::assertSame([0, 1, 1, 2], [$difference->found, $difference->split, $difference->lost, $difference->surplus]);
    }

    public function testAWholeWordIsNotSplitIntoPiecesTwoPagesBefore(): void
    {
        // "Ausschuss" of page 3 and the pieces "Aus" and "schuss" of page 1 are two pages apart.
        $difference = (new PageWordMatching())->compare(WordBag::fromTexts([1 => 'a', 2 => 'x', 3 => 'Ausschuss']), WordBag::fromTexts([1 => 'a Aus schuss', 2 => 'x']));

        self::assertSame([0, 1, 2], [$difference->split, $difference->lost, $difference->surplus]);
    }

    public function testPiecesAreNotJoinedIntoAWholeTwoPagesBefore(): void
    {
        $difference = (new PageWordMatching())->compare(WordBag::fromTexts([1 => 'a', 2 => 'x', 3 => 'Aus schuss']), WordBag::fromTexts([1 => 'a Ausschuss', 2 => 'x']));

        self::assertSame([0, 2, 1], [$difference->joined, $difference->lost, $difference->surplus]);
    }

    public function testAWholeWordIsSplitIntoPiecesOnThePageAfter(): void
    {
        $difference = (new PageWordMatching())->compare(WordBag::fromTexts([1 => 'Ausschuss']), WordBag::fromTexts([2 => 'Aus schuss']));

        self::assertSame([1, 0], [$difference->split, $difference->lost]);
    }

    public function testAWholeWordIsSplitIntoPiecesOnThePageBefore(): void
    {
        $difference = (new PageWordMatching())->compare(WordBag::fromTexts([2 => 'Ausschuss']), WordBag::fromTexts([1 => 'Aus schuss']));

        self::assertSame([1, 0], [$difference->split, $difference->lost]);
    }

    public function testAWholeWordIsSplitIntoPiecesOfABlockWithoutPage(): void
    {
        $difference = (new PageWordMatching())->compare(WordBag::fromTexts([3 => 'Ausschuss']), WordBag::fromTexts([0 => 'Aus schuss']));

        self::assertSame([1, 0], [$difference->split, $difference->lost]);
    }

    public function testPiecesAreJoinedIntoAWholeOfABlockWithoutPage(): void
    {
        $difference = (new PageWordMatching())->compare(WordBag::fromTexts([2 => 'Aus schuss']), WordBag::fromTexts([0 => 'Ausschuss Fremd']));

        self::assertSame([2, 0, 1], [$difference->joined, $difference->lost, $difference->surplus]);
    }

    public function testAWordIsSpelledWithTheLettersOfABlockWithoutPage(): void
    {
        // The plain path: every word is on page 0, so the letters must count on the page of the missing word.
        $difference = (new PageWordMatching())->compare(WordBag::fromTexts([4 => 'Rente']), WordBag::fromTexts([0 => 'R e n t e']));

        self::assertSame([1, 0, 0], [$difference->split, $difference->lost, $difference->surplus]);
    }

    public function testAReshapedWordWithoutPageIsReconciledWithAnyPage(): void
    {
        $difference = (new PageWordMatching())->compare(WordBag::fromTexts([0 => 'Ausschuss']), WordBag::fromTexts([5 => 'Aus schuss']));

        self::assertSame([1, 0], [$difference->split, $difference->lost]);
    }

    public function testAWordWithoutPageMayBeFoundOnAnyPage(): void
    {
        $difference = (new PageWordMatching())->compare(WordBag::fromTexts([0 => 'Fern']), WordBag::fromTexts([9 => 'Fern']));

        self::assertSame([1, 0], [$difference->found, $difference->lost]);
    }

    public function testAWordOfDigitsIsMatchedAsTheOthers(): void
    {
        $difference = (new PageWordMatching())->compare(WordBag::fromTexts([1 => '2024', 2 => '120']), WordBag::fromTexts([2 => '2024']));

        self::assertSame([1, 1], [$difference->found, $difference->lost]);
        self::assertSame([2 => [120 => 1]], $difference->lostByPage);
    }

    public function testEveryWordStaysInExactlyOneNumber(): void
    {
        $earlier = WordBag::fromTexts([1 => 'Der Aus- Antrag 2024', 2 => 'schuss u n v e r ä n d e r t', 4 => 'fern']);
        $later = WordBag::fromTexts([1 => 'Der Ausschuss', 2 => 'unverändert Antrag', 0 => '2024']);
        $difference = (new PageWordMatching())->compare($earlier, $later);

        self::assertSame($earlier->total(), $difference->found + $difference->joined + $difference->split + $difference->lost);
    }

    public function testFindsAWordOfABlockThatStartedTwoPagesBefore(): void
    {
        // A paragraph that starts on page 1 runs over two page breaks; the next block starts on page 3.
        $later = WordBag::fromTexts([1 => 'Anfang Mitte Ende', 3 => 'Danach'])->withWordsOfLongBlocks([1 => [3 => ['Anfang' => 1, 'Mitte' => 1, 'Ende' => 1]]]);

        $difference = (new PageWordMatching())->compare(WordBag::fromTexts([1 => 'Anfang', 2 => 'Mitte', 3 => 'Ende Danach']), $later);

        self::assertSame([4, 0, 0], [$difference->found, $difference->lost, $difference->surplus]);
    }

    public function testDoesNotFindTheWordOfAnotherBlockOfTheStartPage(): void
    {
        $later = WordBag::fromTexts([1 => 'Titel Anfang Ende', 3 => 'Danach'])->withWordsOfLongBlocks([1 => [3 => ['Anfang' => 1]]]);

        $difference = (new PageWordMatching())->compare(WordBag::fromTexts([1 => 'Anfang', 3 => 'Titel Danach']), $later);

        self::assertSame(1, $difference->lost);
        self::assertSame([3 => ['Titel' => 1]], $difference->lostByPage);
    }

    public function testTakesAWordOfALongBlockAtMostAsOftenAsTheBlockHoldsIt(): void
    {
        $later = WordBag::fromTexts([1 => 'der der der'])->withWordsOfLongBlocks([1 => [3 => ['der' => 1]]]);

        $difference = (new PageWordMatching())->compare(WordBag::fromTexts([1 => '', 3 => 'der der der']), $later);

        // Page 2 is the neighbour of page 1 but holds no word; page 3 takes one "der" through the block.
        self::assertSame([1, 2], [$difference->found, $difference->lost]);
    }

    public function testDoesNotFindAWordOfALongBlockBeyondThePageOfTheNextBlock(): void
    {
        $later = WordBag::fromTexts([1 => 'Ende'])->withWordsOfLongBlocks([1 => [3 => ['Ende' => 1]]]);

        $difference = (new PageWordMatching())->compare(WordBag::fromTexts([1 => '', 4 => 'Ende']), $later);

        self::assertSame(1, $difference->lost);
    }

    public function testALongBlockReachesNoFurtherThanTheBoundOfPages(): void
    {
        $bound = PageWordMatching::MAX_PAGES_A_BLOCK_RUNS_ON;
        $later = WordBag::fromTexts([1 => 'nah fern'])->withWordsOfLongBlocks([1 => [20 => ['nah' => 1, 'fern' => 1]]]);

        $difference = (new PageWordMatching())->compare(WordBag::fromTexts([1 + $bound => 'nah', 2 + $bound => 'fern']), $later);

        self::assertSame([1, 1], [$difference->found, $difference->lost]);
        self::assertSame([2 + $bound => ['fern' => 1]], $difference->lostByPage);
    }

    public function testAWordOfALongBlockIsNoMatchForAReshapedWord(): void
    {
        // Only whole words are taken over the span of a block; the pieces of a hyphenated word stay lost.
        $later = WordBag::fromTexts([1 => 'Ausschuss'])->withWordsOfLongBlocks([1 => [3 => ['Ausschuss' => 1]]]);

        $difference = (new PageWordMatching())->compare(WordBag::fromTexts([1 => '', 3 => 'Aus- schuss']), $later);

        self::assertSame([0, 2], [$difference->found, $difference->lost]);
    }

    public function testEveryWordStaysInExactlyOneNumberWithLongBlocks(): void
    {
        $earlier = WordBag::fromTexts([1 => 'Der Aus- Antrag', 2 => 'schuss Rat', 3 => 'Rat Antrag 2024', 5 => 'fern']);
        $later = WordBag::fromTexts([1 => 'Der Ausschuss Antrag Rat Antrag 2024', 4 => 'Rat'])->withWordsOfLongBlocks([1 => [4 => ['Antrag' => 2, 'Rat' => 1, 2024 => 1]]]);
        $difference = (new PageWordMatching())->compare($earlier, $later);

        self::assertSame($earlier->total(), $difference->found + $difference->joined + $difference->split + $difference->lost);
        self::assertSame([5 => ['fern' => 1]], $difference->lostByPage);
    }

    public function testTakesAWordOfALongBlockOnlyWhileItIsStillOpenOnTheStartPage(): void
    {
        // Page 1 matches its "Zahl" itself; the block's allowance of one "Zahl" is no word of its own.
        $later = WordBag::fromTexts([1 => 'Zahl'])->withWordsOfLongBlocks([1 => [3 => ['Zahl' => 1]]]);

        $difference = (new PageWordMatching())->compare(WordBag::fromTexts([1 => 'Zahl', 3 => 'Zahl']), $later);

        self::assertSame([1, 1], [$difference->found, $difference->lost]);
    }

    public function testAPageTakesFirstFromTheLongBlockThatNoLaterPageCanUse(): void
    {
        // Page 4 can take from the blocks of pages 1 and 2, page 5 only from that of page 2: page 4 takes from page 1.
        $later = WordBag::fromTexts([1 => 'Wort', 2 => 'Wort', 5 => 'Danach'])
            ->withWordsOfLongBlocks([1 => [5 => ['Wort' => 1]], 2 => [5 => ['Wort' => 1]]]);

        $difference = (new PageWordMatching())->compare(WordBag::fromTexts([4 => 'Wort', 5 => 'Wort Danach']), $later);

        self::assertSame([3, 0], [$difference->found, $difference->lost]);
    }
}
