<?php

declare(strict_types=1);

namespace PdfReader\Tests\Unit\Structure;

use PdfReader\Document\TableRow;
use PdfReader\Layout\DrawnGrid;
use PdfReader\Layout\DrawnGridCell;
use PdfReader\Layout\LayoutLine;
use PdfReader\Layout\LayoutRun;
use PdfReader\Structure\DrawnGridRows;
use PdfReader\Structure\DrawnGridText;
use PdfReader\Structure\NumbersInTheirCells;
use PdfReader\Tests\Support\LayoutBuilder;
use PdfReader\Tests\Support\MadeUpGrid;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Three columns with sides at 200 and 300, in two rows of 30.
 */
final class NumbersInTheirCellsTest extends TestCase
{
    /**
     * @return iterable<string, array{list<LayoutRun>, list<string>, list<string>}> the pieces of a line, and the texts of the
     *         second and of the third cell
     */
    public static function provideTwoNumbersInACell(): iterable
    {
        $second = new LayoutRun("17’020", 340.0, 390.0, false);

        yield 'the first reaches over the left side' => [[new LayoutRun("19'150", 295.0, 340.0, false), $second], ["19'150"], ["17’020"]];
        yield 'the first begins at the side' => [[new LayoutRun("19'150", 300.0, 340.0, false), $second], [], ["19'150", "17’020"]];
        yield 'the first reaches over the side as far as lines miss each other' => [[new LayoutRun("19'150", 297.5, 340.0, false), $second], [], ["19'150", "17’020"]];
        yield 'the cell at the left has text' => [[new LayoutRun('5', 220.0, 230.0, false), new LayoutRun("19'150", 295.0, 340.0, false), $second], ['5'], ["19'150", "17’020"]];
        yield 'one number alone' => [[new LayoutRun("19'150", 295.0, 340.0, false)], [], ["19'150"]];
        yield 'the number of a clause' => [[new LayoutRun('1', 296.0, 305.0, false), new LayoutRun('Der Kanton', 305.0, 390.0, false)], [], ['1', 'Der Kanton']];
        yield 'a text before a number' => [[new LayoutRun('rund', 295.0, 340.0, false), $second], [], ['rund', "17’020"]];
    }

    /**
     * @param list<LayoutRun> $runs
     * @param list<string>    $inTheSecond
     * @param list<string>    $inTheThird
     */
    #[DataProvider('provideTwoNumbersInACell')]
    public function testTheFirstOfTwoNumbersBelongsToTheEmptyCellThatItReachesInto(array $runs, array $inTheSecond, array $inTheThird): void
    {
        $grid = $this->grid();
        $placed = NumbersInTheirCells::place($grid, [7 => $this->line(110.0, ...$runs)]);
        $cells = new DrawnGridText($grid)->partByCell($placed[7])['cells'];

        self::assertSame([$inTheSecond, $inTheThird], array_map(static fn(int $position): array => array_column($cells[$position] ?? [], 'text'), [1, 2]));
    }

    public function testACellWithTextOnAnotherLineTakesNoNumber(): void
    {
        $lines = [$this->line(102.0, new LayoutRun('Beitrag', 210.0, 270.0, false)), $this->lineWithTwoNumbers(116.0)];

        self::assertSame($lines, NumbersInTheirCells::place($this->grid(), $lines));
        self::assertNotSame($lines, NumbersInTheirCells::place($this->grid(), [$this->line(132.0, new LayoutRun('Beitrag', 210.0, 270.0, false)), $lines[1]]), 'the text of another row does not matter');
    }

    public function testACellOverSeveralRowsTakesNoNumber(): void
    {
        $cells = [new DrawnGridCell(0, 0, 1, 1, true), new DrawnGridCell(0, 1, 2, 1, true), new DrawnGridCell(0, 2, 1, 1, true), new DrawnGridCell(1, 0, 1, 1, true), new DrawnGridCell(1, 2, 1, 1, true)];
        $grid = new DrawnGrid(0, [100.0, 200.0, 300.0, 400.0], [100.0, 130.0, 160.0], $cells, false, false, 892.0, LayoutBuilder::PAGE_HEIGHT);
        $lines = [$this->lineWithTwoNumbers(110.0)];

        self::assertSame($lines, NumbersInTheirCells::place($grid, $lines));
    }

    public function testTheFirstColumnHasNoCellAtItsLeft(): void
    {
        $lines = [$this->line(110.0, new LayoutRun("19'150", 95.0, 140.0, false), new LayoutRun("17’020", 150.0, 190.0, false))];

        self::assertSame($lines, NumbersInTheirCells::place($this->grid(), $lines));
    }

    public function testAnAmountAndItsShareStayInTheirRowBesideALabelOverTwoRows(): void
    {
        // The long amount begins a pixel left of the side; the label stands beside the first row only.
        $cells = [new DrawnGridCell(0, 0, 2, 1, true), new DrawnGridCell(0, 1, 1, 1, true), new DrawnGridCell(1, 1, 1, 1, true)];
        $grid = new DrawnGrid(0, [100.0, 300.0, 600.0], [100.0, 130.0, 160.0], $cells, false, false, 892.0, LayoutBuilder::PAGE_HEIGHT);
        $lines = [
            LayoutBuilder::lineWithRuns([['Personalaufwand', 110.0, 220.0], ["1'234", 480.0, 520.0], ['49.4', 550.0, 580.0]], 108.0),
            LayoutBuilder::lineWithRuns([["12'345'678", 299.0, 520.0], ['50.6', 550.0, 580.0]], 138.0),
        ];
        $rows = DrawnGridRows::of($grid, NumbersInTheirCells::place($grid, $lines)) ?? [];

        self::assertSame([['Personalaufwand', "1'234", '49.4'], ['', "12'345'678", '50.6']], array_map(static fn(TableRow $row): array => array_column($row->cells, 'text'), $rows));
    }

    private function grid(): DrawnGrid
    {
        return MadeUpGrid::of([100.0, 200.0, 300.0, 400.0], [100.0, 130.0, 160.0]);
    }

    private function lineWithTwoNumbers(float $top): LayoutLine
    {
        return $this->line($top, new LayoutRun("19'150", 295.0, 340.0, false), new LayoutRun("17’020", 345.0, 390.0, false));
    }

    private function line(float $top, LayoutRun ...$runs): LayoutLine
    {
        return new LayoutLine(implode(' ', array_column($runs, 'text')), 11.0, false, $top, $runs[0]->left, $runs[count($runs) - 1]->right, 12.0, array_values($runs));
    }
}
