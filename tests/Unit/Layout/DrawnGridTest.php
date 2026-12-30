<?php

declare(strict_types=1);

namespace PdfReader\Tests\Unit\Layout;

use PdfReader\Layout\DrawnGrid;
use PdfReader\Layout\DrawnGridCell;
use PdfReader\Layout\PageTurn;
use PdfReader\Layout\TextDirection;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The geometry of a grid. It is made up: two rows and three columns on a sheet 600 pixels wide and 900 high.
 */
final class DrawnGridTest extends TestCase
{
    public function testReachesFromItsFirstEdgesToItsLast(): void
    {
        $grid = self::grid();

        self::assertSame([200.0, 100.0, 500.0, 400.0], [$grid->top(), $grid->left(), $grid->bottom(), $grid->right()]);
    }

    public function testTheBoxOfACellReachesOverItsRowsAndColumns(): void
    {
        $grid = self::grid();

        self::assertSame(['top' => 200.0, 'left' => 100.0, 'bottom' => 230.0, 'right' => 250.0], $grid->boxOf($grid->cells[0]));
        self::assertSame(['top' => 200.0, 'left' => 250.0, 'bottom' => 500.0, 'right' => 400.0], $grid->boxOf($grid->cells[1]));
    }

    /**
     * @return iterable<string, array{TextDirection}>
     */
    public static function provideDirections(): iterable
    {
        yield 'text read from the bottom up' => [TextDirection::QuarterTurnLeft];
        yield 'text read from the top down' => [TextDirection::QuarterTurnRight];
    }

    #[DataProvider('provideDirections')]
    public function testTurnsItsEdgesAndCellsLikeBoxes(TextDirection $direction): void
    {
        $grid = self::grid();
        $turn = new PageTurn($direction, 600.0, 900.0);
        $turned = $grid->turnedWith($turn);
        $sidesOf = static fn(array $box): array => [$box['left'], $box['top'], $box['right'], $box['bottom']];
        $expected = array_map(static fn(DrawnGridCell $cell): array => [$turn->turnBox(...$sidesOf($grid->boxOf($cell))), $cell->isEnclosed], $grid->cells);
        $actual = array_map(static fn(DrawnGridCell $cell): array => [$sidesOf($turned->boxOf($cell)), $cell->isEnclosed], $turned->cells);

        self::assertEqualsCanonicalizing($expected, $actual);
        self::assertSame($turn->turnBox(100.0, 200.0, 400.0, 500.0), [$turned->left(), $turned->top(), $turned->right(), $turned->bottom()]);
        self::assertCount(4, $turned->rowEdges);
        self::assertCount(3, $turned->columnEdges);
    }

    #[DataProvider('provideDirections')]
    public function testTheCellsOfATurnedGridStandInReadingOrder(TextDirection $direction): void
    {
        $places = array_map(
            static fn(DrawnGridCell $cell): array => [$cell->firstRow, $cell->firstColumn],
            self::grid()->turnedWith(new PageTurn($direction, 600.0, 900.0))->cells,
        );
        $sorted = $places;
        sort($sorted);

        self::assertSame($sorted, $places);
    }

    #[DataProvider('provideDirections')]
    public function testKeepsTheRestWhenItIsTurned(TextDirection $direction): void
    {
        $turned = self::grid()->turnedWith(new PageTurn($direction, 600.0, 900.0));

        self::assertSame([3, true], [$turned->pageIndex, $turned->isOfCellsDrawnApart]);
        self::assertSame([900.0, 600.0], [$turned->sheetWidth, $turned->sheetHeight]);
    }

    public function testTellsWhatLiesInTheGapsBetweenItsCells(): void
    {
        $grid = self::grid();

        self::assertSame([true, true, false], [$grid->isInAGap(141.0, 210.0), $grid->isInAGap(120.0, 239.0), $grid->isInAGap(139.0, 241.0)]);
        self::assertTrue($grid->withEdgesInRows([1 => [300.0]])->withEdgesInColumns([1 => [200.0]])->withCellsCutAtTheColumns([0])->isInAGap(250.0, 210.0));
    }

    #[DataProvider('provideDirections')]
    public function testTheGapsAreTurnedWithTheGrid(TextDirection $direction): void
    {
        $turn = new PageTurn($direction, 600.0, 900.0);
        $turned = self::grid()->turnedWith($turn);

        foreach ([[141.0, 210.0, true], [120.0, 239.0, true], [139.0, 241.0, false]] as [$x, $y, $isBetween]) {
            [$turnedX, $turnedY] = $turn->turnBox($x, $y, $x, $y);
            self::assertSame($isBetween, $turned->isInAGap($turnedX, $turnedY));
        }
    }

