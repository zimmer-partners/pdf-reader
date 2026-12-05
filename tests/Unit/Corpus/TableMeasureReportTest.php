<?php

declare(strict_types=1);

namespace PdfReader\Tests\Unit\Corpus;

use PdfReader\Corpus\TableMeasureReport;
use PdfReader\Corpus\TableScore;
use PHPUnit\Framework\TestCase;

final class TableMeasureReportTest extends TestCase
{
    public function testRendersOneLinePerTableAndASummary(): void
    {
        $scores = [
            new TableScore('fkom-eckwerte', true, true, 20, 22, []),
            new TableScore('zh-uebersicht', false, false, 0, 31, ['1’234', '5.6']),
        ];

        $expected = "table          found  shape  exact rows  missing numbers\n"
            . "fkom-eckwerte  yes    yes    20/22       0\n"
            . "zh-uebersicht  no     no     0/31        2\n"
            . "summary: 1/2 found, 1/2 shapes, exact rows 20/53 (37.7 %), 2 missing numbers\n";

        self::assertSame($expected, (new TableMeasureReport())->render($scores));
    }

    public function testPadsTheIdColumnToTheHeaderWhenTheIdsAreShorter(): void
    {
        $expected = "table  found  shape  exact rows  missing numbers\n"
            . "a      yes    no     1/2         0\n"
            . "summary: 1/1 found, 0/1 shapes, exact rows 1/2 (50.0 %), 0 missing numbers\n";

        self::assertSame($expected, (new TableMeasureReport())->render([new TableScore('a', true, false, 1, 2, [])]));
    }

    public function testWithoutReferenceRowsThePercentageIsZero(): void
    {
        $output = (new TableMeasureReport())->render([new TableScore('a', false, false, 0, 0, [])]);

        self::assertStringContainsString('exact rows 0/0 (0.0 %)', $output);
    }

    public function testComparesTwoRunsAndShowsOnlyWhatChanged(): void
    {
        $before = [
            new TableScore('fkom-eckwerte', false, false, 12, 22, ['1']),
            new TableScore('zh-uebersicht', true, true, 5, 31, []),
        ];
        $after = [
            new TableScore('fkom-eckwerte', true, true, 20, 22, []),
            new TableScore('zh-uebersicht', true, true, 5, 31, ['2']),
        ];

        $expected = "fkom-eckwerte  exact rows 12/22 -> 20/22  found no -> yes  shape no -> yes\n"
            . "zh-uebersicht  exact rows 5/31 -> 5/31\n"
            . "summary A: 1/2 found, 1/2 shapes, exact rows 17/53 (32.1 %), 1 missing numbers\n"
            . "summary B: 2/2 found, 2/2 shapes, exact rows 25/53 (47.2 %), 1 missing numbers\n";

        self::assertSame($expected, (new TableMeasureReport())->renderComparison('A', 'B', $before, $after));
    }
}
