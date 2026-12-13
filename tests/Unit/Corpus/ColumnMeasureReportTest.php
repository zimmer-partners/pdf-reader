<?php

declare(strict_types=1);

namespace PdfReader\Tests\Unit\Corpus;

use PdfReader\Corpus\ColumnMeasureReport;
use PdfReader\Corpus\ColumnReference;
use PdfReader\Corpus\ColumnScore;
use PHPUnit\Framework\TestCase;

final class ColumnMeasureReportTest extends TestCase
{
    public function testPrintsALinePerPageMarksWrongOnesAndSummarises(): void
    {
        $two = new ColumnReference('doc-a', 2, ColumnReference::COLUMNS, 2, [], '2', '');
        $table = new ColumnReference('doc-longer', 30, ColumnReference::TABLE, 0, [], 'table', '');

        $text = (new ColumnMeasureReport())->render([
            new ColumnScore($two, '2', true),
            new ColumnScore($table, '2', false),
        ]);

        self::assertSame(
            "document    page  expected  measured\n"
            . "doc-a       2     2         2\n"
            . "doc-longer  30    table     2 *\n"
            . "summary: pages right: 1/2\n",
            $text,
        );
    }

    public function testListsTheUnclearRegionsOfTheSnapshotPerDocument(): void
    {
        $report = new ColumnMeasureReport();

        self::assertSame("unclear regions: 5 (doc-a 3, doc-c 2)\n", $report->renderUnclearRegions(['doc-a' => 3, 'doc-b' => 0, 'doc-c' => 2]));
        self::assertSame("unclear regions: 0\n", $report->renderUnclearRegions(['doc-a' => 0]));
    }
}
