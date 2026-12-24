<?php

declare(strict_types=1);

namespace PdfReader\Tests\Unit\Corpus;

use PdfReader\Completeness\RemovalReason;
use PdfReader\Completeness\WordBag;
use PdfReader\Corpus\WordsJsonFormatter;
use PHPUnit\Framework\TestCase;

final class WordsJsonFormatterTest extends TestCase
{
    public function testAPageNumberLostInThePageNumberRemoverIsOnPurpose(): void
    {
        $source = WordBag::fromTexts([1 => 'Der Rat 1', 2 => 'tagt 2']);
        $reading = WordBag::fromTexts([1 => 'Der Rat 1', 2 => 'tagt 2']);
        $withoutNumbers = WordBag::fromTexts([1 => 'Der Rat', 2 => 'tagt']);

        $data = $this->decode(WordsJsonFormatter::json('layout', $source, [
            ['name' => 'reading', 'words' => $reading],
            ['name' => 'PageNumberRemover', 'words' => $withoutNumbers],
            ['name' => 'end', 'words' => $withoutNumbers],
        ], []));

        self::assertSame([5, 3, 0, 2, 0], [$data['words'], $data['found'], $data['lost'], $data['onPurpose'], $data['surplus']]);
        self::assertSame([], $data['lostByPage']);
        self::assertSame([
            ['name' => 'reading', 'lost' => 0, 'surplus' => 0],
            ['name' => 'PageNumberRemover', 'lost' => 2, 'surplus' => 0],
            ['name' => 'end', 'lost' => 0, 'surplus' => 0],
        ], $data['steps']);
    }

    public function testAWordLostInReadingIsLostOnItsPage(): void
    {
        $source = WordBag::fromTexts([1 => 'Der Rat', 2 => 'tagt heute']);
        $reading = WordBag::fromTexts([1 => 'Der Rat', 2 => 'tagt']);

        $data = $this->decode(WordsJsonFormatter::json('layout', $source, [
            ['name' => 'reading', 'words' => $reading],
            ['name' => 'end', 'words' => $reading],
        ], []));

        self::assertSame([1, 0], [$data['lost'], $data['onPurpose']]);
        self::assertSame(['2' => ['heute' => 1]], $data['lostByPage']);
        self::assertSame(['2' => 1], $data['lostCountByPage']);
        self::assertSame(['name' => 'reading', 'lost' => 1, 'surplus' => 0], $data['steps'][0]);
    }

    public function testEndToEndAWordIsOnlyFoundOnItsPageOrANeighbour(): void
    {
        // Page matching: "Anhang" of page 1 is not found in the "Anhang" of page 5, so it is lost on page 1 and surplus.
        $source = WordBag::fromTexts([1 => 'Der Rat Anhang', 5 => 'tagt']);
        $end = WordBag::fromTexts([1 => 'Der Rat', 5 => 'tagt Anhang']);

        $data = $this->decode(WordsJsonFormatter::json('layout', $source, [['name' => 'end', 'words' => $end]], []));

        self::assertSame([3, 1, 1], [$data['found'], $data['lost'], $data['surplus']]);
        self::assertSame(['1' => ['Anhang' => 1]], $data['lostByPage']);
    }

    public function testAWordLostInAStageAndBackLaterIsOnlyInTheSteps(): void
    {
        $source = WordBag::fromTexts([1 => 'Der Rat tagt']);
        $withoutTagt = WordBag::fromTexts([1 => 'Der Rat']);

        $data = $this->decode(WordsJsonFormatter::json('layout', $source, [
            ['name' => 'reading', 'words' => $source],
            ['name' => 'FootnoteExtractor', 'words' => $withoutTagt],
            ['name' => 'end', 'words' => $source],
        ], []));

        self::assertSame([3, 0, 0], [$data['found'], $data['lost'], $data['surplus']]);
        self::assertSame(['name' => 'FootnoteExtractor', 'lost' => 1, 'surplus' => 0], $data['steps'][1]);
        self::assertSame(['name' => 'end', 'lost' => 0, 'surplus' => 1], $data['steps'][2]);
    }

