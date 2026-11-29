<?php

declare(strict_types=1);

namespace PdfReader\Tests\Unit\Corpus;

use PdfReader\Corpus\DocumentCounts;
use PdfReader\Corpus\SnapshotSummary;
use PHPUnit\Framework\TestCase;

final class SnapshotSummaryTest extends TestCase
{
    private const LINES = [
        'TITLE: Anzug',
        '[H1] 1. Einleitung',
        '[PARAGRAPH] Ein Satz.',
        '[Q PARAGRAPH] «Zitat.»',
        '[LI1 1.] Frage?',
        '[Q LI1 •] Punkt',
        '[TABLE 2x2] a b c d',
        '[FIGURE-HINT p5 n2]',
        '[GRAPHIC-HINT p6 n1]',
        '[FN 1] Quelle',
        '[TABLE-OF-CONTENTS] Inhalt',
    ];

    public function testCountsTheBlocksOfADocument(): void
    {
        $counts = DocumentCounts::fromLines(self::LINES);

        self::assertFalse($counts->failed);
        self::assertSame(
            ['blocks' => 10, 'headings' => 1, 'paragraphs' => 2, 'lists' => 2, 'tables' => 1, 'figures' => 1, 'graphics' => 1, 'footnotes' => 1, 'quoted' => 2, 'contents' => 1, 'characters' => 60],
            $counts->counts,
        );
    }

    public function testAFailedDocumentHasNoCounts(): void
    {
        $counts = DocumentCounts::fromLines(['FAILED: RuntimeException: kaputt']);

        self::assertTrue($counts->failed);
        self::assertSame(0, $counts->count('blocks'));
    }

    public function testWritesAndReadsTheTable(): void
    {
        $summary = new SnapshotSummary(
            ['22.5123.03' => DocumentCounts::fromLines(self::LINES), '26.5151.02' => new DocumentCounts([], true)],
            ['label' => '2.6.2@abc1234', 'poppler' => '26.10.0'],
        );

        $restored = SnapshotSummary::fromTsv($summary->toTsv(), $summary->meta);

        self::assertEquals($summary, $restored);
        self::assertStringStartsWith("number\tfailed\tblocks\theadings", $summary->toTsv());
    }

    public function testRefusesATableWithOtherColumns(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        SnapshotSummary::fromTsv("number\tfailed\tblocks\n26.5151.02\t0\t5\n");
    }

    public function testReadsASnapshotDirectoryAndSavesAndLoadsItsSummary(): void
    {
        $directory = sys_get_temp_dir() . '/pdfreader-snapshot-' . bin2hex(random_bytes(4));
        mkdir($directory);

        try {
            file_put_contents($directory . '/22.5123.03.txt', implode("\n", self::LINES) . "\n");
            file_put_contents($directory . '/26.5151.02.txt', "FAILED: RuntimeException: kaputt\n");
            file_put_contents($directory . '/not a document.txt', 'is no document');

            $summary = SnapshotSummary::fromSnapshotDirectory($directory)->withMeta(['label' => 'x', 'poppler' => '1']);
            $summary->save($directory);

            self::assertSame(['22.5123.03', '26.5151.02'], array_keys($summary->documents));
            self::assertEquals($summary, SnapshotSummary::load($directory));
        } finally {
            exec('rm -rf ' . escapeshellarg($directory));
        }
    }
}
