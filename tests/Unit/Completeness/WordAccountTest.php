<?php

declare(strict_types=1);

namespace PdfReader\Tests\Unit\Completeness;

use PdfReader\Completeness\WordAccount;
use PdfReader\Completeness\WordBag;
use PHPUnit\Framework\TestCase;

final class WordAccountTest extends TestCase
{
    public function testAWordRemovedRightlyIsNotLost(): void
    {
        $account = WordAccount::of(
            WordBag::fromTexts([3 => 'Bericht 12']),
            WordBag::fromTexts([3 => 'Bericht']),
            WordBag::fromTexts([3 => '12']),
            [],
        );

        self::assertSame([2, 1, 1, 0], [$account->words, $account->found, $account->removedRightly, $account->lostWithoutReason]);
        self::assertSame([], $account->lostWithoutReasonByPage);
    }

    public function testAWordListedAsLossCountsForItsReasonAndPage(): void
    {
        $account = WordAccount::of(
            WordBag::fromTexts([1 => 'Text', 2 => 'Achse Text']),
            WordBag::fromTexts([1 => 'Text', 2 => 'Text']),
            WordBag::fromPages([]),
            ['rotated' => WordBag::fromTexts([2 => 'Achse'])],
        );

        self::assertSame(['rotated' => 1], $account->lostWithReason);
        self::assertSame([2 => ['rotated' => 1]], $account->lostWithReasonByPage);
        self::assertSame(0, $account->lostWithoutReason);
    }

    public function testAWordInNoEntryIsLostWithoutReasonOnItsPage(): void
    {
        $account = WordAccount::of(
            WordBag::fromTexts([1 => 'Text', 4 => 'Fussnote Text']),
            WordBag::fromTexts([1 => 'Text', 4 => 'Text']),
            WordBag::fromPages([]),
            ['rotated' => WordBag::fromTexts([1 => 'Achse'])],
        );

        self::assertSame(1, $account->lostWithoutReason);
        self::assertSame([4 => ['Fussnote' => 1]], $account->lostWithoutReasonByPage);
        self::assertSame([], $account->lostWithReason);
        self::assertSame([], $account->lostWithReasonByPage);
    }

    public function testTheReasonsAreCountedInByteOrderEachOnTopOfTheOnesBefore(): void
    {
        $account = WordAccount::of(
            WordBag::fromTexts([1 => 'Achse Linie Seite 5 Text']),
            WordBag::fromTexts([1 => 'Text']),
            WordBag::fromTexts([1 => 'Seite 5']),
            ['text-of-a-graphic' => WordBag::fromTexts([1 => 'Linie']), 'rotated' => WordBag::fromTexts([1 => 'Achse Linie'])],
        );

        // "rotated" comes first and takes "Linie" too; "text-of-a-graphic" finds nothing left to account for.
        self::assertSame(['rotated' => 2], $account->lostWithReason);
        self::assertSame(2, $account->removedRightly);
    }

    public function testEveryWordStaysInExactlyOneNumber(): void
    {
        $account = WordAccount::of(
            WordBag::fromTexts([1 => 'Der Aus- Antrag 12', 2 => 'schuss Achse Fern unverändert', 3 => 'Kopf']),
            WordBag::fromTexts([1 => 'Der Ausschuss', 2 => 'u n v e r ä n d e r t Antrag', 0 => 'Neu']),
            WordBag::fromTexts([1 => '12', 3 => 'Kopf']),
            ['rotated' => WordBag::fromTexts([2 => 'Achse'])],
        );

        self::assertSame(
            $account->words,
            $account->found + $account->joined + $account->split + $account->removedRightly + array_sum($account->lostWithReason) + $account->lostWithoutReason,
        );
        self::assertSame(1, $account->lostWithoutReason);
        self::assertSame([2 => ['Fern' => 1]], $account->lostWithoutReasonByPage);
    }

    public function testALossEntryWhoseWordTheDocumentGluedToItsNeighbourDoesNotLowerTheLoss(): void
    {
        // The document holds "Ausschuss", joined from "Aus" and "schuss". Putting the listed "Aus" back would leave
        // "schuss" without its other piece, so the comparison before stands and the reason counts 0.
        $account = WordAccount::of(
            WordBag::fromTexts([1 => 'Aus schuss']),
            WordBag::fromTexts([1 => 'Ausschuss']),
            WordBag::fromPages([]),
            ['rotated' => WordBag::fromTexts([1 => 'Aus'])],
        );

        self::assertSame([2, 0], [$account->joined, $account->lostWithoutReason]);
        self::assertSame([], $account->lostWithReason);
    }

    public function testThePagesOfAReasonAddUpToItsCountWhenPuttingBackCostsAPageAWord(): void
    {
        // Putting "Aus" back costs page 1 the word "schuss" (-1), page 2 gets back "Achse" and "Linie" (+2): the reason
        // counts 1, all of it on page 2.
        $account = WordAccount::of(
            WordBag::fromTexts([1 => 'Aus schuss', 2 => 'Achse Linie']),
            WordBag::fromTexts([1 => 'Ausschuss']),
            WordBag::fromPages([]),
            ['rotated' => WordBag::fromTexts([1 => 'Aus', 2 => 'Achse Linie'])],
        );

        self::assertSame(['rotated' => 1], $account->lostWithReason);
        self::assertSame([2 => ['rotated' => 1]], $account->lostWithReasonByPage);
        self::assertSame([1 => ['schuss' => 1]], $account->lostWithoutReasonByPage);
    }

    public function testTheExcessOfTheFallsIsTakenOffThePageWithTheLargestFallFirst(): void
    {
        // Putting the words back costs page 1 "schuss" (-1) and gives page 2 one word, page 3 two: the reason counts 2,
        // and the excess of 1 comes off page 3, the page with the largest fall.
        $account = WordAccount::of(
            WordBag::fromTexts([1 => 'Aus schuss', 2 => 'Achse', 3 => 'Linie Kreis']),
            WordBag::fromTexts([1 => 'Ausschuss']),
            WordBag::fromPages([]),
            ['rotated' => WordBag::fromTexts([1 => 'Aus', 2 => 'Achse', 3 => 'Linie Kreis'])],
        );

        self::assertSame(['rotated' => 2], $account->lostWithReason);
        self::assertSame([2 => ['rotated' => 1], 3 => ['rotated' => 1]], $account->lostWithReasonByPage);
    }

    public function testTheWordsOfALongBlockStayFoundWhenWordsArePutBack(): void
    {
        $document = WordBag::fromTexts([1 => 'Anfang Ende', 3 => 'Danach'])->withWordsOfLongBlocks([1 => [3 => ['Anfang' => 1, 'Ende' => 1]]]);

        $account = WordAccount::of(WordBag::fromTexts([1 => 'Anfang 12', 3 => 'Ende Danach']), $document, WordBag::fromTexts([1 => '12']), []);

        self::assertSame([3, 1, 0], [$account->found, $account->removedRightly, $account->lostWithoutReason]);
    }
}