    public function testWithoutStatesEveryWordIsLost(): void
    {
        $source = WordBag::fromTexts([1 => 'Der Rat', 2 => 'tagt']);

        $data = $this->decode(WordsJsonFormatter::json('no-text', $source, [], []));

        self::assertSame('no-text', $data['path']);
        self::assertSame([3, 0, 0, 0, 3, 0], [$data['words'], $data['found'], $data['joined'], $data['split'], $data['lost'], $data['surplus']]);
        self::assertSame([], $data['steps']);
    }

    public function testEveryPageWithLostWordsHasItsCompleteCount(): void
    {
        $source = WordBag::fromPages([1 => array_fill(0, 500, 'Lohn'), 2 => ['Stufe']]);

        $data = $this->decode(WordsJsonFormatter::json('layout', $source, [['name' => 'end', 'words' => WordBag::fromPages([])]], []));

        self::assertSame(501, $data['lost']);
        self::assertSame(['1' => 500, '2' => 1], $data['lostCountByPage']);
        self::assertSame(['1' => ['Lohn' => 500], '2' => ['Stufe' => 1]], $data['lostByPage']);
        self::assertArrayNotHasKey('lostWordsListed', $data);
    }

    public function testAPageListsOnlyItsMostFrequentLostWords(): void
    {
        $words = array_map(static fn(int $i): string => 'w' . $i, range(1, WordsJsonFormatter::MAX_LOST_WORDS_LISTED_PER_PAGE + 5));
        $source = WordBag::fromPages([1 => [...$words, 'oft', 'oft']]);

        $data = $this->decode(WordsJsonFormatter::json('layout', $source, [['name' => 'end', 'words' => WordBag::fromPages([])]], []));

        self::assertCount(WordsJsonFormatter::MAX_LOST_WORDS_LISTED_PER_PAGE, $data['lostByPage']['1']);
        self::assertSame('oft', array_key_first($data['lostByPage']['1']));
        self::assertSame(WordsJsonFormatter::MAX_LOST_WORDS_LISTED_PER_PAGE + 7, $data['lostCountByPage']['1']);
    }

    public function testOnlyThePagesWithTheMostLostWordsListTheirWords(): void
    {
        $pages = [];

        foreach (range(1, WordsJsonFormatter::MAX_PAGES_WITH_LISTED_WORDS + 1) as $page) {
            $pages[$page] = $page === 7 ? ['a'] : ['a', 'b'];
        }

        $data = $this->decode(WordsJsonFormatter::json('layout', WordBag::fromPages($pages), [['name' => 'end', 'words' => WordBag::fromPages([])]], []));

        self::assertCount(WordsJsonFormatter::MAX_PAGES_WITH_LISTED_WORDS, $data['lostByPage']);
        self::assertArrayNotHasKey('7', $data['lostByPage']);
        self::assertCount(WordsJsonFormatter::MAX_PAGES_WITH_LISTED_WORDS + 1, $data['lostCountByPage']);
        self::assertSame(['1', '2'], array_slice(array_map('strval', array_keys($data['lostByPage'])), 0, 2));
    }

    public function testLostWordsAreSortedByCountThenName(): void
    {
        $source = WordBag::fromTexts([1 => 'b a c c']);

        $data = $this->decode(WordsJsonFormatter::json('layout', $source, [['name' => 'end', 'words' => WordBag::fromPages([])]], []));

        self::assertSame(['c', 'a', 'b'], array_keys($data['lostByPage']['1']));
    }

    public function testLostWordsOfDigitsAndLettersHaveOneOrderWhateverTheirInputOrder(): void
    {
        $orders = [];

        foreach (['2 10 1a 9 1e3 1000', '1000 1e3 9 1a 10 2'] as $text) {
            $data = $this->decode(WordsJsonFormatter::json('layout', WordBag::fromTexts([1 => $text]), [['name' => 'end', 'words' => WordBag::fromPages([])]], []));
            $orders[] = array_map(strval(...), array_keys($data['lostByPage']['1']));
        }

        self::assertSame(['10', '1000', '1a', '1e3', '2', '9'], $orders[0]);
        self::assertSame($orders[0], $orders[1]);
    }

