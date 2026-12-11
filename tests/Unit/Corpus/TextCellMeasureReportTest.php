<?php

declare(strict_types=1);

namespace PdfReader\Tests\Unit\Corpus;

use PdfReader\Corpus\TextCellMeasureReport;
use PdfReader\Corpus\TextCellReference;
use PdfReader\Corpus\TextCellScore;
use PHPUnit\Framework\TestCase;

final class TextCellMeasureReportTest extends TestCase
{
    public function testPrintsALinePerPageMarksWrongOnesAndSummarises(): void
    {
        $right = new TextCellReference('doc-a', 3, 3, 2, [], '3x2', '');
        $wrong = new TextCellReference('doc-longer', 30, 4, 2, [], '4x2', '');
        $counter = new TextCellReference('doc-a', 4, null, null, [], 'no table', '');

        $text = (new TextCellMeasureReport())->render([
            new TextCellScore($right, '3x2 cells 6/6', true, true, true, 6, 6),
            new TextCellScore($wrong, '3x2 cells 4/8', false, true, false, 4, 8),
            new TextCellScore($counter, 'no table', true, false, false, 0, 0),
        ]);

        self::assertSame(
            "document    page  expected  measured\n"
            . "doc-a       3     3x2       3x2 cells 6/6\n"
            . "doc-longer  30    4x2       3x2 cells 4/8 *\n"
            . "doc-a       4     no table  no table\n"
            . "summary: pages right: 2/3; tables found 2/2, shapes 1/2, cells right 10/14\n",
            $text,
        );
    }
}
