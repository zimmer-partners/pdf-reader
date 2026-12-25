<?php

declare(strict_types=1);

namespace PdfReader\Tests\Unit\Corpus;

use PdfReader\Corpus\LossMeasureReport;
use PdfReader\Corpus\LossReference;
use PdfReader\Corpus\LossScore;
use PHPUnit\Framework\TestCase;

final class LossMeasureReportTest extends TestCase
{
    public function testPrintsALinePerPageAndCountsThePagesRightPerCase(): void
    {
        $scores = [
            LossScore::measured(new LossReference('doc-a', 30, 'sideways-page', 0, 0, ''), 120, 0, false),
            LossScore::measured(new LossReference('doc-b', 3, 'diagram', 27, 0, ''), 27, 0, true),
            LossScore::measured(new LossReference('doc-b', 4, 'diagram', 27, 1, ''), 27, 3, false),
            LossScore::notMeasured(new LossReference('doc-c', 1, 'form', 0, 0, '')),
        ];

        $text = (new LossMeasureReport())->render($scores);

        self::assertSame(
            "document  page  case           expected        measured\n"
            . "doc-a     30    sideways-page  out 0           out 120 *\n"
            . "doc-b     3     diagram        out 27          out 27\n"
            . "doc-b     4     diagram        out 27, lost 1  out 27, lost 3 *\n"
            . "doc-c     1     form           out 0           not measured\n"
            . "summary: pages right: 1/3; sideways-page 0/1, diagram 1/2; not measured: 1 (doc-c 1)\n",
            $text,
        );
    }

    public function testWithoutPagesNotMeasuredTheSummaryEndsAfterTheCases(): void
    {
        $scores = [LossScore::measured(new LossReference('doc', 2, 'diagram', 0, 0, ''), 0, 0, true)];

        self::assertStringEndsWith("summary: pages right: 1/1; diagram 1/1\n", (new LossMeasureReport())->render($scores));
    }

    public function testAPageOfAnObservedCaseIsMarkedButCountsForNoFigureOfThePagesRight(): void
    {
        $scores = [
            LossScore::measured(new LossReference('doc', 1, 'form', 0, 0, ''), 132, 0, false),
            LossScore::measured(new LossReference('doc', 2, 'diagram', 5, 0, ''), 5, 0, true),
            LossScore::measured(new LossReference('doc', 4, 'form', 0, 0, ''), 0, 0, true),
        ];

        $text = (new LossMeasureReport())->render($scores);

        self::assertStringContainsString("doc       1     form     out 0     out 132 *\n", $text);
        self::assertStringEndsWith("summary: pages right: 1/1; diagram 1/1; observed, no target: form 1/2\n", $text);
    }

    public function testWithObservedPagesOnlyNoPageIsCountedAsRight(): void
    {
        $scores = [LossScore::measured(new LossReference('doc', 4, 'form', 0, 0, ''), 0, 0, true)];

        self::assertStringEndsWith("summary: pages right: 0/0; observed, no target: form 1/1\n", (new LossMeasureReport())->render($scores));
    }

    public function testTheCasesOfTheSummaryStandInTheirOwnOrderNotInThatOfThePages(): void
    {
        $scores = [
            LossScore::measured(new LossReference('doc', 2, 'diagram', 5, 0, ''), 5, 0, true),
            LossScore::measured(new LossReference('doc', 3, 'sideways-page', 0, 0, ''), 0, 0, true),
        ];

        self::assertStringEndsWith("summary: pages right: 2/2; sideways-page 1/1, diagram 1/1\n", (new LossMeasureReport())->render($scores));
    }

    public function testWithoutReferencesTheSummaryCountsNothing(): void
    {
        self::assertStringEndsWith("summary: pages right: 0/0\n", (new LossMeasureReport())->render([]));
    }
}
