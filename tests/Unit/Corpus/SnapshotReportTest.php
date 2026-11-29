<?php

declare(strict_types=1);

namespace PdfReader\Tests\Unit\Corpus;

use PdfReader\Corpus\ComparisonResult;
use PdfReader\Corpus\DocumentChange;
use PdfReader\Corpus\SnapshotReport;
use PdfReader\Corpus\SnapshotSummary;
use PdfReader\Corpus\Violation;
use PHPUnit\Framework\TestCase;

final class SnapshotReportTest extends TestCase
{
    public function testWritesAShortReportOfAChangedCorpus(): void
    {
        $base = new SnapshotSummary(['a' => $this->empty(), 'b' => $this->empty(), 'c' => $this->empty()], ['label' => '2.6.2@aaa1111', 'poppler' => '26.10.0']);
        $head = new SnapshotSummary(['a' => $this->empty(), 'b' => $this->empty(), 'c' => $this->empty()], ['label' => 'HEAD@bbb2222', 'poppler' => '26.10.0']);
        $result = new ComparisonResult(
            1,
            [new DocumentChange('26.5151.02', ['headings' => 4, 'footnotes' => 13, 'characters' => -12]), new DocumentChange('22.5123.03', ['lists' => -2, 'quoted' => 23])],
            [new Violation('tables', '26.1326.01', 'tables 3 -> 2')],
            1,
            ['24.5311.02'],
        );

        self::assertSame(
            implode("\n", [
                'corpus: 3 documents, base 2.6.2@aaa1111 (poppler 26.10.0), head HEAD@bbb2222 (poppler 26.10.0)',
                'unchanged: 1 documents',
                'changed: 2',
                '  26.5151.02  headings +4  footnotes +13  text -12',
                '  22.5123.03  list items -2  quoted +23',
                'only in the head: 1 documents',
                'guardrails: 1 violations (1 accepted)',
                '  tables 26.1326.01: tables 3 -> 2',
                '',
            ]),
            (new SnapshotReport())->render($base, $head, $result),
        );
    }

    public function testSaysSoWhenTheGuardrailsHold(): void
    {
        $summary = new SnapshotSummary([], ['label' => 'x', 'poppler' => '1']);

        $text = (new SnapshotReport())->render($summary, $summary, new ComparisonResult(0, [], [], 0, []));

        self::assertStringContainsString("changed: 0\nguardrails: ok\n", $text);
    }

    public function testNamesDifferentPopplerVersions(): void
    {
        $base = new SnapshotSummary([], ['label' => 'a', 'poppler' => '20.11.0']);
        $head = new SnapshotSummary([], ['label' => 'b', 'poppler' => '26.10.0']);

        self::assertStringContainsString('note: the snapshots were made with different poppler versions (20.11.0 and 26.10.0)', (new SnapshotReport())->render($base, $head, new ComparisonResult(0, [], [], 0, [])));
    }

    public function testCutsALongListOfChanges(): void
    {
        $changes = array_map(static fn(int $index): DocumentChange => new DocumentChange(sprintf('26.%04d.01', $index), ['headings' => 1]), range(1, 5));
        $summary = new SnapshotSummary([], ['label' => 'x', 'poppler' => '1']);

        $text = (new SnapshotReport())->render($summary, $summary, new ComparisonResult(0, $changes, [], 0, []), 3);

        self::assertStringContainsString("  26.0003.01  headings +1\n  ... and 2 more\n", $text);
        self::assertStringNotContainsString('26.0004.01', $text);
    }

    private function empty(): \PdfReader\Corpus\DocumentCounts
    {
        return new \PdfReader\Corpus\DocumentCounts([]);
    }
}