    #[DataProvider('provideDirections')]
    public function testALineAcrossTheSheetRunsDownTheTurnedPage(TextDirection $direction): void
    {
        $turned = self::grid()->turnedWith(new PageTurn($direction, 600.0, 900.0));

        self::assertTrue($turned->hasAFillOnALineDown);
        self::assertFalse($turned->hasAFillOnALineAcross);
    }

    #[DataProvider('provideDirections')]
    public function testTheFreeEndsAreTurnedWithTheGrid(TextDirection $direction): void
    {
        $turn = new PageTurn($direction, 600.0, 900.0);
        $turned = self::grid()->turnedWith($turn);

        self::assertSame([array_slice($turn->turnBox(180.0, 230.0, 180.0, 230.0), 0, 2)], $turned->freeEndsDown);
        self::assertSame([array_slice($turn->turnBox(150.0, 215.0, 150.0, 215.0), 0, 2)], $turned->freeEndsAcross);
    }

    public function testTheFreeEndsStayWithFurtherRowsAndColumns(): void
    {
        $grid = self::grid()->withEdgesInRows([1 => [300.0]])->withEdgesInColumns([1 => [180.0]])->withCellsCutAtTheColumns([0]);

        self::assertSame([[[150.0, 215.0]], [[180.0, 230.0]]], [$grid->freeEndsDown, $grid->freeEndsAcross]);
    }

    public function testAnEdgeInARowCutsItsCellsAndStretchesThoseOverSeveralRows(): void
    {
        $grid = self::grid()->withEdgesInRows([1 => [300.0, 400.0]]);

        self::assertSame([200.0, 230.0, 300.0, 400.0, 500.0], $grid->rowEdges);
        self::assertEquals([
            new DrawnGridCell(0, 0, 1, 2, true),
            new DrawnGridCell(0, 2, 4, 1, false),
            new DrawnGridCell(1, 0, 1, 1, true),
            new DrawnGridCell(1, 1, 1, 1, true),
            new DrawnGridCell(2, 0, 1, 1, true),
            new DrawnGridCell(2, 1, 1, 1, true),
            new DrawnGridCell(3, 0, 1, 1, true),
            new DrawnGridCell(3, 1, 1, 1, true),
        ], $grid->cells);
    }

    public function testNoFurtherEdgesLeaveTheGridAsItIs(): void
    {
        self::assertEquals(self::grid(), self::grid()->withEdgesInRows([]));
        self::assertEquals(self::grid(), self::grid()->withEdgesInColumns([]));
    }

    public function testAnEdgeInAColumnStretchesItsCells(): void
    {
        $grid = self::grid()->withEdgesInColumns([1 => [180.0, 200.0]]);

        self::assertSame([100.0, 150.0, 180.0, 200.0, 250.0, 400.0], $grid->columnEdges);
        self::assertSame([200.0, 230.0, 500.0], $grid->rowEdges);
        self::assertEquals([
            new DrawnGridCell(0, 0, 1, 4, true),
            new DrawnGridCell(0, 4, 2, 1, false),
            new DrawnGridCell(1, 0, 1, 1, true),
            new DrawnGridCell(1, 1, 1, 3, true),
        ], $grid->cells);
        self::assertTrue($grid->hasAFillOnALineAcross && $grid->isOfCellsDrawnApart);
    }

    public function testACellIsCutIntoOneCellPerColumn(): void
    {
        self::assertEquals([
            new DrawnGridCell(0, 0, 1, 1, true),
            new DrawnGridCell(0, 1, 1, 1, true),
            new DrawnGridCell(0, 2, 2, 1, false),
            new DrawnGridCell(1, 0, 1, 1, true),
            new DrawnGridCell(1, 1, 1, 1, true),
        ], self::grid()->withCellsCutAtTheColumns([0])->cells);
    }

    private static function grid(): DrawnGrid
    {
        return new DrawnGrid(
            3,
            [100.0, 150.0, 250.0, 400.0],
            [200.0, 230.0, 500.0],
            [new DrawnGridCell(0, 0, 1, 2, true), new DrawnGridCell(0, 2, 2, 1, false), new DrawnGridCell(1, 0, 1, 1, true), new DrawnGridCell(1, 1, 1, 1, true)],
            hasAFillOnALineAcross: true,
            hasAFillOnALineDown: false,
            sheetWidth: 600.0,
            sheetHeight: 900.0,
            gapsBetweenColumns: [[140.0, 160.0], [245.0, 255.0]],
            gapsBetweenRows: [[220.0, 240.0]],
            freeEndsDown: [[150.0, 215.0]],
            freeEndsAcross: [[180.0, 230.0]],
        );
    }
}