    public function testEveryWordOfPdftotextIsInExactlyOneNumberWhenARemovedWordWasPartOfAJoinedOne(): void
    {
        // The document glues the removed "Seite" to "Rat": put back, "Seite" no longer reconciles "SeiteRat", so the
        // comparison with the words put back would lose "Rat". The plain comparison stands then, and nothing is on purpose.
        $source = WordBag::fromTexts([1 => 'Seite Rat']);

        $data = $this->decode(WordsJsonFormatter::json('layout', $source, [
            ['name' => 'reading', 'words' => $source],
            ['name' => 'PageNumberRemover', 'words' => WordBag::fromTexts([1 => 'Rat'])],
            ['name' => 'end', 'words' => WordBag::fromTexts([1 => 'SeiteRat'])],
        ], []));

        self::assertSame([0, 2, 0, 0, 0], [$data['found'], $data['joined'], $data['split'], $data['lost'], $data['onPurpose']]);
        self::assertSame($data['words'], $data['found'] + $data['joined'] + $data['split'] + $data['lost'] + $data['onPurpose']);
        self::assertSame([], $data['lostByPage']);
    }

    public function testAWordRemovedOnPurposeStaysLostOnThePageWhereTheDocumentLacksIt(): void
    {
        $source = WordBag::fromTexts([1 => '7 Rat', 2 => '7']);

        $data = $this->decode(WordsJsonFormatter::json('layout', $source, [
            ['name' => 'PageNumberRemover', 'words' => WordBag::fromTexts([1 => 'Rat', 2 => '7'])],
            ['name' => 'end', 'words' => WordBag::fromTexts([1 => 'Rat'])],
        ], []));

        self::assertSame([1, 1], [$data['onPurpose'], $data['lost']]);
        self::assertSame(['2' => ['7' => 1]], $data['lostByPage']);
    }

    public function testARunningHeaderThatPdftotextGluedIsRemovedOnPurpose(): void
    {
        $source = WordBag::fromTexts([1 => 'Aufgabenund Finanzplan Text', 2 => 'Aufgabenund Finanzplan mehr']);
        $reading = WordBag::fromTexts([1 => 'Aufgaben- und Finanzplan Text', 2 => 'Aufgaben- und Finanzplan mehr']);
        $withoutHeaders = WordBag::fromTexts([1 => 'Text', 2 => 'mehr']);

        $data = $this->decode(WordsJsonFormatter::json('layout', $source, [
            ['name' => 'reading', 'words' => $reading],
            ['name' => 'PageNumberRemover', 'words' => $withoutHeaders],
            ['name' => 'end', 'words' => $withoutHeaders],
        ], []));

        self::assertSame([0, 4], [$data['lost'], $data['onPurpose']]);
        self::assertSame([], $data['lostByPage']);
        self::assertSame([], $data['lostCountByPage']);
    }

    public function testTheRunningHeaderRemoverOfOldStatesRemovesOnPurpose(): void
    {
        $source = WordBag::fromTexts([1 => 'Bericht Text', 2 => 'Bericht mehr']);
        $withoutHeaders = WordBag::fromTexts([1 => 'Text', 2 => 'mehr']);

        $data = $this->decode(WordsJsonFormatter::json('layout', $source, [
            ['name' => 'RunningHeaderRemover', 'words' => $withoutHeaders],
            ['name' => 'end', 'words' => $withoutHeaders],
        ], []));

        self::assertSame([0, 2], [$data['lost'], $data['onPurpose']]);
    }

