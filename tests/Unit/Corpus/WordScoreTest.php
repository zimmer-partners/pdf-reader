<?php

declare(strict_types=1);

namespace PdfReader\Tests\Unit\Corpus;

use PdfReader\Corpus\WordScore;
use PHPUnit\Framework\TestCase;

final class WordScoreTest extends TestCase
{
    /**
     * @param array<string, mixed> $changes
     */
    public static function json(array $changes = []): string
    {
        $data = [
            'path' => 'layout',
            'stagesTraced' => true,
            'words' => 200,
            'found' => 180,
            'joined' => 4,
            'split' => 1,
            'lost' => 5,
            'onPurpose' => 10,
            'surplus' => 2,
            'steps' => [
                ['name' => 'reading', 'lost' => 1, 'surplus' => 0],
                ['name' => 'PageNumberRemover', 'lost' => 10, 'surplus' => 0],
                ['name' => 'VectorFigureStage', 'lost' => 4, 'surplus' => 0],
                ['name' => 'end', 'lost' => 0, 'surplus' => 2],
            ],
            'lostCountByPage' => ['3' => 4, '7' => 1],
            'lostByPage' => ['3' => ['2024' => 3, 'Lohn' => 1], '7' => ['Stufe' => 1]],
            'forms' => [
                'single-word-paragraphs' => ['count' => 2, 'places' => [['page' => 4, 'text' => 'Annexe']]],
                'repeated-page-lines' => ['count' => 0, 'places' => []],
            ],
            ...$changes,
        ];

        return json_encode($data, JSON_THROW_ON_ERROR);
    }

    public function testReadsTheNumbersOfTheWordsFile(): void
    {
        $score = WordScore::fromJson('doc', self::json());

        self::assertNotNull($score);
        self::assertSame(['doc', 'layout', true], [$score->id, $score->path, $score->stagesTraced]);
        self::assertSame([200, 180, 4, 1, 5, 10, 2], [$score->words, $score->found, $score->joined, $score->split, $score->lost, $score->onPurpose, $score->surplus]);
        self::assertSame(['name' => 'VectorFigureStage', 'lost' => 4, 'surplus' => 0], $score->steps[2]);
        self::assertSame([3 => 4, 7 => 1], $score->lostCountByPage);
        self::assertSame(2, $score->formCount('single-word-paragraphs'));
        self::assertSame([['page' => 4, 'text' => 'Annexe']], $score->forms['single-word-paragraphs']['places']);
    }

    public function testWordsOfDigitsAreKeptAsTheirText(): void
    {
        $score = WordScore::fromJson('doc', self::json());

        self::assertNotNull($score);
        self::assertSame(['2024' => 3, 'Lohn' => 1], $score->lostByPage[3]);
        self::assertSame('2024', (string) array_key_first($score->lostByPage[3]));
    }

    public function testTheLostShareIsPartOfTheWordsOfPdftotext(): void
    {
        self::assertSame(2.5, WordScore::fromJson('doc', self::json())?->lostShare());
        self::assertSame(0.0, WordScore::fromJson('doc', self::json(['words' => 0, 'lost' => 0]))?->lostShare());
    }

    public function testTheWorstStepIsTheOneThatLosesMostAndRemovesNothingOnPurpose(): void
    {
        self::assertSame('VectorFigureStage', WordScore::fromJson('doc', self::json())?->worstStep());
    }

    public function testWithoutLossBeyondThePurposeThereIsNoWorstStep(): void
    {
        $steps = [['name' => 'reading', 'lost' => 0, 'surplus' => 3], ['name' => 'PageNumberRemover', 'lost' => 10, 'surplus' => 0]];

        self::assertNull(WordScore::fromJson('doc', self::json(['steps' => $steps]))?->worstStep());
    }

    public function testADocumentThatLosesNothingInTheEndHasNoWorstStep(): void
    {
        self::assertNull(WordScore::fromJson('doc', self::json(['lost' => 0]))?->worstStep());
    }

    public function testAFileWithoutTheListReadsAsNotListed(): void
    {
        $score = WordScore::fromJson('doc', self::json());

        self::assertNotNull($score);
        self::assertSame([false, [], 0], [$score->listed, $score->lossWithReason, $score->lossWithReasonTotal()]);
        self::assertArrayNotHasKey('onPurpose', $score->steps[0]);
    }

