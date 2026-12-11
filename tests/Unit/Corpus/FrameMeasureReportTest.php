<?php

declare(strict_types=1);

namespace PdfReader\Tests\Unit\Corpus;

use PdfReader\Corpus\FrameMeasureReport;
use PdfReader\Corpus\FrameReference;
use PdfReader\Corpus\FrameScore;
use PHPUnit\Framework\TestCase;

final class FrameMeasureReportTest extends TestCase
{
    public function testPrintsALinePerPageMarksWrongOnesAndSummarises(): void
    {
        $right = new FrameReference('doc-a', 3, 100, 900, true, true, false, '100-900 y y n', '');
        $wrong = new FrameReference('doc-longer', 30, 100, 900, true, true, false, '100-900 y y n', '');

        $text = (new FrameMeasureReport())->render([
            new FrameScore($right, '104-905 y y n', true, true, true, true, true),
            new FrameScore($wrong, '104-905 n y n', false, true, false, true, true),
        ]);

        self::assertSame(
            "document    page  expected       measured\n"
            . "doc-a       3     100-900 y y n  104-905 y y n\n"
            . "doc-longer  30    100-900 y y n  104-905 n y n *\n"
            . "summary: pages right: 1/2; frames 2/2, headers 1/2, footers 2/2, footnotes 2/2\n",
            $text,
        );
    }
}