    public function testAWordRemovedOnPurposeAndAddedLaterIsNotCountedTwice(): void
    {
        $source = WordBag::fromTexts([1 => 'Rat 7']);

        $data = $this->decode(WordsJsonFormatter::json('layout', $source, [
            ['name' => 'PageNumberRemover', 'words' => WordBag::fromTexts([1 => 'Rat'])],
            ['name' => 'end', 'words' => $source],
        ], []));

        self::assertSame([2, 0, 0, 0], [$data['found'], $data['lost'], $data['onPurpose'], $data['surplus']]);
    }

    public function testAnUnlistedDocumentTakesTheWordsOfThePageNumberRemoverFromTheWholeComparison(): void
    {
        // The remover's step loses "Haus" page by page (moved to page 40), but on purpose are only the page numbers, as
        // for the git states without the list before the steps were compared page by page.
        $source = WordBag::fromTexts([2 => 'Das Haus 2', 40 => 'Ende 40']);

        $data = $this->decode(WordsJsonFormatter::json('layout', $source, [
            ['name' => 'reading', 'words' => $source],
            ['name' => 'PageNumberRemover', 'words' => WordBag::fromTexts([2 => 'Das', 40 => 'Ende Haus'])],
            ['name' => 'end', 'words' => WordBag::fromTexts([2 => 'Das', 40 => 'Ende Haus'])],
        ], []));

        self::assertSame([false, 1, 2], [$data['listed'], $data['lost'], $data['onPurpose']]);
        self::assertSame(['name' => 'PageNumberRemover', 'lost' => 3, 'surplus' => 1], $data['steps'][1]);
    }

    public function testAnUnlistedDocumentIsMarkedSoAndHasNoLossWithAReason(): void
    {
        $source = WordBag::fromTexts([1 => 'Der Rat 1']);

        $json = WordsJsonFormatter::json('layout', $source, [
            ['name' => 'PageNumberRemover', 'words' => WordBag::fromTexts([1 => 'Der Rat'])],
            ['name' => 'end', 'words' => WordBag::fromTexts([1 => 'Der Rat'])],
        ], []);
        $data = $this->decode($json);

        self::assertSame([false, [], 1, 0], [$data['listed'], $data['lossWithReason'], $data['onPurpose'], $data['lost']]);
        self::assertStringContainsString('"lossWithReason": {},', $json);
        self::assertSame(['name' => 'PageNumberRemover', 'lost' => 1, 'surplus' => 0], $data['steps'][0]);
    }

    public function testAListedDocumentPutsBackItsRightfulEntriesAndCountsItsLossesPerReason(): void
    {
        $source = WordBag::fromTexts([1 => 'Der Rat 7', 2 => 'Strasse tagt']);
        $reading = WordBag::fromTexts([1 => 'Der Rat', 2 => 'tagt']);

        $data = $this->decode(WordsJsonFormatter::json('layout', $source, [
            ['name' => 'reading', 'words' => $reading, 'removed' => [
                self::entry(1, '7', 'page-number', false),
                self::entry(2, 'Strasse', 'rotated', true),
            ]],
            ['name' => 'end', 'words' => $reading],
        ], []));

        self::assertSame([true, 0, 1, ['rotated' => 1]], [$data['listed'], $data['lost'], $data['onPurpose'], $data['lossWithReason']]);
        self::assertSame(['name' => 'reading', 'lost' => 0, 'surplus' => 0, 'onPurpose' => 1, 'withReason' => 1], $data['steps'][0]);
        self::assertSame(['name' => 'end', 'lost' => 0, 'surplus' => 0, 'onPurpose' => 0, 'withReason' => 0], $data['steps'][1]);
        self::assertSame([], $data['lostByPage']);
        self::assertSame($data['words'], self::sumOfTheNumbers($data));
    }

