<?php

declare(strict_types=1);

namespace PdfReader\Tests\Unit\Corpus;

use PdfReader\Corpus\GridMeasureReport;
use PdfReader\Corpus\GridReference;
use PdfReader\Corpus\GridScore;
use PHPUnit\Framework\TestCase;

final class GridMeasureReportTest extends TestCase
{
    public function testListsTheGridsNotFoundAndTheTablesToLookAtAndCountsPerVerdict(): void
    {
        $scores = [
            GridScore::found($this->reference('doc-a', 1, 'table', 3, 2), $this->table('TableDetector', 3, 2)),
            GridScore::found($this->reference('doc-a', 2, 'table', 28, 6), $this->table('TableDetector', 20, 6)),
            GridScore::found($this->reference('doc-a', 3, 'table', 11, 3), null),
            GridScore::notFound($this->reference('doc-a', 4, 'table', 5, 2)),
            GridScore::found($this->reference('doc-b', 1, 'table', null, null), $this->table('AmountGridTableDetector', 4, 4)),
            GridScore::found($this->reference('doc-b', 2, 'table-part', null, 4), $this->table('AmountGridTableDetector', 9, 4)),
            GridScore::found($this->reference('doc-b', 3, 'chart', null, null), $this->table('TableDetector', 2, 2)),
            GridScore::notFound($this->reference('doc-b', 4, 'form', null, null)),
            GridScore::notComparable($this->reference('doc-b', 5, 'table-part', 2, 2)),
            GridScore::notMeasured($this->reference('doc-c', 9, 'table', 2, 2)),
        ];

        self::assertSame(
            "not found:\n"
            . "document  page  verdict  box\n"
            . "doc-a     4     table    10 20.5 110 220\n"
            . "doc-b     4     form     10 20.5 110 220\n"
            . "tables today that are none or of another size:\n"
            . "document  page  verdict  box              reference  today\n"
            . "doc-a     2     table    10 20.5 110 220  28x6       TableDetector 20x6\n"
            . "doc-a     3     table    10 20.5 110 220  11x3       text\n"
            . "summary:\n"
            . "table: grids 5, found 4; a table today 3 (TableDetector 2, AmountGridTableDetector 1), text today 1; rows and columns as the reference 1, other 1, not counted 1\n"
            . "table-part: grids 2, found 2, not compared 1; a table today 1 (AmountGridTableDetector 1), text today 0; rows and columns as the reference 1, other 0, not counted 0\n"
            . "form: grids 1, found 0\n"
            . "chart: grids 1, found 1\n"
            . "all: grids 9, found 7, not compared 1\n"
            . "not measured: 1 (doc-c 9)\n",
            (new GridMeasureReport())->render($scores),
        );
    }

    public function testWithoutReferencesTheSummaryCountsNothing(): void
    {
        self::assertSame(
            "summary:\nall: grids 0, found 0\n",
            (new GridMeasureReport())->render([]),
        );
    }

    private function reference(string $id, int $page, string $verdict, ?int $rows, ?int $columns): GridReference
    {
        return new GridReference($id, $page, [10.0, 20.5, 110.0, 220.0], $verdict, $rows, $columns, '');
    }

    /**
     * @return array{stage: string, rows: int, columns: int}
     */
    private function table(string $stage, int $rows, int $columns): array
    {
        return ['stage' => $stage, 'rows' => $rows, 'columns' => $columns];
    }
}
