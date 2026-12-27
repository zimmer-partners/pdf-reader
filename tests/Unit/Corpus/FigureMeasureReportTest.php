<?php

declare(strict_types=1);

namespace PdfReader\Tests\Unit\Corpus;

use PdfReader\Corpus\FigureMeasureReport;
use PdfReader\Corpus\FigureReference;
use PdfReader\Corpus\FigureScore;
use PHPUnit\Framework\TestCase;

final class FigureMeasureReportTest extends TestCase
{
    public function testListsTheWrongAndUnmeasuredPagesAndCountsPerCaseAndInAll(): void
    {
        $scores = [
            FigureScore::measured(new FigureReference('doc-a', 1, 'picture', 1, 1, ''), 1, 0),
            FigureScore::measured(new FigureReference('doc-a', 2, 'collage', 1, 4, ''), 4, 0),
            FigureScore::measured(new FigureReference('doc-b', 30, 'mixed', 1, 1, ''), 0, 1),
            FigureScore::measured(new FigureReference('doc-b', 4, 'decoration', 0, 0, ''), 2, 0),
            FigureScore::measured(new FigureReference('doc-a', 5, 'decoration', 0, 0, ''), 0, 0),
            FigureScore::measured(new FigureReference('doc-a', 6, 'picture', 1, 1, ''), 1, 1),
            FigureScore::notMeasured(new FigureReference('doc-c', 1, 'picture', 2, 2, '')),
        ];

        self::assertSame(
            "document  page  case        expected   measured\n"
            . "doc-a     2     collage     figures 1  figures 4\n"
            . "doc-b     30    mixed       figures 1  figures 0, graphics 1\n"
            . "doc-b     4     decoration  figures 0  figures 2\n"
            . "doc-c     1     picture     figures 2  not measured\n"
            . "summary:\n"
            . "picture: pages 2, presence right 2, count right 2, figure without a figure hint 0, a graphic hint instead 0, figure hint without a figure 0\n"
            . "collage: pages 1, presence right 1, count right 0, figure without a figure hint 0, a graphic hint instead 0, figure hint without a figure 0\n"
            . "mixed: pages 1, presence right 0, count right 0, figure without a figure hint 1, a graphic hint instead 1, figure hint without a figure 0\n"
            . "decoration: pages 2, presence right 1, count right 1, figure without a figure hint 0, a graphic hint instead 0, figure hint without a figure 1\n"
            . "all: pages 6, presence right 4, count right 3, figure without a figure hint 1, a graphic hint instead 1, figure hint without a figure 1\n"
            . "not measured: 1 (doc-c 1)\n",
            (new FigureMeasureReport())->render($scores),
        );
    }

    public function testAFigureWithoutAnyHintHasNoGraphicHintInstead(): void
    {
        $scores = [FigureScore::measured(new FigureReference('doc', 2, 'picture', 1, 1, ''), 0, 0)];

        self::assertStringEndsWith(
            "all: pages 1, presence right 0, count right 0, figure without a figure hint 1, a graphic hint instead 0, figure hint without a figure 0\n",
            (new FigureMeasureReport())->render($scores),
        );
    }

    public function testNamesAllUnmeasuredPagesAfterTheTotals(): void
    {
        $scores = [
            FigureScore::notMeasured(new FigureReference('doc-c', 1, 'picture', 2, 2, '')),
            FigureScore::notMeasured(new FigureReference('doc-d', 7, 'scan', 0, 0, '')),
        ];

        self::assertStringEndsWith(
            "figure hint without a figure 0\nnot measured: 2 (doc-c 1, doc-d 7)\n",
            (new FigureMeasureReport())->render($scores),
        );
    }

    public function testWithoutReferencesTheSummaryCountsNothing(): void
    {
        self::assertStringEndsWith(
            "summary:\nall: pages 0, presence right 0, count right 0, figure without a figure hint 0, a graphic hint instead 0, figure hint without a figure 0\n",
            (new FigureMeasureReport())->render([]),
        );
    }
}
