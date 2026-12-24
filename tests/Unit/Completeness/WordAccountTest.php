<?php

declare(strict_types=1);

namespace PdfReader\Tests\Unit\Completeness;

use PdfReader\Completeness\WordAccount;
use PdfReader\Completeness\WordBag;
use PHPUnit\Framework\Attributes\DataProvider;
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

    public function testTheLettersThatSpellTheWatermarksOfTheirPageAreRemovedRightly(): void
    {
        $account = self::accountWithWatermarks([3 => 'Text EN T W U R F', 4 => 'Text'], [3 => 'ENTWURF']);

        self::assertSame([8, 2, 6, 0], [$account->words, $account->found, $account->removedRightly, $account->lostWithoutReason]);
        self::assertSame([], $account->lostWithoutReasonByPage);
    }

    public function testTheLettersOfAllPiecesOfAWatermarkAreTakenTogether(): void
    {
        $account = self::accountWithWatermarks([3 => 'Text F R U W T N E'], [3 => 'EN TWU RF']);

        self::assertSame([7, 0], [$account->removedRightly, $account->lostWithoutReason]);
    }

    public function testTheLettersAreComparedWithoutTheirAccents(): void
    {
        $account = self::accountWithWatermarks([3 => 'Text U N G U L T I G'], [3 => 'UNGÜLTIG']);

        self::assertSame([8, 0], [$account->removedRightly, $account->lostWithoutReason]);
    }

    /**
     * @return iterable<string, array{string, string, int}> the plain text of the page, its watermarks and its lost words
     */
    public static function provideLettersThatDoNotSpellTheWatermarks(): iterable
    {
        yield 'one letter more' => ['Text E N T W U R F X', 'ENTWURF', 8];
        yield 'one letter twice' => ['Text E N T W U R F F', 'ENTWURF', 8];
        yield 'one letter less' => ['Text E N T W U R', 'ENTWURF', 6];
        yield 'another case' => ['Text e n t w u r f', 'ENTWURF', 7];
        yield 'a piece of three letters' => ['Text ENT W U R F', 'ENTWURF', 5];
        yield 'letters of a watermark that pdftotext writes whole' => ['Text ENTWURF E N T W U R F', 'ENTWURF', 7];
    }

    #[DataProvider('provideLettersThatDoNotSpellTheWatermarks')]
    public function testLettersThatDoNotSpellTheWatermarksExactlyStayLostTogether(string $plainText, string $watermarks, int $expectedLostWords): void
    {
        $account = self::accountWithWatermarks([3 => $plainText], [3 => $watermarks]);

        self::assertSame($expectedLostWords, $account->lostWithoutReason);
        self::assertSame($expectedLostWords, array_sum($account->lostWithoutReasonByPage[3]));
    }

    public function testALevelWatermarkBesideASlantedOneTakesNoPartInTheLetters(): void
    {
        $account = self::accountWithWatermarks([3 => 'Text KOPIE E N T W U R F'], [3 => 'KOPIE ENTWURF']);

        self::assertSame([8, 0], [$account->removedRightly, $account->lostWithoutReason]);
    }

    public function testTheSameWatermarkLevelAndSlantedOnOnePageIsCountedOnceEach(): void
    {
        $account = self::accountWithWatermarks([3 => 'Text ENTWURF E N T W U R F'], [3 => 'ENTWURF ENTWURF']);

        self::assertSame([8, 0], [$account->removedRightly, $account->lostWithoutReason]);
    }

    public function testALongerLostWordBesideTheLettersStaysLost(): void
    {
        $account = self::accountWithWatermarks([3 => 'Text E N T W U R F Fussnote'], [3 => 'ENTWURF']);

        self::assertSame([7, 1], [$account->removedRightly, $account->lostWithoutReason]);
        self::assertSame([3 => ['Fussnote' => 1]], $account->lostWithoutReasonByPage);
    }

    public function testTheLettersCountOnlyOnThePageOfTheirWatermark(): void
    {
        $account = self::accountWithWatermarks([3 => 'Text E N T W U R F', 4 => 'Text E N T W U R F'], [3 => 'ENTWURF']);

        self::assertSame([7, 7], [$account->removedRightly, $account->lostWithoutReason]);
        self::assertSame([4], array_keys($account->lostWithoutReasonByPage));
    }

    public function testTheLettersOfAnotherRightfulRemovalStayLost(): void
    {
        $account = WordAccount::of(WordBag::fromTexts([3 => 'Text E N T W U R F']), WordBag::fromTexts([3 => 'Text']), WordBag::fromTexts([3 => 'ENTWURF']), []);

        self::assertSame([0, 7], [$account->removedRightly, $account->lostWithoutReason]);
    }

    /**
     * An account whose document holds the word "Text" of each page and whose removed text is the watermarks alone.
     *
     * @param array<int, string> $plainTexts by page
     * @param array<int, string> $watermarks by page
     */
    private static function accountWithWatermarks(array $plainTexts, array $watermarks): WordAccount
    {
        $watermarkWords = WordBag::fromTexts($watermarks);

        return WordAccount::of(WordBag::fromTexts($plainTexts), WordBag::fromTexts(array_map(static fn(): string => 'Text', $plainTexts)), $watermarkWords, [], $watermarkWords);
    }
}