    public function testTheLettersOfASlantedWatermarkAreOnPurposeAndThoseOfAnotherReasonAreLost(): void
    {
        $source = WordBag::fromTexts([1 => 'Der Rat E N T W U R F', 2 => 'tagt K O P I E']);
        $reading = WordBag::fromTexts([1 => 'Der Rat', 2 => 'tagt']);

        $data = $this->decode(WordsJsonFormatter::json('layout', $source, [
            ['name' => 'reading', 'words' => $reading, 'removed' => [
                self::entry(1, 'ENTWURF', RemovalReason::Watermark->value, false),
                self::entry(2, 'KOPIE', 'margin-furniture', false),
            ]],
            ['name' => 'end', 'words' => $reading],
        ], []));

        self::assertSame([7, 5], [$data['onPurpose'], $data['lost']]);
        self::assertSame(['2' => 5], $data['lostCountByPage']);
        self::assertSame($data['words'], self::sumOfTheNumbers($data));
    }

    public function testLossesWithAReasonAreCountedInTheOrderOfTheirReasons(): void
    {
        $source = WordBag::fromTexts([1 => 'Achse Strasse winzig Rat']);
        $reading = WordBag::fromTexts([1 => 'Rat']);

        $data = $this->decode(WordsJsonFormatter::json('layout', $source, [
            ['name' => 'reading', 'words' => $reading, 'removed' => [
                self::entry(1, 'winzig', 'unreadably-small', true),
                self::entry(1, 'Achse Strasse', 'text-of-a-graphic', true),
            ]],
            ['name' => 'end', 'words' => $reading],
        ], []));

        self::assertSame(['text-of-a-graphic' => 2, 'unreadably-small' => 1], $data['lossWithReason']);
        self::assertSame(['text-of-a-graphic', 'unreadably-small'], array_keys($data['lossWithReason']));
        self::assertSame([0, 0], [$data['lost'], $data['onPurpose']]);
        self::assertSame($data['words'], self::sumOfTheNumbers($data));
    }

    public function testAListedRightfulWordThatWouldRaiseTheLossIsNotOnPurpose(): void
    {
        // As in the unlisted case: put back, "Seite" no longer reconciles "SeiteRat" and "Rat" would be lost.
        $source = WordBag::fromTexts([1 => 'Seite Rat']);

        $data = $this->decode(WordsJsonFormatter::json('layout', $source, [
            ['name' => 'reading', 'words' => $source],
            ['name' => 'PageNumberRemover', 'words' => WordBag::fromTexts([1 => 'Rat']), 'removed' => [self::entry(1, 'Seite', 'running-header-or-footer', false)]],
            ['name' => 'end', 'words' => WordBag::fromTexts([1 => 'SeiteRat'])],
        ], []));

        self::assertSame([0, 2, 0, 0, 0, []], [$data['found'], $data['joined'], $data['split'], $data['lost'], $data['onPurpose'], $data['lossWithReason']]);
        self::assertSame($data['words'], self::sumOfTheNumbers($data));
    }

    public function testAListedLossThatWouldRaiseTheLossIsCountedAsNoLossWithAReason(): void
    {
        $source = WordBag::fromTexts([1 => 'Seite Rat']);

        $data = $this->decode(WordsJsonFormatter::json('layout', $source, [
            ['name' => 'reading', 'words' => WordBag::fromTexts([1 => 'Rat']), 'removed' => [self::entry(1, 'Seite', 'rotated', true)]],
            ['name' => 'end', 'words' => WordBag::fromTexts([1 => 'SeiteRat'])],
        ], []));

        self::assertSame([0, 0, []], [$data['lost'], $data['onPurpose'], $data['lossWithReason']]);
        self::assertSame($data['words'], self::sumOfTheNumbers($data));
    }

    public function testInAListedDocumentThePageNumberRemoverRemovesNothingOnPurposeWithoutAnEntry(): void
    {
        $source = WordBag::fromTexts([1 => 'Der Rat 7', 2 => 'tagt 8']);
        $withoutNumbers = WordBag::fromTexts([1 => 'Der Rat', 2 => 'tagt']);

        $data = $this->decode(WordsJsonFormatter::json('layout', $source, [
            ['name' => 'reading', 'words' => $source, 'removed' => []],
            ['name' => 'PageNumberRemover', 'words' => $withoutNumbers, 'removed' => [self::entry(1, '7', 'page-number', false)]],
            ['name' => 'end', 'words' => $withoutNumbers],
        ], []));

        self::assertSame([true, 1, 1], [$data['listed'], $data['lost'], $data['onPurpose']]);
        self::assertSame(['2' => ['8' => 1]], $data['lostByPage']);
        self::assertSame(['name' => 'PageNumberRemover', 'lost' => 1, 'surplus' => 0, 'onPurpose' => 1, 'withReason' => 0], $data['steps'][1]);
    }