    public function testReadsTheListAndTheLossWithAReasonPerReasonAndStep(): void
    {
        $steps = [
            ['name' => 'reading', 'lost' => 1, 'surplus' => 0, 'onPurpose' => 3, 'withReason' => 2],
            ['name' => 'end', 'lost' => 0, 'surplus' => 2, 'onPurpose' => 0, 'withReason' => 0],
        ];

        $score = WordScore::fromJson('doc', self::json(['listed' => true, 'lossWithReason' => ['rotated' => 2, 'text-of-a-graphic' => 4], 'steps' => $steps]));

        self::assertNotNull($score);
        self::assertSame([true, ['rotated' => 2, 'text-of-a-graphic' => 4], 6], [$score->listed, $score->lossWithReason, $score->lossWithReasonTotal()]);
        self::assertSame($steps[0], $score->steps[0]);
    }

    public function testTheLossWithAReasonIsSortedByReason(): void
    {
        $score = WordScore::fromJson('doc', self::json(['listed' => true, 'lossWithReason' => ['text-of-a-graphic' => 4, 'rotated' => 2]]));

        self::assertSame(['rotated', 'text-of-a-graphic'], array_keys($score?->lossWithReason ?? []));
    }

    public function testAWronglyTypedListIsNoScore(): void
    {
        self::assertNull(WordScore::fromJson('doc', self::json(['listed' => 'yes'])));
        self::assertNull(WordScore::fromJson('doc', self::json(['lossWithReason' => ['rotated' => 'many']])));
        self::assertNull(WordScore::fromJson('doc', self::json(['steps' => [['name' => 'reading', 'lost' => 1, 'surplus' => 0, 'onPurpose' => 'x']]])));
    }

    public function testReadsTheLossWithAReasonPerPage(): void
    {
        $score = WordScore::fromJson('doc', self::json(['listed' => true, 'lossWithReasonByPage' => [
            '12' => ['text-of-a-graphic' => 2, 'rotated' => 1],
            '3' => ['rotated' => 5],
        ]]));

        self::assertNotNull($score);
        self::assertSame([3 => ['rotated' => 5], 12 => ['rotated' => 1, 'text-of-a-graphic' => 2]], $score->lossWithReasonByPage);
    }

    public function testAFileWithoutTheLossPerPageHasNone(): void
    {
        $score = WordScore::fromJson('doc', self::json(['listed' => true]));

        self::assertNotNull($score);
        self::assertNull($score->lossWithReasonByPage);
    }

    public function testAWronglyTypedLossPerPageIsNoScore(): void
    {
        self::assertNull(WordScore::fromJson('doc', self::json(['lossWithReasonByPage' => ['3' => 'many']])));
        self::assertNull(WordScore::fromJson('doc', self::json(['lossWithReasonByPage' => ['three' => ['rotated' => 1]]])));
        self::assertNull(WordScore::fromJson('doc', self::json(['lossWithReasonByPage' => 'none'])));
    }

    public function testInAListedDocumentTheStagesThatRemovedOnPurposeBeforeTheListCanBeTheWorstStep(): void
    {
        self::assertSame('PageNumberRemover', WordScore::fromJson('doc', self::json(['listed' => true]))?->worstStep());
    }

    public function testAFormThatTheFileDoesNotNameCountsZero(): void
    {
        self::assertSame(0, WordScore::fromJson('doc', self::json())?->formCount('spaced-letters'));
    }

    public function testAFailedMeasureIsReadWithItsErrorAndHasNoNumbers(): void
    {
        $score = WordScore::fromJson('doc', '{"path": "failed", "error": "RuntimeException: boom"}');

        self::assertNotNull($score);
        self::assertSame(['failed', 'RuntimeException: boom', false], [$score->path, $score->error, $score->hasNumbers()]);
        self::assertNull($score->worstStep());
    }

    public function testAFailedMeasureWithoutAnErrorIsNoScore(): void
    {
        self::assertNull(WordScore::fromJson('doc', '{"path": "failed"}'));
    }

    public function testADocumentWithoutTextHasNoNumbersAndOneWithTextHas(): void
    {
        self::assertFalse(WordScore::fromJson('doc', self::json(['path' => 'no-text']))?->hasNumbers());
        self::assertTrue(WordScore::fromJson('doc', self::json(['path' => 'plain']))?->hasNumbers());
        self::assertNull(WordScore::fromJson('doc', self::json())?->error);
    }

    public function testAFileThatIsNoWordMeasureGivesNoScore(): void
    {
        self::assertNull(WordScore::fromJson('doc', '{broken'));
        self::assertNull(WordScore::fromJson('doc', '[]'));
        self::assertNull(WordScore::fromJson('doc', self::json(['lost' => 'many'])));
        self::assertNull(WordScore::fromJson('doc', self::json(['steps' => [['name' => 'reading']]])));
        self::assertNull(WordScore::fromJson('doc', self::json(['lostCountByPage' => ['3' => 'x']])));
    }
}
