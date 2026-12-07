<?php

declare(strict_types=1);

namespace PdfReader\Tests\Unit\Corpus;

use PdfReader\Corpus\PageMeasureReport;
use PdfReader\Corpus\PageReference;
use PdfReader\Corpus\PageScore;
use PHPUnit\Framework\TestCase;

final class PageMeasureReportTest extends TestCase
{
    public function testPrintsALinePerPageMarksWrongOnesAndSummarises(): void
    {
        $five = new PageReference('doc-a', 3, PageReference::NUMBER, [5], '5', '');
        $none = new PageReference('doc-longer', 30, PageReference::NONE, [], '-', '');

        $text = (new PageMeasureReport())->render([
            new PageScore($five, '5', true),
            new PageScore($none, '31', false),
        ]);

        self::assertSame(
            "document    page  expected  measured\n"
            . "doc-a       3     5         5\n"
            . "doc-longer  30    -         31 *\n"
            . "summary: pages right: scheme 1/2\n",
            $text,
        );
    }

    public function testListsTheLinesLeftPerDocument(): void
    {
        $report = new PageMeasureReport();

        self::assertSame("header/footer lines left: 5 (doc-a 3, doc-c 2)\n", $report->renderLinesLeft(['doc-a' => 3, 'doc-b' => 0, 'doc-c' => 2]));
        self::assertSame("header/footer lines left: 0\n", $report->renderLinesLeft(['doc-a' => 0]));
    }
}
