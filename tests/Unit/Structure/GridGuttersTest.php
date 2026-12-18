<?php

declare(strict_types=1);

namespace PdfReader\Tests\Unit\Structure;

use PdfReader\Layout\AmountGrid;
use PdfReader\Layout\LayoutLine;
use PdfReader\Structure\GridGutters;
use PdfReader\Tests\Support\LayoutBuilder;
use PHPUnit\Framework\TestCase;

/**
 * A grid of three columns, 0 to 300 pixels, with full rules at 40, 70 and 100; the lines are 15 px high.
 */
final class GridGuttersTest extends TestCase
{
    public function testAColumnWhoseTextsLeaveAGapAtTheSamePlaceIsSplitThere(): void
    {
        // Labels end by 60, the units start at 80: the first column holds a unit column that no rule separates.
        $grid = $this->grid();
        $lines = [
            $this->line(50.0, [['Kennzahl', 5.0, 60.0], ['Anz.', 80.0, 98.0], ['42', 150.0, 170.0]]),
            $this->line(80.0, [['Gebäude', 5.0, 45.0], ['m²', 80.0, 92.0], ['7', 160.0, 170.0]]),
        ];

        $split = GridGutters::split($grid, $lines);

        self::assertCount(4, $split->columns);
        self::assertSame(70.0, $split->columns[0]['right']);
        self::assertSame(80.0, $split->columns[1]['left']);
        self::assertSame(100.0, $split->columns[1]['right']);
    }

    public function testTheBorderBetweenTheTwoPartsIsDrawnAtEveryHeightAndTheRulesKeepTheirColumns(): void
    {
        $grid = new AmountGrid($this->columns(), [['height' => 40.0, 'firstColumn' => 0], ['height' => 90.0, 'firstColumn' => 1]], [[[0.0, 200.0]], [[0.0, 200.0]]]);
        $lines = [
            $this->line(50.0, [['Kennzahl', 5.0, 60.0], ['Anz.', 80.0, 98.0]]),
            $this->line(80.0, [['Gebäude', 5.0, 45.0], ['m²', 80.0, 92.0]]),
        ];

        $split = GridGutters::split($grid, $lines);

        self::assertTrue($split->isBorderDrawn(0, 55.0));
        self::assertTrue($split->isBorderDrawn(0, 500.0));
        self::assertSame([0, 2], array_column($split->rowRules, 'firstColumn'));
    }

    public function testTextsThatOverlapLeaveNoGap(): void
    {
        $lines = [
            $this->line(50.0, [['Kennzahl', 5.0, 60.0]]),
            $this->line(80.0, [['Gebäude und Anlagen', 5.0, 92.0]]),
        ];

        self::assertCount(3, GridGutters::split($this->grid(), $lines)->columns);
    }

    public function testTheHeaderAboveTheFirstFullRuleDoesNotCloseAGap(): void
    {
        $lines = [
            $this->line(20.0, [['Kt. Bezeichnung und Einheit', 5.0, 98.0]]),
            $this->line(50.0, [['Kennzahl', 5.0, 60.0], ['Anz.', 80.0, 98.0]]),
            $this->line(80.0, [['Gebäude', 5.0, 45.0], ['m²', 80.0, 92.0]]),
        ];

        self::assertCount(4, GridGutters::split($this->grid(), $lines)->columns);
    }

    public function testAPartWhoseOnlyTextLiesLeftOfItIsNoColumn(): void
    {
        // bl-afp 2027-2030 p438: "keine Abschreibung" is set over the margin before the third column and ends before it; the
        // amounts stand at its right edge. The text is not in the column: its left part would be empty in every row.
        $grid = new AmountGrid(
            [['left' => 5.0, 'right' => 100.0], ['left' => 160.0, 'right' => 200.0], ['left' => 250.0, 'right' => 300.0]],
            [['height' => 40.0, 'firstColumn' => 0], ['height' => 70.0, 'firstColumn' => 0], ['height' => 100.0, 'firstColumn' => 0]],
            [[[0.0, 200.0]], [[0.0, 200.0]]],
        );
        $lines = [
            $this->line(50.0, [['Grundstücke', 5.0, 60.0], ['keine Abschreibung', 95.0, 150.0]]),
            $this->line(80.0, [['Gebäude', 5.0, 45.0], ['40', 185.0, 198.0], ['2.50', 270.0, 298.0]]),
        ];

        self::assertCount(3, GridGutters::split($grid, $lines)->columns);
    }

    public function testAGapNarrowerThanAWordSpaceIsNoGutter(): void
    {
        $lines = [
            $this->line(50.0, [['Kennzahl', 5.0, 60.0], ['Anz.', 63.0, 98.0]]),
            $this->line(80.0, [['Gebäude', 5.0, 45.0], ['m²', 63.0, 92.0]]),
        ];

        self::assertCount(3, GridGutters::split($this->grid(), $lines)->columns);
    }

    private function grid(): AmountGrid
    {
        return new AmountGrid($this->columns(), [['height' => 40.0, 'firstColumn' => 0], ['height' => 70.0, 'firstColumn' => 0], ['height' => 100.0, 'firstColumn' => 0]], [[[0.0, 200.0]], [[0.0, 200.0]]]);
    }

    /**
     * @return non-empty-list<array{left: float, right: float}>
     */
    private function columns(): array
    {
        return [['left' => 5.0, 'right' => 100.0], ['left' => 100.0, 'right' => 200.0], ['left' => 200.0, 'right' => 300.0]];
    }

    /**
     * @param non-empty-list<array{string, float, float}> $runs
     */
    private function line(float $top, array $runs): LayoutLine
    {
        return LayoutBuilder::lineWithRuns($runs, $top);
    }
}
