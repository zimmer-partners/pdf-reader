<?php

declare(strict_types=1);

namespace PdfReader\Tests\Unit\Corpus;

use PdfReader\Corpus\FigureReference;
use PdfReader\Corpus\FigureScore;
use PdfReader\Corpus\SnapshotFigureScorer;
use PHPUnit\Framework\TestCase;

final class SnapshotFigureScorerTest extends TestCase
{
    private string $directory;

    protected function setUp(): void
    {
        $this->directory = sys_get_temp_dir() . '/figures-' . bin2hex(random_bytes(4));
        mkdir($this->directory);
    }

    protected function tearDown(): void
    {
        array_map(unlink(...), glob($this->directory . '/*') ?: []);
        rmdir($this->directory);
    }

    public function testMeasuresTheFiguresAndTheGraphicsOfAPage(): void
    {
        $this->writeSnapshot('doc', ['[H1] Title', '[FIGURE-HINT p4 n6]', '[GRAPHIC-HINT p4 n1]']);

        [$score] = $this->scores([$this->reference('doc', 4, 1)]);

        self::assertTrue($score->isMeasured);
        self::assertSame(6, $score->figuresHinted);
        self::assertSame(1, $score->graphicsHinted);
        self::assertTrue($score->hasRightPresence());
        self::assertFalse($score->hasRightCount());
    }

    public function testSumsSeveralHintsOfOnePageAndLeavesThoseOfOtherPages(): void
    {
        $this->writeSnapshot('doc', [
            '[FIGURE-HINT p4 n2]',
            '[Q FIGURE-HINT p4 n1]',
            '[FIGURE-HINT p5 n7]',
            '[GRAPHIC-HINT p4 n1]',
            '[GRAPHIC-HINT p4 n2]',
            '[GRAPHIC-HINT p40 n9]',
            '[P] the text [FIGURE-HINT p4 n5] quoted in a paragraph',
        ]);

        [$score] = $this->scores([$this->reference('doc', 4, 3)]);

        self::assertSame(3, $score->figuresHinted);
        self::assertSame(3, $score->graphicsHinted);
        self::assertTrue($score->hasRightCount());
    }

    public function testAPageWithoutHintLinesAgainstNoFigureIsRightInBoth(): void
    {
        $this->writeSnapshot('doc', ['[P] text']);

        [$score] = $this->scores([$this->reference('doc', 4, 0)]);

        self::assertSame(0, $score->figuresHinted);
        self::assertSame(0, $score->graphicsHinted);
        self::assertTrue($score->hasRightPresence());
        self::assertTrue($score->hasRightCount());
    }

    public function testAGraphicHintIsNoFigureHint(): void
    {
        $this->writeSnapshot('doc', ['[GRAPHIC-HINT p4 n1]', '[FIGURE-HINT p5 n1]']);

        [$figure, $none] = $this->scores([$this->reference('doc', 4, 1), $this->reference('doc', 5, 0)]);

        self::assertFalse($figure->hasRightPresence());
        self::assertFalse($none->hasRightPresence());
    }

    public function testADocumentWithoutASnapshotFileIsNotMeasured(): void
    {
        [$score] = $this->scores([$this->reference('doc', 4, 0)]);

        self::assertFalse($score->isMeasured);
        self::assertNull($score->figuresHinted);
        self::assertNull($score->graphicsHinted);
        self::assertFalse($score->hasRightPresence());
        self::assertFalse($score->hasRightCount());
    }

    public function testADocumentThatCouldNotBeStructuredIsNotMeasured(): void
    {
        $this->writeSnapshot('doc', ['FAILED: RuntimeException: no']);

        [$score] = $this->scores([$this->reference('doc', 4, 0)]);

        self::assertFalse($score->isMeasured);
    }

    public function testALineOfTextThatStartsLikeAFailureFurtherDownDoesNotHideTheDocument(): void
    {
        $this->writeSnapshot('doc', ['[FIGURE-HINT p4 n1]', 'FAILED: is only text here']);

        [$score] = $this->scores([$this->reference('doc', 4, 1)]);

        self::assertSame(1, $score->figuresHinted);
    }

    private function reference(string $id, int $page, int $figures): FigureReference
    {
        return new FigureReference($id, $page, 'picture', $figures, $figures, '');
    }

    /**
     * @param list<FigureReference> $references
     *
     * @return list<FigureScore>
     */
    private function scores(array $references): array
    {
        return (new SnapshotFigureScorer())->scores($this->directory, $references);
    }

    /**
     * @param list<string> $lines
     */
    private function writeSnapshot(string $id, array $lines): void
    {
        file_put_contents($this->directory . '/' . $id . '.txt', implode("\n", $lines) . "\n");
    }
}
