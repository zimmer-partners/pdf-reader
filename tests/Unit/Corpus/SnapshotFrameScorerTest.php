<?php

declare(strict_types=1);

namespace PdfReader\Tests\Unit\Corpus;

use PdfReader\Corpus\FrameReference;
use PdfReader\Corpus\FramesJsonFormatter;
use PdfReader\Corpus\SnapshotFrameScorer;
use PHPUnit\Framework\TestCase;

final class SnapshotFrameScorerTest extends TestCase
{
    private string $directory;

    protected function setUp(): void
    {
        $this->directory = sys_get_temp_dir() . '/frames-' . bin2hex(random_bytes(4));
        mkdir($this->directory);
    }

    protected function tearDown(): void
    {
        array_map(unlink(...), glob($this->directory . '/*') ?: []);
        rmdir($this->directory);
    }

    public function testScoresTheReferencePagesAgainstTheFrameFiles(): void
    {
        file_put_contents($this->directory . '/doc.frames.json', FramesJsonFormatter::json([
            ['frame' => [100, 900], 'hasHeader' => true, 'hasFooter' => false, 'hasFootnotes' => false],
            ['frame' => null, 'hasHeader' => false, 'hasFooter' => false, 'hasFootnotes' => false],
        ]));
        $references = [
            new FrameReference('doc', 1, 100, 900, true, false, false, '100-900 y n n', ''),
            new FrameReference('doc', 2, 100, 900, false, false, false, '100-900 n n n', ''),
            new FrameReference('doc', 3, null, null, false, false, false, '- n n n', ''),
        ];

        $scores = (new SnapshotFrameScorer())->scores($this->directory, $references);

        self::assertSame([true, false, false], array_map(static fn($score): bool => $score->isRight, $scores));
        self::assertSame('page missing', $scores[2]->measured);
    }

    public function testASnapshotWithoutFrameFilesNamesTheWayToMakeThem(): void
    {
        file_put_contents($this->directory . '/doc.txt', 'x');

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('has no frame files');

        (new SnapshotFrameScorer())->scores($this->directory, []);
    }

    public function testAMissingFileOfAReferencedDocumentIsNamed(): void
    {
        file_put_contents($this->directory . '/other.frames.json', FramesJsonFormatter::json([]));

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('doc.frames.json is missing in the snapshot');

        (new SnapshotFrameScorer())->scores($this->directory, [new FrameReference('doc', 1, null, null, false, false, false, '- n n n', '')]);
    }

    public function testAMalformedFrameFileIsNamed(): void
    {
        file_put_contents($this->directory . '/doc.frames.json', '{"pages": [{"page": "x"}]}');

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('is no frame file');

        (new SnapshotFrameScorer())->scores($this->directory, [new FrameReference('doc', 1, null, null, false, false, false, '- n n n', '')]);
    }
}
