<?php

declare(strict_types=1);

namespace PdfReader\Tests\Unit\Corpus;

use PdfReader\Completeness\RemovalReason;
use PdfReader\Corpus\LossReference;
use PdfReader\Corpus\LossScore;
use PdfReader\Corpus\SnapshotLossScorer;
use PHPUnit\Framework\TestCase;

final class SnapshotLossScorerTest extends TestCase
{
    private string $directory;

    protected function setUp(): void
    {
        $this->directory = sys_get_temp_dir() . '/losses-' . bin2hex(random_bytes(4));
        mkdir($this->directory);
    }

    protected function tearDown(): void
    {
        array_map(unlink(...), glob($this->directory . '/*') ?: []);
        rmdir($this->directory);
    }

    public function testAPageIsRightWhenItsWordsOutAreTheExpectedOnesAndNothingElseIsLost(): void
    {
        $this->writeWords('doc', [
            'lossWithReasonByPage' => ['3' => ['rotated' => 20, 'text-of-a-graphic' => 7, 'unreadably-small' => 4], '5' => ['rotated' => 9]],
            'lostCountByPage' => ['4' => 2, '6' => 1],
        ]);

        $scores = (new SnapshotLossScorer())->scores($this->directory, [
            new LossReference('doc', 3, 'diagram', 27, 0, 'the other reason does not count'),
            new LossReference('doc', 5, 'sideways-page', 0, 0, 'must be read, 9 words are out'),
            new LossReference('doc', 4, 'form', 0, 0, 'nothing out, but 2 words lost without a reason'),
            new LossReference('doc', 6, 'form', 0, 1, 'one lost word is the known blur'),
            new LossReference('doc', 7, 'form', 0, 0, 'a page without any loss'),
        ]);

        self::assertSame([true, false, false, true, true], array_map(static fn(LossScore $score): bool => $score->isRight, $scores));
        self::assertSame([27, 9, 0, 0, 0], array_map(static fn(LossScore $score): ?int => $score->measuredWordsOut, $scores));
        self::assertSame([0, 0, 2, 1, 0], array_map(static fn(LossScore $score): ?int => $score->measuredWordsLost, $scores));
        self::assertSame([true, true, true, true, true], array_map(static fn(LossScore $score): bool => $score->isMeasured, $scores));
    }

    public function testAPageWithFewerWordsOutThanExpectedIsWrong(): void
    {
        $this->writeWords('doc', ['lossWithReasonByPage' => [], 'lostCountByPage' => []]);

        $scores = (new SnapshotLossScorer())->scores($this->directory, [new LossReference('doc', 3, 'diagram', 27, 0, 'the labels entered the document')]);

        self::assertTrue($scores[0]->isMeasured);
        self::assertSame(0, $scores[0]->measuredWordsOut);
        self::assertFalse($scores[0]->isRight);
    }

    public function testADocumentWithoutAWordsFileIsNotMeasured(): void
    {
        $scores = (new SnapshotLossScorer())->scores($this->directory, [new LossReference('doc', 3, 'diagram', 27, 0, '')]);

        self::assertFalse($scores[0]->isMeasured);
        self::assertFalse($scores[0]->isRight);
        self::assertNull($scores[0]->measuredWordsOut);
        self::assertNull($scores[0]->measuredWordsLost);
    }

    public function testAWordsFileWithoutTheLossPerPageIsNotMeasured(): void
    {
        $this->writeWords('doc', ['lostCountByPage' => []]);

        $scores = (new SnapshotLossScorer())->scores($this->directory, [new LossReference('doc', 3, 'form', 0, 0, '')]);

        self::assertFalse($scores[0]->isMeasured);
    }

    public function testAWordsFileOfBrokenJsonIsNotMeasured(): void
    {
        file_put_contents($this->directory . '/doc.words.json', '{"path": "layout",');

        $scores = (new SnapshotLossScorer())->scores($this->directory, [new LossReference('doc', 3, 'form', 0, 0, '')]);

        self::assertFalse($scores[0]->isMeasured);
    }

    public function testADocumentWhoseMeasureFailedIsNotMeasured(): void
    {
        file_put_contents($this->directory . '/doc.words.json', json_encode(['path' => 'failed', 'error' => 'RuntimeException: no']));

        $scores = (new SnapshotLossScorer())->scores($this->directory, [new LossReference('doc', 3, 'form', 0, 0, '')]);

        self::assertFalse($scores[0]->isMeasured);
    }

    public function testADocumentWithoutTextIsNotMeasured(): void
    {
        $this->writeWords('doc', ['path' => 'no-text', 'lossWithReasonByPage' => []]);

        $scores = (new SnapshotLossScorer())->scores($this->directory, [new LossReference('doc', 3, 'form', 0, 0, '')]);

        self::assertFalse($scores[0]->isMeasured);
    }

    public function testAPageThatLosesFewerWordsThanAllowedIsRight(): void
    {
        $this->writeWords('doc', ['lossWithReasonByPage' => [], 'lostCountByPage' => ['3' => 1]]);

        $scores = (new SnapshotLossScorer())->scores($this->directory, [new LossReference('doc', 3, 'form', 0, 2, '')]);

        self::assertTrue($scores[0]->isRight);
    }

    public function testTheReasonsAreReasonsOfTheListOfRemovedText(): void
    {
        self::assertSame(
            [RemovalReason::Rotated->value, RemovalReason::TextOfAGraphic->value],
            SnapshotLossScorer::REASONS,
        );
    }

    /**
     * @param array<string, mixed> $changes
     */
    private function writeWords(string $id, array $changes): void
    {
        file_put_contents($this->directory . '/' . $id . '.words.json', WordScoreTest::json(['listed' => true, ...$changes]));
    }
}
