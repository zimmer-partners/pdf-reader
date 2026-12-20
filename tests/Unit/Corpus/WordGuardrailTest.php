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

    public function testADocumentMeasuredOnOneSideOnlyIsNoViolation(): void
    {
        self::assertSame([], WordGuardrail::violations([], ['a' => $this->score('a', 9)]));
        self::assertSame([], WordGuardrail::violations(['a' => $this->score('a', 1)], []));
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