    public function testAStepWhoseEntriesWouldRaiseTheLossKeepsItsPlainComparison(): void
    {
        // The state joins "Aus-" and "schuss" into "Ausschuss"; put back, the listed "Aus-" keeps "schuss" from reconciling.
        $before = WordBag::fromTexts([1 => 'Aus- schuss tagt']);

        $data = $this->decode(WordsJsonFormatter::json('layout', $before, [
            ['name' => 'reading', 'words' => $before],
            ['name' => 'PageNumberRemover', 'words' => WordBag::fromTexts([1 => 'Ausschuss tagt']), 'removed' => [self::entry(1, 'Aus-', 'running-header-or-footer', false)]],
            ['name' => 'end', 'words' => WordBag::fromTexts([1 => 'Ausschuss tagt'])],
        ], []));

        self::assertSame(['name' => 'PageNumberRemover', 'lost' => 0, 'surplus' => 0, 'onPurpose' => 1, 'withReason' => 0], $data['steps'][1]);
    }

    public function testAStepOfAListedDocumentKeepsTheSurplusOfItsOwnState(): void
    {
        // The second copy of a text drawn twice: pdftotext holds it once, the layout once and its entry once more.
        $source = WordBag::fromTexts([1 => 'Rat']);

        $data = $this->decode(WordsJsonFormatter::json('layout', $source, [
            ['name' => 'reading', 'words' => $source, 'removed' => [self::entry(1, 'Rat', 'drawn-twice', false)]],
            ['name' => 'end', 'words' => $source],
        ], []));

        self::assertSame(['name' => 'reading', 'lost' => 0, 'surplus' => 0, 'onPurpose' => 1, 'withReason' => 0], $data['steps'][0]);
        self::assertSame([1, 0, 0, 0], [$data['found'], $data['lost'], $data['onPurpose'], $data['surplus']]);
    }

    public function testWordsAndPagesOfDigitsAreObjectKeysAndAnEmptyListIsAnObject(): void
    {
        $lost = WordsJsonFormatter::json('layout', WordBag::fromPages([0 => ['0', '1']]), [['name' => 'end', 'words' => WordBag::fromPages([])]], []);
        $none = WordsJsonFormatter::json('layout', WordBag::fromPages([1 => ['a']]), [['name' => 'end', 'words' => WordBag::fromPages([1 => ['a']])]], []);

        self::assertStringContainsString('"lostByPage": {' . "\n" . '        "0": {' . "\n" . '            "0": 1,', $lost);
        self::assertStringContainsString('"lostByPage": {},', $none);
        self::assertStringContainsString('"lostCountByPage": {},', $none);
        self::assertStringContainsString('"places": []', $none);
        self::assertStringEndsWith("}\n", $none);
    }

    public function testFormsListTheirCountAndAtMostThreePlaces(): void
    {
        $records = array_map(static fn(int $page): array => ['page' => $page, 'kind' => 'paragraph', 'text' => 'Annexe'], [1, 2, 3, 4, 5]);

        $data = $this->decode(WordsJsonFormatter::json('layout', WordBag::fromPages([]), [], $records));

        self::assertSame(['single-word-paragraphs', 'repeated-page-lines', 'loose-accents', 'spaced-letters', 'hyphen-ended-headings'], array_keys($data['forms']));
        self::assertSame(5, $data['forms']['single-word-paragraphs']['count']);
        self::assertSame([1, 2, 3], array_column($data['forms']['single-word-paragraphs']['places'], 'page'));
        self::assertSame(['count' => 0, 'places' => []], $data['forms']['loose-accents']);
    }

