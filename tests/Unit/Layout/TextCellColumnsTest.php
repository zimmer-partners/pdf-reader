<?php

declare(strict_types=1);

namespace PdfReader\Tests\Unit\Layout;

use PdfReader\Layout\ColumnCandidate;
use PdfReader\Layout\TextCellColumns;
use PdfReader\Layout\TextFragment;
use PHPUnit\Framework\TestCase;

final class TextCellColumnsTest extends TestCase
{
    public function testAnEdgeThatComesBackInManyRowsIsAColumn(): void
    {
        $refined = new TextCellColumns()->refineColumnsOfCandidate($this->candidate([100.0, 400.0, 700.0], 8), 6.0);

        self::assertSame([400.0, 700.0], $refined->columnStarts);
    }

    public function testAColumnThatIsEmptyInAllRowsButTheTitleRowIsFoundByTheTitle(): void
    {
        // The left column has only its title: the edges of the title row that match the recurring edges name it.
        $rows = [[$this->fragment(94.0, 0), $this->fragment(465.0, 0), $this->fragment(836.0, 0)]];

        for ($row = 1; $row < 10; ++$row) {
            $rows[] = [$this->fragment(465.0, $row), $this->fragment(836.0, $row)];
        }

        $refined = new TextCellColumns()->refineColumnsOfCandidate(new ColumnCandidate(0, [836.0], $rows), 6.0);

        self::assertSame([465.0, 836.0], $refined->columnStarts);
    }

    public function testAnIndentOfTheLinesOfACellIsNoColumn(): void
    {
        $rows = [];

        for ($row = 0; $row < 10; ++$row) {
            $rows[] = [$this->fragment(100.0, $row), $this->fragment(124.0, $row), $this->fragment(500.0, $row)];
        }

        $refined = new TextCellColumns()->refineColumnsOfCandidate($this->candidateOfRows([500.0], $rows), 6.0);

        self::assertSame([500.0], $refined->columnStarts);
    }

    public function testAnEdgeInTwoRowsOnlyIsNoColumn(): void
    {
        $rows = [];

        for ($row = 0; $row < 20; ++$row) {
            $rows[] = array_filter([$this->fragment(100.0, $row), $this->fragment(500.0, $row), $row === 2 || $row === 3 ? $this->fragment(800.0, $row) : null]);
        }

        $refined = new TextCellColumns()->refineColumnsOfCandidate($this->candidateOfRows([500.0], array_map(array_values(...), $rows)), 6.0);

        self::assertSame([500.0], $refined->columnStarts);
    }

    public function testAnEdgeInOnlyAFewOfManyRowsIsNoColumn(): void
    {
        // 3 of 40 rows are 7.5 %, under the tenth of the rows that an edge needs; 4 of 40 are a column.
        $rows = [];
        for ($row = 0; $row < 40; ++$row) {
            $rows[] = [$this->fragment(100.0, $row), $this->fragment(400.0, $row), ...($row >= 5 && $row < 8 ? [$this->fragment(700.0, $row)] : [])];
        }
        $withThree = new TextCellColumns()->refineColumnsOfCandidate($this->candidateOfRows([400.0], $rows), 6.0);

        $rows[8][] = $this->fragment(700.0, 8);
        $withFour = new TextCellColumns()->refineColumnsOfCandidate($this->candidateOfRows([400.0], $rows), 6.0);

        self::assertSame([400.0], $withThree->columnStarts);
        self::assertSame([400.0, 700.0], $withFour->columnStarts);
    }

    public function testABandWithFewerThanTwoRecurringEdgesStaysAsItIs(): void
    {
        $rows = [[$this->fragment(100.0, 0)], [$this->fragment(100.0, 1)]];
        $candidate = new ColumnCandidate(0, [400.0], $rows);

        self::assertSame($candidate, new TextCellColumns()->refineColumnsOfCandidate($candidate, 6.0));
    }

    /**
     * @param list<float> $edges
     */
    private function candidate(array $edges, int $rowCount): ColumnCandidate
    {
        $rows = [];

        for ($row = 0; $row < $rowCount; ++$row) {
            $rows[] = array_map(fn(float $edge): TextFragment => $this->fragment($edge, $row), $edges);
        }

        return $this->candidateOfRows([$edges[1]], $rows);
    }

    /**
     * @param list<float> $columnStarts
     * @param list<list<TextFragment>> $rows
     */
    private function candidateOfRows(array $columnStarts, array $rows): ColumnCandidate
    {
        return new ColumnCandidate(0, $columnStarts, $rows);
    }

    private function fragment(float $left, int $row): TextFragment
    {
        return new TextFragment('Text', false, false, 100.0 + 15.0 * $row, $left, $left + 200.0, 10.0, 10.0, false);
    }
}
