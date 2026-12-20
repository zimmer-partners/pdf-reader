<?php

declare(strict_types=1);

namespace PdfReader\Tests\Unit\Corpus;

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
        self::assertSame(1, $data['lostWordsListed']);
        self::assertSame(['name' => 'reading', 'lost' => 1, 'surplus' => 0], $data['steps'][0]);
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

    public function testTheListOfLostWordsIsCapped(): void
    {
        $source = WordBag::fromPages([1 => array_fill(0, WordsJsonFormatter::MAX_LOST_WORDS_LISTED + 50, 'Lohn'), 2 => ['Stufe']]);

        $data = $this->decode(WordsJsonFormatter::json('layout', $source, [['name' => 'end', 'words' => WordBag::fromPages([])]], []));

        self::assertSame(WordsJsonFormatter::MAX_LOST_WORDS_LISTED + 51, $data['lost']);
        self::assertSame(WordsJsonFormatter::MAX_LOST_WORDS_LISTED, $data['lostWordsListed']);
        self::assertSame(['1' => ['Lohn' => WordsJsonFormatter::MAX_LOST_WORDS_LISTED]], $data['lostByPage']);
    }

    public function testLostWordsAreSortedByCountThenName(): void
    {
        $source = WordBag::fromTexts([1 => 'b a c c']);

        $data = $this->decode(WordsJsonFormatter::json('layout', $source, [['name' => 'end', 'words' => WordBag::fromPages([])]], []));

        self::assertSame(['c', 'a', 'b'], array_keys($data['lostByPage']['1']));
    }

    public function testOnPurposeLossesAreTakenOffThePagesInPageOrder(): void
    {
        $source = WordBag::fromTexts([1 => '7 Rat', 2 => '7']);
        $afterRemover = WordBag::fromTexts([1 => 'Rat']);

        $data = $this->decode(WordsJsonFormatter::json('layout', $source, [
            ['name' => 'PageNumberRemover', 'words' => WordBag::fromTexts([1 => 'Rat', 2 => '7'])],
            ['name' => 'end', 'words' => $afterRemover],
        ], []));

        self::assertSame([1, 1], [$data['onPurpose'], $data['lost']]);
        self::assertSame(['2' => ['7' => 1]], $data['lostByPage']);
    }

    public function testWordsAndPagesOfDigitsAreObjectKeysAndAnEmptyListIsAnObject(): void
    {
        $lost = WordsJsonFormatter::json('layout', WordBag::fromPages([0 => ['0', '1']]), [['name' => 'end', 'words' => WordBag::fromPages([])]], []);
        $none = WordsJsonFormatter::json('layout', WordBag::fromPages([1 => ['a']]), [['name' => 'end', 'words' => WordBag::fromPages([1 => ['a']])]], []);

        self::assertStringContainsString('"lostByPage": {' . "\n" . '        "0": {' . "\n" . '            "0": 1,', $lost);
        self::assertStringContainsString('"lostByPage": {},', $none);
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

    /** @return array<string, mixed> */
    private function decode(string $json): array
    {
        $data = json_decode($json, true, flags: JSON_THROW_ON_ERROR);
        self::assertIsArray($data);

        return $data;
    }
}