    public function testTheTraceFlagAndThePathAreWritten(): void
    {
        $data = $this->decode(WordsJsonFormatter::json('layout', WordBag::fromPages([]), [], [], false));

        self::assertSame(['layout', false], [$data['path'], $data['stagesTraced']]);
    }

    public function testAFailedMeasureNamesTheClassAndMessageOfItsError(): void
    {
        $data = $this->decode(WordsJsonFormatter::jsonOfAFailedMeasure(new \RuntimeException("The word measure needs\nthe PHP extension intl.")));

        self::assertSame(['path' => 'failed', 'error' => 'RuntimeException: The word measure needs the PHP extension intl.'], $data);
    }

    public function testStepsGivenOneByOneWriteTheSameFileAsTheSameStepsInAList(): void
    {
        $source = WordBag::fromTexts([1 => 'Der Rat 1 Strasse', 2 => 'tagt 2 heute']);
        $states = [
            ['name' => 'reading', 'words' => WordBag::fromTexts([1 => 'Der Rat 1', 2 => 'tagt 2 heute']), 'removed' => [self::entry(1, 'Strasse', 'rotated', true)]],
            ['name' => 'PageNumberRemover', 'words' => WordBag::fromTexts([1 => 'Der Rat', 2 => 'tagt heute']), 'removed' => [self::entry(1, '1', 'page-number', false)]],
            ['name' => 'ParagraphBuilder', 'words' => WordBag::fromTexts([1 => 'Der Rat', 2 => 'tagt'])],
            ['name' => 'end', 'words' => WordBag::fromTexts([1 => 'Der Rat', 2 => 'tagt'])],
        ];
        $unlisted = array_map(static fn(array $state): array => ['name' => $state['name'], 'words' => $state['words']], $states);

        foreach ([$states, $unlisted] as $list) {
            $oneByOne = (static function () use ($list): \Generator {
                yield from $list;
            })();

            self::assertSame(WordsJsonFormatter::json('layout', $source, $list, []), WordsJsonFormatter::json('layout', $source, $oneByOne, []));
        }
    }

    public function testKeepsNoBagOfAStepTwoStepsBeforeTheStepItCompares(): void
    {
        $source = WordBag::fromTexts([1 => 'Der Rat tagt']);
        $bagOfTheFirstStep = null;
        $isTheFirstBagGoneAfterTheThirdStep = null;
        $steps = (static function () use (&$bagOfTheFirstStep, &$isTheFirstBagGoneAfterTheThirdStep): \Generator {
            $first = WordBag::fromTexts([1 => 'Der Rat tagt']);
            $bagOfTheFirstStep = \WeakReference::create($first);
            yield ['name' => 'reading', 'words' => $first, 'removed' => []];
            unset($first);
            yield ['name' => 'PageNumberRemover', 'words' => WordBag::fromTexts([1 => 'Der Rat']), 'removed' => [self::entry(1, 'tagt', 'page-number', false)]];
            yield ['name' => 'ParagraphBuilder', 'words' => WordBag::fromTexts([1 => 'Der Rat'])];
            $isTheFirstBagGoneAfterTheThirdStep = $bagOfTheFirstStep->get() === null;
            yield ['name' => 'end', 'words' => WordBag::fromTexts([1 => 'Der Rat'])];
        })();

        WordsJsonFormatter::json('layout', $source, $steps, []);

        self::assertTrue($isTheFirstBagGoneAfterTheThirdStep);
    }

