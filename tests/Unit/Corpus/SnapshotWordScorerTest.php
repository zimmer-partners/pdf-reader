<?php

declare(strict_types=1);

namespace PdfReader\Tests\Unit\Corpus;

use PdfReader\Corpus\SnapshotWordScorer;
use PHPUnit\Framework\TestCase;

final class SnapshotWordScorerTest extends TestCase
{
    private string $directory;

    protected function setUp(): void
    {
        $this->directory = sys_get_temp_dir() . '/pdfreader-word-scorer-' . bin2hex(random_bytes(4));
        mkdir($this->directory, 0700, true);
    }

    protected function tearDown(): void
    {
        exec('rm -rf ' . escapeshellarg($this->directory));
    }

    public function testADocumentWithAWordsFileIsScoredAndOneWithoutIsNotMeasured(): void
    {
        file_put_contents($this->directory . '/a.txt', "x\n");
        file_put_contents($this->directory . '/a.words.json', WordScoreTest::json());
        file_put_contents($this->directory . '/b.txt', "x\n");

        $result = (new SnapshotWordScorer())->scores($this->directory);

        self::assertSame(['a'], array_keys($result['scores']));
        self::assertSame(200, $result['scores']['a']->words);
        self::assertSame(['b'], $result['notMeasured']);
    }

    public function testABrokenWordsFileIsNotMeasured(): void
    {
        file_put_contents($this->directory . '/a.txt', "x\n");
        file_put_contents($this->directory . '/a.words.json', '{broken');

        $result = (new SnapshotWordScorer())->scores($this->directory);

        self::assertSame([], $result['scores']);
        self::assertSame(['a'], $result['notMeasured']);
    }

    public function testTheDocumentsAreInNaturalOrderAndOtherTextFilesAreNoDocuments(): void
    {
        foreach (['doc10', 'doc9'] as $id) {
            file_put_contents($this->directory . '/' . $id . '.txt', "x\n");
            file_put_contents($this->directory . '/' . $id . '.words.json', WordScoreTest::json());
        }

        file_put_contents($this->directory . '/Notes.txt', "x\n");

        self::assertSame(['doc9', 'doc10'], array_map('strval', array_keys((new SnapshotWordScorer())->scores($this->directory)['scores'])));
    }
}
