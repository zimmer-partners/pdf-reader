<?php

declare(strict_types=1);

namespace PdfReader\Tests\Unit\Corpus;

use PdfReader\Corpus\PageReference;
use PdfReader\Corpus\PagesJsonFormatter;
use PdfReader\Corpus\SnapshotPageScorer;
use PHPUnit\Framework\TestCase;

final class SnapshotPageScorerTest extends TestCase
{
    private string $directory;

    protected function setUp(): void
    {
        $this->directory = sys_get_temp_dir() . '/pages-' . bin2hex(random_bytes(4));
        mkdir($this->directory);
    }

    protected function tearDown(): void
    {
        array_map(unlink(...), glob($this->directory . '/*') ?: []);
        rmdir($this->directory);
    }

    public function testScoresTheReferencePagesAgainstThePageFiles(): void
    {
        file_put_contents($this->directory . '/doc.pages.json', PagesJsonFormatter::json([[3], []], [[], []]));
        $references = [
            new PageReference('doc', 1, PageReference::NUMBER, [3], '3', ''),
            new PageReference('doc', 2, PageReference::NUMBER, [4], '4', ''),
            new PageReference('doc', 3, PageReference::NONE, [], '-', ''),
        ];

        $scores = (new SnapshotPageScorer())->scores($this->directory, $references);

        self::assertSame([true, false, false], array_map(static fn($score): bool => $score->isRight, $scores));
        self::assertSame('page missing', $scores[2]->measured);
    }

    public function testTheSidesOfTheNumbersTellTheHalvesOfASpread(): void
    {
        file_put_contents($this->directory . '/doc.pages.json', PagesJsonFormatter::json([[1], [], [2, 3]], [[], [], []], [[1], [], [0, 1]]));
        $references = [
            new PageReference('doc', 1, PageReference::SPREAD, [null, 1], '-+1', ''),
            new PageReference('doc', 2, PageReference::SPREAD, [null, null], '-+-', ''),
            new PageReference('doc', 3, PageReference::SPREAD, [2, 3], '2+3', ''),
        ];

        $scores = (new SnapshotPageScorer())->scores($this->directory, $references);

        self::assertSame(['-+1', '-+-', '2+3'], array_map(static fn($score): string => $score->measured, $scores));
        self::assertSame([true, true, true], array_map(static fn($score): bool => $score->isRight, $scores));
    }

    public function testASnapshotWithoutPageFilesNamesTheWayToMakeThem(): void
    {
        file_put_contents($this->directory . '/doc.txt', 'x');

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('has no page files');

        (new SnapshotPageScorer())->scores($this->directory, [new PageReference('doc', 1, PageReference::NONE, [], '-', '')]);
    }

    public function testAMissingFileOfAReferencedDocumentIsAnError(): void
    {
        file_put_contents($this->directory . '/doc.pages.json', PagesJsonFormatter::json([[]], [[]]));

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('other.pages.json is missing');

        (new SnapshotPageScorer())->scores($this->directory, [new PageReference('other', 1, PageReference::NONE, [], '-', '')]);
    }

    public function testCountsTheHeaderAndFooterLinesLeftPerDocument(): void
    {
        file_put_contents($this->directory . '/doc-b.pages.json', PagesJsonFormatter::json([[], []], [[['footer', 'a']], [['header', 'b'], ['footer', 'c']]]));
        file_put_contents($this->directory . '/doc-a.pages.json', PagesJsonFormatter::json([[1]], [[]]));

        self::assertSame(['doc-a' => 0, 'doc-b' => 3], (new SnapshotPageScorer())->countLinesLeft($this->directory));
    }

    public function testAMalformedPageFileIsAnError(): void
    {
        file_put_contents($this->directory . '/doc.pages.json', '{"pages": [{"page": "x"}]}');

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('is no page file');

        (new SnapshotPageScorer())->scores($this->directory, [new PageReference('doc', 1, PageReference::NONE, [], '-', '')]);
    }
}