    public function testAListedDocumentNamesItsLossWithAReasonAndItsRemovedTextsPerPage(): void
    {
        $source = WordBag::fromTexts([1 => 'Der Rat 7', 2 => 'Strasse tagt quer']);
        $reading = WordBag::fromTexts([1 => 'Der Rat', 2 => 'tagt']);

        $data = $this->decode(WordsJsonFormatter::json('layout', $source, [
            ['name' => 'reading', 'words' => $reading, 'removed' => [
                self::entry(1, '7', 'page-number', false),
                self::entry(2, 'Strasse', 'rotated', true),
                self::entry(2, 'quer', 'text-of-a-graphic', true),
            ]],
            ['name' => 'end', 'words' => $reading],
        ], []));

        self::assertSame([2 => ['rotated' => 1, 'text-of-a-graphic' => 1]], $data['lossWithReasonByPage']);
        self::assertSame([
            1 => [['reason' => 'page-number', 'isLoss' => false, 'text' => '7']],
            2 => [
                ['reason' => 'rotated', 'isLoss' => true, 'text' => 'Strasse'],
                ['reason' => 'text-of-a-graphic', 'isLoss' => true, 'text' => 'quer'],
            ],
        ], $data['removedTextsByPage']);
    }

    public function testTheEntriesOfSeveralStatesStandByPageNumberTogetherAndTheirReasonsInByteOrder(): void
    {
        $source = WordBag::fromTexts([2 => 'Rat Strasse', 10 => 'tagt winzig Achse']);
        $end = WordBag::fromTexts([2 => 'Rat', 10 => 'tagt']);

        $data = $this->decode(WordsJsonFormatter::json('layout', $source, [
            ['name' => 'reading', 'words' => WordBag::fromTexts([2 => 'Rat', 10 => 'tagt Achse']), 'removed' => [
                self::entry(10, 'winzig', 'unreadably-small', true),
                self::entry(2, 'Strasse', 'rotated', true),
            ]],
            ['name' => 'VectorFigureStage', 'words' => $end, 'removed' => [self::entry(10, 'Achse', 'text-of-a-graphic', true)]],
            ['name' => 'end', 'words' => $end],
        ], []));

        // assertSame on arrays compares the order of the keys, too.
        self::assertSame([
            2 => ['rotated' => 1],
            10 => ['text-of-a-graphic' => 1, 'unreadably-small' => 1],
        ], $data['lossWithReasonByPage']);
        self::assertSame([
            2 => [['reason' => 'rotated', 'isLoss' => true, 'text' => 'Strasse']],
            10 => [
                ['reason' => 'unreadably-small', 'isLoss' => true, 'text' => 'winzig'],
                ['reason' => 'text-of-a-graphic', 'isLoss' => true, 'text' => 'Achse'],
            ],
        ], $data['removedTextsByPage']);
    }

    public function testAListedDocumentWithoutRemovedTextWritesEmptyObjects(): void
    {
        $words = WordBag::fromTexts([1 => 'Der Rat']);

        $json = WordsJsonFormatter::json('layout', $words, [
            ['name' => 'reading', 'words' => $words, 'removed' => []],
            ['name' => 'end', 'words' => $words],
        ], []);

        self::assertStringContainsString('"lossWithReasonByPage": {}', $json);
        self::assertStringContainsString('"removedTextsByPage": {}', $json);
    }

    public function testAStateWithoutTheListNamesNoLossPerPage(): void
    {
        $words = WordBag::fromTexts([1 => 'Der Rat']);

        $data = $this->decode(WordsJsonFormatter::json('layout', $words, [['name' => 'end', 'words' => $words]], []));

        self::assertArrayNotHasKey('lossWithReasonByPage', $data);
        self::assertArrayNotHasKey('removedTextsByPage', $data);
    }

    /** @return array{page: int, text: string, reason: string, isLoss: bool} */
    private static function entry(int $page, string $text, string $reason, bool $isLoss): array
    {
        return ['page' => $page, 'text' => $text, 'reason' => $reason, 'isLoss' => $isLoss];
    }

    /** @param array<string, mixed> $data */
    private static function sumOfTheNumbers(array $data): int
    {
        self::assertIsArray($data['lossWithReason']);

        return $data['found'] + $data['joined'] + $data['split'] + $data['lost'] + $data['onPurpose'] + array_sum($data['lossWithReason']);
    }

    /** @return array<string, mixed> */
    private function decode(string $json): array
    {
        $data = json_decode($json, true, flags: JSON_THROW_ON_ERROR);
        self::assertIsArray($data);

        return $data;
    }
}
