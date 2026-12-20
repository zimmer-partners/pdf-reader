<?php

declare(strict_types=1);

namespace PdfReader\Tests\Unit\Corpus;

use PdfReader\Corpus\WordGuardrail;
use PdfReader\Corpus\WordScore;
use PHPUnit\Framework\TestCase;

final class WordGuardrailTest extends TestCase
{
    public function testMoreLostWordsAreAViolationThatNamesTheWorstStep(): void
    {
        $violations = WordGuardrail::violations(['a' => $this->score('a', 5)], ['a' => $this->score('a', 9)]);

        self::assertCount(1, $violations);
        self::assertSame(['words', 'a', 'lost words 5 -> 9 (worst step: VectorFigureStage)'], [$violations[0]->kind, $violations[0]->id, $violations[0]->detail]);
    }

    public function testEqualOrFewerLostWordsAreNoViolation(): void
    {
        self::assertSame([], WordGuardrail::violations(['a' => $this->score('a', 5), 'b' => $this->score('b', 5)], ['a' => $this->score('a', 5), 'b' => $this->score('b', 2)]));
    }

    public function testMoreWordsRemovedOnPurposeAreNoViolation(): void
    {
        self::assertSame([], WordGuardrail::violations(['a' => $this->score('a', 5)], ['a' => $this->score('a', 5, ['onPurpose' => 90])]));
    }

    public function testWhenBothAreListedMoreTextLostWithAReasonIsAViolation(): void
    {
        $base = $this->score('a', 5, ['listed' => true, 'lossWithReason' => ['rotated' => 2]]);
        $head = $this->score('a', 5, ['listed' => true, 'lossWithReason' => ['rotated' => 2, 'text-of-a-graphic' => 3]]);

        $violations = WordGuardrail::violations(['a' => $base], ['a' => $head]);

        self::assertCount(1, $violations);
        self::assertSame('lost words and words lost with a reason 7 -> 10 (worst step: PageNumberRemover)', $violations[0]->detail);
    }

    public function testWhenTheBaseIsNotListedOnlyTheLostWordsCount(): void
    {
        $head = $this->score('a', 5, ['listed' => true, 'lossWithReason' => ['rotated' => 40]]);

        self::assertSame([], WordGuardrail::violations(['a' => $this->score('a', 5)], ['a' => $head]));
    }

    public function testADocumentMeasuredOnOneSideOnlyIsNoViolation(): void
    {
        self::assertSame([], WordGuardrail::violations([], ['a' => $this->score('a', 9)]));
        self::assertSame([], WordGuardrail::violations(['a' => $this->score('a', 1)], []));
    }

    public function testAMeasureThatFailsInTheHeadIsAViolation(): void
    {
        $failed = WordScore::fromJson('a', '{"path": "failed", "error": "RuntimeException: boom"}');
        self::assertNotNull($failed);

        $violations = WordGuardrail::violations(['a' => $this->score('a', 5)], ['a' => $failed]);

        self::assertCount(1, $violations);
        self::assertSame(['words', 'a', 'the word measure failed: RuntimeException: boom'], [$violations[0]->kind, $violations[0]->id, $violations[0]->detail]);
    }

    public function testAMeasureMissingInTheHeadIsAViolation(): void
    {
        $violations = WordGuardrail::violations(['a' => $this->score('a', 5), 'b' => $this->score('b', 5)], ['b' => $this->score('b', 5)], ['a']);

        self::assertCount(1, $violations);
        self::assertSame(['words', 'a', 'no word measure in the head snapshot'], [$violations[0]->kind, $violations[0]->id, $violations[0]->detail]);
    }

    public function testAMeasureLostInTheHeadIsNoViolationWhenTheBaseHasNoNumbers(): void
    {
        $failed = WordScore::fromJson('a', '{"path": "failed", "error": "RuntimeException: boom"}');
        self::assertNotNull($failed);
        $noText = $this->score('a', 2, ['path' => 'no-text']);

        self::assertSame([], WordGuardrail::violations(['a' => $failed], ['a' => $failed]), 'failed on both sides');
        self::assertSame([], WordGuardrail::violations(['a' => $noText], ['a' => $failed]), 'no text in the base');
        self::assertSame([], WordGuardrail::violations([], [], ['a']), 'measured on neither side');
        self::assertSame([], WordGuardrail::violations(['a' => $failed], [], ['a']), 'failed in the base, missing in the head');
    }

    public function testWithoutAWorstStepTheViolationSaysSo(): void
    {
        $steps = [['name' => 'reading', 'lost' => 0, 'surplus' => 0]];

        $violations = WordGuardrail::violations(['a' => $this->score('a', 0)], ['a' => $this->score('a', 1, ['steps' => $steps])]);

        self::assertSame('lost words 0 -> 1 (worst step: none)', $violations[0]->detail);
    }

    public function testAChangedReadingPathIsListed(): void
    {
        $changes = WordGuardrail::pathChanges(
            ['a' => $this->score('a', 5), 'b' => $this->score('b', 5)],
            ['a' => $this->score('a', 5, ['path' => 'plain']), 'b' => $this->score('b', 5)],
        );

        self::assertSame(['a: layout -> plain'], $changes);
    }

    public function testDocumentsThatCannotBeComparedAreNoViolation(): void
    {
        $failed = WordScore::fromJson('a', '{"path": "failed", "error": "RuntimeException: boom"}');
        self::assertNotNull($failed);
        $pairs = [
            'stages not traced in the head' => [$this->score('a', 1), $this->score('a', 9, ['stagesTraced' => false])],
            'stages not traced in the base' => [$this->score('a', 1, ['stagesTraced' => false]), $this->score('a', 9)],
            'path changed' => [$this->score('a', 1), $this->score('a', 9, ['path' => 'plain'])],
            'no text' => [$this->score('a', 1, ['path' => 'no-text']), $this->score('a', 9, ['path' => 'no-text'])],
            'measure failed' => [$failed, $this->score('a', 9)],
        ];

        foreach ($pairs as $case => [$base, $head]) {
            self::assertSame([], WordGuardrail::violations(['a' => $base], ['a' => $head]), $case);
        }
    }

    public function testDocumentsThatCannotBeComparedOnTheSamePathAreNamedWithTheReason(): void
    {
        $failed = WordScore::fromJson('d', '{"path": "failed", "error": "RuntimeException: boom"}');
        self::assertNotNull($failed);
        $base = ['a' => $this->score('a', 1), 'b' => $this->score('b', 1), 'c' => $this->score('c', 1, ['path' => 'no-text']), 'd' => $this->score('d', 1), 'e' => $this->score('e', 1)];
        $head = ['a' => $this->score('a', 1, ['stagesTraced' => false]), 'b' => $this->score('b', 1, ['path' => 'plain']), 'c' => $this->score('c', 1, ['path' => 'no-text']), 'd' => $failed, 'e' => $this->score('e', 1)];

        self::assertSame(['a (stages not traced)', 'c (no text)', 'd (measure failed)'], WordGuardrail::notCompared($base, $head));
        self::assertSame(['b: layout -> plain'], WordGuardrail::pathChanges($base, $head));
    }

    /**
     * @param array<string, mixed> $changes
     */
    private function score(string $id, int $lost, array $changes = []): WordScore
    {
        $score = WordScore::fromJson($id, WordScoreTest::json(['lost' => $lost, ...$changes]));
        self::assertNotNull($score);

        return $score;
    }
}
