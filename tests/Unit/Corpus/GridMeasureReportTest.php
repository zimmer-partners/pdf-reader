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
            GridScore::found($this->reference('doc-d', 1, 'table', 5, 2), null, ['rows' => 5, 'columns' => 2, 'spannedCells' => 1]),
            GridScore::found($this->reference('doc-d', 2, 'table', 7, 2), null, ['rows' => 5, 'columns' => 2, 'spannedCells' => 0]),
            GridScore::found($this->reference('doc-d', 3, 'table', 7, 2), null, refusal: 'Spread'),
            GridScore::found($this->reference('doc-d', 4, 'diagram', null, null), null, ['rows' => 1, 'columns' => 8, 'spannedCells' => 0]),
            GridScore::found($this->reference('doc-d', 5, 'boxes', null, null), null, ['rows' => 1, 'columns' => 3, 'spannedCells' => 0]),
            GridScore::found($this->reference('doc-d', 6, 'diagram', null, null), null, refusal: 'NoTextSideBySide'),
            GridScore::notComparable($this->reference('doc-b', 5, 'table-part', 2, 2)),
            GridScore::notMeasured($this->reference('doc-c', 9, 'table', 2, 2)),
        ];

        self::assertSame(
            "not found:\n"
            . "document  page  verdict  box\n"
            . "doc-a     4     table    10 20.5 110 220\n"
            . "doc-b     4     form     10 20.5 110 220\n"
            . "tables that are text or of another size:\n"
            . "document  page  verdict  box              reference  read as\n"
            . "doc-a     2     table    10 20.5 110 220  28x6       TableDetector 20x6\n"
            . "doc-a     3     table    10 20.5 110 220  11x3       text\n"
            . "doc-d     2     table    10 20.5 110 220  7x2        drawn grid 5x2\n"
            . "doc-d     3     table    10 20.5 110 220  7x2        text (Spread)\n"
            . "other grids that became tables:\n"
            . "document  page  verdict  box              table\n"
            . "doc-d     4     diagram  10 20.5 110 220  1x8\n"
            . "forms and panels that became tables:\n"
            . "document  page  verdict  box              table\n"
            . "doc-d     5     boxes    10 20.5 110 220  1x3\n"
            . "summary:\n"
            . "table: grids 8, found 7; a table 5 (TableDetector 2, AmountGridTableDetector 1, drawn grid 2), text 2; rows and columns as the reference 2, other 2, not counted 1; drawn grids taken 2, left 1 (Spread 1)\n"
            . "table-part: grids 2, found 2, not compared 1; a table 1 (AmountGridTableDetector 1), text 0; rows and columns as the reference 1, other 0, not counted 0\n"
            . "form: grids 1, found 0\n"
            . "chart: grids 1, found 1\n"
            . "diagram: grids 2, found 2; drawn grids taken 1, left 1 (NoTextSideBySide 1)\n"
            . "boxes: grids 1, found 1; drawn grids taken 1, left 0\n"
            . "all: grids 15, found 13, not compared 1\n"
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
