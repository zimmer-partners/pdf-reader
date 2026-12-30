<?php

declare(strict_types=1);

namespace PdfReader\Tests\Unit\Layout;

use PdfReader\Layout\DrawingBox;
use PdfReader\Layout\DrawnGrid;
use PdfReader\Layout\DrawnGridCell;
use PdfReader\Layout\DrawnGridFinder;
use PdfReader\Layout\DrawnShapes;
use PdfReader\Layout\PaintedShape;
use PdfReader\Layout\PaintedShapeKind;
use PdfReader\Layout\SvgDrawingReader;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The drawings are recorded pages (tests/fixtures/SOURCES.md), but for the made-up shapes of the last tests, each of which
 * shows one condition by itself.
 */
final class DrawnGridFinderTest extends TestCase
{
    public function testAFullGridHasACellForEveryRowAndColumn(): void
    {
        $grids = $this->gridsOf('ag-zofingen-er-page-15.svg');

        self::assertCount(1, $grids);
        self::assertSame([28, 6], $this->rowsAndColumnsOf($grids[0]));
        self::assertCount(28 * 6, $grids[0]->cells);
        self::assertSame([], $this->openCellsOf($grids[0]));
        self::assertEqualsWithDelta([85.0, 102.0, 556.0, 766.0], $this->boxInPointsOf($grids[0]), 1.0);
    }

    public function testATableWithoutAFrameReachesAsFarAsItsLines(): void
    {
        $table = $this->gridsOf('bl-afp-2027-2030-page-211.svg')[0];

        self::assertSame([9, 9], $this->rowsAndColumnsOf($table));
        self::assertCount(9 * 9, $table->cells);
        self::assertEqualsWithDelta([57.0, 67.0, 538.0, 165.0], $this->boxInPointsOf($table), 1.0);

        foreach ($table->cells as $cell) {
            $hasNoLineAtItsSide = in_array($cell->firstColumn, [0, 8], true);
            $hasNoLineAbove = $cell->firstRow === 0 && $cell->firstColumn < 4;

            self::assertSame($hasNoLineAtItsSide || $hasNoLineAbove, !$cell->isEnclosed, sprintf('row %d, column %d', $cell->firstRow, $cell->firstColumn));
        }
    }

    public function testTheTablesOfABudgetAreOpenOnTheLeftAndOnTheRight(): void
    {
        $grids = $this->gridsOf('bs-budget-2027-page-313.svg');

        self::assertSame([[7, 6], [13, 6]], array_map($this->rowsAndColumnsOf(...), $grids));

        foreach ($grids as $grid) {
            foreach (array_slice($grid->cells, 1) as $cell) {
                $isAtTheSide = $cell->firstColumn === 0 || $cell->firstColumn + $cell->columnCount === 6;

                self::assertSame($isAtTheSide, !$cell->isEnclosed, sprintf('row %d, column %d', $cell->firstRow, $cell->firstColumn));
            }

            self::assertEquals(new DrawnGridCell(0, 0, 1, 6, true), $grid->cells[0], 'the title is a band over all columns');
        }
    }

    public function testDoubleLinesAreNoCells(): void
    {
        $grids = $this->gridsOf('thinkpython-page-225.svg');

        self::assertCount(1, $grids);
        self::assertSame([2, 2], $this->rowsAndColumnsOf($grids[0]));
        self::assertCount(4, $grids[0]->cells);
    }

    public function testATableOnATintedGroundEndsWhereItsLinesEnd(): void
    {
        $grids = $this->gridsOf('bs-budget-2027-page-13.svg');

        self::assertCount(1, $grids);
        self::assertEqualsWithDelta([57.0, 150.0, 541.0, 547.0], $this->boxInPointsOf($grids[0]), 1.0);
    }

    public function testALineDrawnInPiecesIsOneLine(): void
    {
        // The form draws its lines cell by cell and leaves a gap of 0.7 points at every corner.
        self::assertSame([[3, 3], [2, 4], [3, 6], [2, 4], [3, 6]], array_map($this->rowsAndColumnsOf(...), $this->gridsOf('de-kindergeld-form-page-2.svg')));
    }

    public function testAnEdgeShorterThanALineMakesNoRow(): void
    {
        $grid = $this->gridsOf('gr-26.0401.01-page-5.svg')[0];

        self::assertSame([5, 2], $this->rowsAndColumnsOf($grid));
        self::assertCount(5 * 2, $grid->cells);
        self::assertSame([], $this->openCellsOf($grid));
    }

    public function testTheGroundOfThePageIsNoGrid(): void
    {
        self::assertSame([], $this->gridsOf('gr-26.0720.01-bvb-gb-page-14.svg'));
    }

    /**
     * @return iterable<string, array{string, int, int}> the drawing, and the rows and columns of its one grid
     */
    public static function providePagesOfCellsDrawnApart(): iterable
    {
        yield 'tinted cells with white gaps' => ['gr-26.1326.01-page-28.svg', 11, 8];
        yield 'the same table on its next page' => ['gr-26.1326.01-page-29.svg', 10, 8];
        yield 'framed cells inside a frame that touches none' => ['gr-24.5111.02-page-2.svg', 8, 2];
    }

    #[DataProvider('providePagesOfCellsDrawnApart')]
    public function testCellsDrawnApartThatLineUpAreOneGrid(string $fixture, int $rows, int $columns): void
    {
        $grids = $this->gridsOf($fixture);

        self::assertCount(1, $grids);
        self::assertTrue($grids[0]->isOfCellsDrawnApart);
        self::assertSame([$rows, $columns], $this->rowsAndColumnsOf($grids[0]));
        self::assertCount($rows * $columns, $grids[0]->cells);
        self::assertSame([], $this->openCellsOf($grids[0]));
    }

    public function testAPlaceWithoutACellIsOpen(): void
    {
        $legend = $this->gridsOf('gr-26.5190.01-page-26.svg')[1];

        self::assertTrue($legend->isOfCellsDrawnApart);
        self::assertSame([3, 2], $this->rowsAndColumnsOf($legend), 'five coloured squares, two in a row');
        self::assertEquals([new DrawnGridCell(2, 1, 1, 1, false)], array_values($this->openCellsOf($legend)));
    }

    public function testCellsThatTheirFrameJoinsAreNoGridOfCellsDrawnApart(): void
    {
        self::assertSame([false], array_map(static fn(DrawnGrid $grid): bool => $grid->isOfCellsDrawnApart, $this->gridsOf('gr-26.1574.01-page-26.svg')));
    }

    public function testBoxesJoinedByArrowsAreNoGrid(): void
    {
        self::assertSame([], $this->gridsOf('arxiv-resnet-page-4.svg'));
        self::assertSame([], $this->gridsOf('thinkpython-page-131.svg'), 'the lines between the boxes are slanted');
    }

    /**
     * @return iterable<string, array{list<DrawingBox>, list<DrawingBox>, list<array{int, int}>}> the tinted cells, what else
     *         is drawn, and the rows and columns of every grid
     */
    public static function provideCellsDrawnApart(): iterable
    {
        $cell = static fn(float $left, float $top, float $right, float $bottom): DrawingBox => new DrawingBox($left, $top, $right, $bottom);
        $row = static fn(float $top): array => [$cell(100.0, $top, 200.0, $top + 20.0), $cell(210.0, $top, 300.0, $top + 20.0)];
        $twoRows = [...$row(100.0), ...$row(130.0)];

        yield 'one cell' => [[$cell(100.0, 100.0, 200.0, 120.0)], [], []];
        yield 'two side by side' => [$row(100.0), [], []];
        yield 'two one below the other' => [[$row(100.0)[0], $row(130.0)[0]], [], []];
        yield 'two rows of two' => [$twoRows, [], [[2, 2]]];
        yield 'sides that differ by a point' => [[...$row(100.0), ...$row(131.0), $cell(101.0, 160.0, 201.0, 181.0), $cell(210.0, 161.0, 299.0, 180.0)], [], [[3, 2]]];
        yield 'sides that differ by two points' => [[...$row(100.0), $cell(102.0, 130.0, 202.0, 150.0), $cell(212.0, 130.0, 302.0, 150.0)], [], []];
        yield 'two tables with columns of their own' => [[...$twoRows, ...array_map(static fn(DrawingBox $box): DrawingBox => $cell($box->left + 5.0, $box->top + 100.0, $box->right + 5.0, $box->bottom + 100.0), $twoRows)], [], [[2, 2], [2, 2]]];
        yield 'a column that reaches into the next one' => [[...$twoRows, $cell(100.0, 160.0, 200.0, 180.0), $cell(205.0, 160.0, 250.0, 180.0)], [], []];
        yield 'a row that reaches into the next one' => [[...$twoRows, $cell(310.0, 100.0, 350.0, 120.0), $cell(310.0, 125.0, 350.0, 145.0)], [], []];

        yield 'a frame around them' => [$twoRows, [$cell(95.0, 95.0, 305.0, 155.0)], [[2, 2]]];
        yield 'shapes beside them' => [$twoRows, [$cell(50.0, 110.0, 100.5, 111.0), $cell(299.5, 110.0, 350.0, 111.0), $cell(150.0, 50.0, 151.0, 100.5), $cell(150.0, 149.5, 151.0, 200.0)], [[2, 2]]];
        yield 'a mark in a cell' => [$twoRows, [$cell(110.0, 105.0, 120.0, 115.0)], [[2, 2]]];
        yield 'a fill in the gap under a cell' => [$twoRows, [$cell(100.0, 120.0, 200.0, 130.0)], [[2, 2]]];
        yield 'a line between two cells of a row' => [$twoRows, [$cell(200.0, 110.0, 210.0, 111.0)], []];
        yield 'a line between two cells of a column' => [$twoRows, [$cell(150.0, 120.0, 151.0, 130.0)], []];
        yield 'a line between the rows' => [$twoRows, [$cell(100.0, 125.0, 300.0, 126.0)], []];
    }

    /**
     * @param list<DrawingBox>      $cells
     * @param list<DrawingBox>      $drawn
     * @param list<array{int, int}> $expected
     */
    #[DataProvider('provideCellsDrawnApart')]
    public function testCellsDrawnApartAreAGridWhereTheyLineUpAndNothingIsBetweenThem(array $cells, array $drawn, array $expected): void
    {
        $tints = array_map(static fn(DrawingBox $cell): PaintedShape => self::fill($cell->left, $cell->top, $cell->right, $cell->bottom), $cells);
        $grids = (new DrawnGridFinder())->find(new DrawnShapes(595.0, 842.0, [...$cells, ...$drawn], [], [], $tints), 0);

        self::assertSame($expected, array_map($this->rowsAndColumnsOf(...), $grids));
    }

    /**
     * Made-up drawings: no page of the corpora has light cells with something light between them.
     *
     * @return iterable<string, array{string, list<PaintedShape>, list<array{int, int}>}> the colour of two rows of two cells,
     *         what is painted with them, and the rows and columns of every grid
     */
    public static function provideWhatIsPaintedAmongTheCells(): iterable
    {
        $light = '#f2f2f2';
        $shaftOfAnArrow = [self::line(204.0, 110.0, 212.0, 111.0), self::line(212.0, 110.0, 220.0, 111.0)];

        yield 'nothing' => [$light, [], [[2, 2]]];
        yield 'a light row across the columns' => [$light, [self::fill(100.0, 124.0, 324.0, 146.0, $light)], []];
        yield 'a light row across the columns of darker cells' => ['#cccccc', [self::fill(100.0, 124.0, 324.0, 146.0, $light)], []];
        yield 'a light line between two cells of a row that ends before them' => [$light, [self::line(204.0, 110.0, 220.0, 111.0, '#e8e8e8')], []];
        yield 'the shaft of an arrow in two pieces' => [$light, $shaftOfAnArrow, []];
        yield 'a white line between the rows' => [$light, [self::line(100.0, 135.0, 324.0, 136.0, '#ffffff')], [[2, 2]]];
        yield 'a white box between the rows' => [$light, [self::fill(100.0, 124.0, 324.0, 146.0, '#ffffff')], [[2, 2]]];
        yield 'a light row above them all' => [$light, [self::fill(100.0, 70.0, 324.0, 95.0, $light)], [[2, 2]]];
        yield 'a line in a cell' => [$light, [self::line(110.0, 110.0, 190.0, 110.5)], [[2, 2]]];
    }

    /**
     * @param list<PaintedShape>    $painted
     * @param list<array{int, int}> $expected
     */
    #[DataProvider('provideWhatIsPaintedAmongTheCells')]
    public function testWhatIsPaintedBetweenTheCellsCountsInEveryColourThatCanBeSeen(string $colour, array $painted, array $expected): void
    {
        self::assertSame($expected, array_map($this->rowsAndColumnsOf(...), $this->gridsAmong([...self::sheet(), ...self::twoRowsOfTwoCells($colour), ...$painted])));
    }

    public function testCellsJoinedByALightSlantedLineAreNoGrid(): void
    {
        $gridsWith = static fn(DrawingBox $slantedLine): array => (new DrawnGridFinder())->find(new DrawnShapes(595.0, 842.0, [], [], [], self::twoRowsOfTwoCells('#cccccc'), lightSlantedLines: [$slantedLine]), 0);

        self::assertSame([], $gridsWith(new DrawingBox(200.0, 120.0, 224.0, 150.0)));
        self::assertCount(1, $gridsWith(new DrawingBox(110.0, 102.0, 190.0, 118.0)), 'it crosses a cell out');
    }

    public function testBracketsThatAreOpenOnOneSideAreNoCells(): void
    {
        $brackets = array_map(static fn(array $place): array => [
            self::line($place[0], $place[1], $place[0] + 0.5, $place[1] + 30.0),
            self::line($place[0], $place[1] + 29.5, $place[0] + 100.0, $place[1] + 30.0),
            self::line($place[0] + 99.5, $place[1], $place[0] + 100.0, $place[1] + 30.0),
        ], [[100.0, 100.0], [220.0, 100.0], [100.0, 150.0], [220.0, 150.0]]);
        $lids = array_map(static fn(array $bracket): PaintedShape => self::line($bracket[0]->box->left, $bracket[0]->box->top, $bracket[2]->box->right, $bracket[0]->box->top + 0.5), $brackets);

        self::assertSame([], $this->gridsAmong(array_merge(...$brackets)));
        self::assertSame([[2, 2]], array_map($this->rowsAndColumnsOf(...), $this->gridsAmong([...array_merge(...$brackets), ...$lids])));
    }

    public function testTheEdgesBetweenCellsDrawnApartLieInTheMiddleOfTheGaps(): void
    {
        $tints = array_map(static fn(array $box): PaintedShape => self::fill(...$box), [[100.0, 100.0, 200.0, 120.0], [210.0, 100.0, 300.0, 120.0], [100.0, 130.0, 200.0, 150.0], [210.0, 130.0, 300.0, 150.0]]);
        $grid = $this->gridsAmong($tints)[0];
        $toPoints = static fn(float $pixels): float => $pixels / SvgDrawingReader::PIXELS_PER_POINT;

        self::assertSame([[100.0, 205.0, 300.0], [100.0, 125.0, 150.0]], [array_map($toPoints, $grid->columnEdges), array_map($toPoints, $grid->rowEdges)]);
        self::assertSame([true, true, false], [$grid->isInAGap(303.0, 165.0), $grid->isInAGap(225.0, 185.0), $grid->isInAGap(225.0, 165.0)]);
    }

    public function testTheBarsOfAChartLieOnItsLines(): void
    {
        $charts = [...$this->gridsOf('gr-26.5190.01-page-24.svg'), ...$this->gridsOf('gr-26.5190.01-page-30.svg')];

        self::assertGreaterThan(1, count($charts));
        self::assertSame([[true, false]], array_values(array_unique(array_map(self::fillsOnLinesOf(...), $charts), SORT_REGULAR)));
    }

    public function testAnEndOnNoOtherLineIsFree(): void
    {
        // Two rows and two columns of 100 points; a line down and a line across end inside a row and inside a column.
        $frame = [self::line(0.0, 0.0, 200.0, 0.0), self::line(0.0, 100.0, 200.0, 100.0), self::line(0.0, 200.0, 200.0, 200.0), self::line(0.0, 0.0, 0.0, 200.0), self::line(100.0, 0.0, 100.0, 200.0), self::line(200.0, 0.0, 200.0, 200.0)];
        [$grid] = $this->gridsAmong([...$frame, self::line(50.0, 130.0, 50.0, 200.0), self::line(100.0, 150.0, 170.0, 150.0)]);
        [$touching] = $this->gridsAmong([...$frame, self::line(50.0, 101.9, 50.0, 200.0), self::line(100.0, 150.0, 198.1, 150.0)]);

        self::assertSame([[75.0, 195.0]], $grid->freeEndsDown);
        self::assertSame([[255.0, 225.0]], $grid->freeEndsAcross);
        self::assertSame([[], []], [$touching->freeEndsDown, $touching->freeEndsAcross]);
    }

    public function testAnEndAtTheHeightOfALineOrAtADoubleLineIsNotFree(): void
    {
        $frame = [self::line(0.0, 0.0, 200.0, 0.0), self::line(0.0, 200.0, 200.0, 200.0), self::line(0.0, 0.0, 0.0, 200.0), self::line(100.0, 0.0, 100.0, 200.0), self::line(200.0, 0.0, 200.0, 200.0)];
        [$grid] = $this->gridsAmong([...$frame, self::line(0.0, 100.0, 100.0, 100.0), self::line(150.0, 100.0, 150.0, 200.0)]);

        self::assertSame([], $grid->freeEndsDown, 'at the height of a border of the grid');

        [$atADoubleLine] = $this->gridsAmong([...$frame, self::line(0.0, 100.0, 200.0, 100.0), self::line(0.0, 103.0, 200.0, 103.0), self::line(150.0, 104.5, 150.0, 200.0)]);
        self::assertSame([], $atADoubleLine->freeEndsDown, 'at the second line of a double one, whose place is between the two');
    }

    public function testNoFillLiesOnALineOfATable(): void
    {
        foreach (['ag-zofingen-er-page-15', 'bs-budget-2027-page-313', 'thinkpython-page-225', 'gr-26.1574.01-page-10'] as $page) {
            foreach ($this->gridsOf($page . '.svg') as $grid) {
                self::assertSame([false, false], self::fillsOnLinesOf($grid), $page);
            }
        }
    }

    public function testTheBarsOfAProjectPlanLieOnTheLinesDownBetweenItsQuartersOnly(): void
    {
        [$table, $projectPlan] = $this->gridsOf('bl-afp-2027-2030-page-211.svg');

        self::assertSame([false, false], self::fillsOnLinesOf($table));
        self::assertSame([false, true], self::fillsOnLinesOf($projectPlan));
    }

    public function testWhiteLinesOnATintPartCellsAsFarAsTheTintReaches(): void
    {
        $table = $this->gridsOf('gr-26.1574.01-page-10.svg')[0];

        self::assertSame(8, $this->rowsAndColumnsOf($table)[1]);
        self::assertCount(8, array_filter($table->cells, static fn(DrawnGridCell $cell): bool => $cell->firstRow === 0));
        self::assertNotEmpty(
            array_filter($table->cells, static fn(DrawnGridCell $cell): bool => $cell->firstColumn === 2 && $cell->columnCount === 4),
            'below the header the lines are white on white, and four years stand in one cell',
        );
    }

    public function testALineThatALaterFillCoversIsNoEdge(): void
    {
        $lines = [...self::frame(100.0, 100.0, 300.0, 200.0), self::line(200.0, 100.0, 200.5, 200.0), self::line(100.0, 150.0, 300.0, 150.5)];
        $cover = new PaintedShape(PaintedShapeKind::Fill, new DrawingBox(101.0, 101.0, 299.0, 199.0), '#ffffff');

        self::assertSame([2, 2], $this->rowsAndColumnsOf($this->gridsAmong([$cover, ...$lines])[0]));
        self::assertSame([], $this->gridsAmong([...$lines, $cover]));
    }

    public function testALineInTheColourOfWhatLiesUnderItIsNoEdge(): void
    {
        $tint = new PaintedShape(PaintedShapeKind::Fill, new DrawingBox(100.0, 100.0, 300.0, 200.0), '#d0d8e0');

        self::assertCount(1, $this->gridsAmong([$tint, self::line(200.0, 100.0, 200.5, 200.0, '#ffffff')]));
        self::assertSame([], $this->gridsAmong([$tint, self::line(200.0, 100.0, 200.5, 200.0, '#d0d8e0')]));
    }

    /**
     * @return iterable<string, array{list<PaintedShape>, list<array{int, int}>}> the shapes; rows and columns of every grid
     */
    public static function provideMadeUpPages(): iterable
    {
        $frame = self::frame(100.0, 100.0, 300.0, 200.0);
        $middle = self::line(200.0, 100.0, 201.0, 200.0);
        $level = static fn(float $left, float $right, float $top = 150.0): PaintedShape => self::line($left, $top, $right, $top + 0.5);

        yield 'a frame alone' => [$frame, []];
        yield 'a frame with a line in it' => [[...$frame, $middle], [[1, 2]]];
        yield 'a line that a later white fill covers from right beyond its middle' => [[...$frame, $middle, self::fill(200.4, 101.0, 299.0, 199.0, '#ffffff')], [[1, 2]]];
        yield 'a line that a later white fill covers from left beyond its middle' => [[...$frame, $middle, self::fill(101.0, 101.0, 200.6, 199.0, '#ffffff')], [[1, 2]]];

        yield 'a tint as wide as the page' => [[self::fill(0.0, 100.0, 595.0, 300.0), self::line(300.0, 100.0, 300.5, 300.0)], [[1, 2]]];
        yield 'a tint as high as the page' => [[self::fill(100.0, 0.0, 250.0, 842.0), $level(100.0, 250.0)], [[2, 1]]];
        yield 'the ground of the page' => [[self::fill(1.0, 1.0, 594.0, 841.0), $level(1.0, 594.0)], []];
        yield 'the ground of a left page' => [[self::fill(0.0, 0.0, 297.5, 842.0), $level(0.0, 297.5)], []];
        yield 'the ground of a right page' => [[self::fill(297.5, 0.0, 595.0, 842.0), $level(297.5, 595.0)], []];
        yield 'a tint that ends in the middle of the page' => [[self::fill(100.0, 0.0, 297.5, 842.0), $level(100.0, 297.5)], [[2, 1]]];
        yield 'a tint that starts in the middle of the page' => [[self::fill(297.5, 0.0, 500.0, 842.0), $level(297.5, 500.0)], [[2, 1]]];

        yield 'two tints of one colour that part by less than a point' => [[self::fill(100.0, 100.0, 199.6, 200.0), self::fill(200.4, 100.0, 300.0, 200.0)], [[1, 2]]];
        yield 'two tints of one colour that all but touch' => [[self::fill(100.0, 100.0, 199.9, 200.0), self::fill(200.1, 100.0, 300.0, 200.0)], []];

        $image = self::image(100.0, 100.0, 300.0, 200.0);

        yield 'an image on the bare page' => [[$image, $level(100.0, 300.0)], []];
        yield 'an image on a tint' => [[self::fill(50.0, 50.0, 350.0, 250.0), $image, $level(100.0, 300.0)], [[2, 1]]];

        $dashes = static fn(float $gap, float $jump): array => array_map(
            static fn(int $index): PaintedShape => $level(100.0 + $index * (2.0 + $gap), 102.0 + $index * (2.0 + $gap), 150.0 + $index % 2 * $jump),
            range(0, (int) ceil(200.0 / (2.0 + $gap)) - 1),
        );

        yield 'a line of dashes' => [[...$frame, ...$dashes(1.5, 0.0)], [[2, 1]]];
        yield 'a line of dashes that lie a little higher and lower' => [[...$frame, ...$dashes(1.0, 1.0)], [[2, 1]]];
        yield 'dots' => [[...$frame, ...$dashes(2.5, 0.0)], []];
        yield 'a tick on the frame' => [[...$frame, $middle, self::line(150.0, 100.0, 150.5, 102.0)], [[1, 2]]];
    }

    /**
     * @param list<PaintedShape>    $shapes
     * @param list<array{int, int}> $expected
     */
    #[DataProvider('provideMadeUpPages')]
    public function testFindsTheRowsAndColumnsOf(array $shapes, array $expected): void
    {
        self::assertSame($expected, array_map($this->rowsAndColumnsOf(...), $this->gridsAmong($shapes)));
    }

    public function testALineLiesWhereMostOfItsPiecesLie(): void
    {
        $pieces = [self::line(100.0, 150.75, 150.0, 151.25), self::line(150.0, 149.75, 300.0, 150.25)];
        $grid = $this->gridsAmong([...self::frame(100.0, 100.0, 300.0, 200.0), ...$pieces])[0];

        self::assertEqualsWithDelta(150.25, $grid->rowEdges[1] / SvgDrawingReader::PIXELS_PER_POINT, 0.001);
    }

    public function testAShortPieceOnALongOneDoesNotEndTheLine(): void
    {
        $top = [self::line(100.0, 100.0, 300.0, 100.5), self::line(110.0, 100.0, 120.0, 100.5), self::line(290.0, 100.0, 400.0, 100.5)];
        $others = [self::line(100.0, 199.5, 400.0, 200.0), ...array_map(static fn(float $left): PaintedShape => self::line($left, 100.0, $left + 0.5, 200.0), [100.0, 250.0, 350.0, 399.5])];

        self::assertSame([], $this->openCellsOf($this->gridsAmong([...$top, ...$others])[0]));
    }

    /**
     * @return iterable<string, array{list<PaintedShape>, list<DrawnGridCell>}> what is drawn in a frame of 300 by 100 points
     */
    public static function provideAreasThatAreNoRectangles(): iterable
    {
        $down = static fn(float $left, float $top, float $bottom): PaintedShape => self::line($left, $top, $left + 0.5, $bottom);
        $across = static fn(float $left, float $right, float $top): PaintedShape => self::line($left, $top, $right, $top + 0.5);

        yield 'a box in the corner of a cell' => [
            [$down(200.0, 100.0, 200.0), $down(300.0, 150.0, 200.0), $across(300.0, 400.0, 150.0)],
            [new DrawnGridCell(0, 0, 2, 1, true), new DrawnGridCell(0, 1, 2, 2, true)],
        ];
        yield 'a box on the line between two cells' => [
            [$down(200.0, 100.0, 200.0), self::fill(180.0, 140.0, 200.0, 160.0)],
            [new DrawnGridCell(0, 0, 3, 2, true), new DrawnGridCell(0, 2, 3, 1, true)],
        ];
        yield 'two areas that reach into each other' => [
            [$down(150.0, 100.0, 150.0), $across(150.0, 250.0, 150.0), $down(250.0, 150.0, 200.0), $down(300.0, 100.0, 200.0)],
            [new DrawnGridCell(0, 0, 2, 3, true), new DrawnGridCell(0, 3, 2, 1, true)],
        ];
        yield 'the rectangle around an area and the box that sticks out of it reaches a third one' => [
            [$down(150.0, 100.0, 150.0), $across(150.0, 300.0, 150.0), $down(200.0, 150.0, 200.0), $down(300.0, 100.0, 200.0)],
            [new DrawnGridCell(0, 0, 2, 3, true), new DrawnGridCell(0, 3, 2, 1, true)],
        ];
        yield 'boxes under each other in an area as wide as the grid' => [
            [self::fill(380.0, 110.0, 400.0, 130.0), self::fill(380.0, 140.0, 400.0, 160.0), $across(100.0, 400.0, 180.0)],
            [new DrawnGridCell(0, 0, 5, 2, true), new DrawnGridCell(5, 0, 1, 2, true)],
        ];
        yield 'boxes under each other on the side of a cell' => [
            [$down(300.0, 100.0, 200.0), self::fill(280.0, 110.0, 300.0, 130.0), self::fill(280.0, 160.0, 300.0, 180.0)],
            [new DrawnGridCell(0, 0, 5, 2, true), new DrawnGridCell(0, 2, 5, 1, true)],
        ];
    }

    /**
     * @param list<PaintedShape>  $inside
     * @param list<DrawnGridCell> $expected
     */
    #[DataProvider('provideAreasThatAreNoRectangles')]
    public function testTheRectangleAroundAnAreaIsTheCell(array $inside, array $expected): void
    {
        self::assertEquals($expected, $this->gridsAmong([...self::frame(100.0, 100.0, 400.0, 200.0), ...$inside])[0]->cells);
    }

    /**
     * @return iterable<string, array{float, list<PaintedShape>, int}> the right side of a frame that is 300 points high, the
     *         lines in it, and the number of its columns
     */
    public static function provideAreasAroundTheSameBox(): iterable
    {
        yield 'two at the corners of a middle box' => [400.0, [
            self::line(200.0, 200.0, 400.0, 200.5),
            self::line(100.0, 300.0, 300.0, 300.5),
            self::line(200.0, 200.0, 200.5, 400.0),
            self::line(300.0, 100.0, 300.5, 300.0),
        ], 3];
        yield 'two whose common rectangle reaches a third one that sticks out of it' => [500.0, [
            self::line(200.0, 200.0, 400.0, 200.5),
            self::line(100.0, 300.0, 300.0, 300.5),
            self::line(200.0, 200.0, 200.5, 400.0),
            self::line(300.0, 100.0, 300.5, 300.0),
            self::line(400.0, 200.0, 400.5, 400.0),
        ], 4];
    }

    /**
     * @param list<PaintedShape> $lines
     */
    #[DataProvider('provideAreasAroundTheSameBox')]
    public function testAreasAroundTheSameBoxAreOneCell(float $right, array $lines, int $columnCount): void
    {
        $grids = $this->gridsAmong([...self::frame(100.0, 100.0, $right, 400.0), ...$lines, ...self::frame($right, 100.0, 550.0, 400.0)]);

        self::assertEquals([new DrawnGridCell(0, 0, 3, $columnCount, true), new DrawnGridCell(0, $columnCount, 3, 1, true)], $grids[0]->cells);
    }

    /**
     * @return iterable<string, array{list<PaintedShape>, list<array{int, int}>, list<DrawnGridCell>}> what is drawn in a frame
     *         of 300 by 100 points, the places around the boxes by row and column, and the boxes and the cells beside them
     */
    public static function provideBoxesThatAreCells(): iterable
    {
        yield 'side by side in a cell' => [
            [self::fill(140.0, 100.0, 180.0, 150.0), self::fill(220.0, 100.0, 260.0, 150.0), self::line(300.0, 100.0, 300.5, 200.0)],
            [[0, 0], [0, 2], [0, 4], [1, 0], [1, 1], [1, 2], [1, 3], [1, 4]],
            [new DrawnGridCell(0, 1, 1, 1, true), new DrawnGridCell(0, 3, 1, 1, true), new DrawnGridCell(0, 5, 2, 1, true)],
        ];
    }

    /**
     * @param list<PaintedShape>     $inside
     * @param list<array{int, int}>  $placesAround
     * @param list<DrawnGridCell>    $expected
     */
    #[DataProvider('provideBoxesThatAreCells')]
    public function testBoxesSideBySideInAnAreaAreCellsAndEveryPlaceAroundThemIsOne(array $inside, array $placesAround, array $expected): void
    {
        $grid = $this->gridsAmong([...self::frame(100.0, 100.0, 400.0, 200.0), ...$inside])[0];

        self::assertEquals($expected, array_values(array_filter($grid->cells, static fn(DrawnGridCell $cell): bool => $cell->isEnclosed)));
        self::assertEquals(array_map(static fn(array $place): DrawnGridCell => new DrawnGridCell($place[0], $place[1], 1, 1, false), $placesAround), array_values($this->openCellsOf($grid)));
    }

    public function testFramedCellsInOneFrameAreCells(): void
    {
        // Tables whose cells have a frame each, with gaps between them.
        $countClosedCells = fn(DrawnGrid $grid): int => count($grid->cells) - count($this->openCellsOf($grid));

        self::assertSame([39], array_map($countClosedCells, $this->gridsOf('gr-26.1574.01-page-26.svg')));
        self::assertSame([16], array_map($countClosedCells, $this->gridsOf('gr-24.5111.02-page-2.svg')));
    }

    public function testARowOfMarkersWhereTheLinesBetweenTheColumnsEndIsNotOneCell(): void
    {
        // "5'Olten" in the lower timetable: once the times of eight trains, over 30 columns of the grid, were one cell.
        $cellsOfTheRow = array_filter($this->gridsOf('ch-sbb-timetable-page-7.svg')[1]->cells, static fn(DrawnGridCell $cell): bool => $cell->firstRow === 13);

        self::assertSame(3, max(array_map(static fn(DrawnGridCell $cell): int => $cell->columnCount, $cellsOfTheRow)));
    }

    /**
     * @return iterable<string, array{PaintedShape, bool}>
     */
    public static function provideShapesOnALine(): iterable
    {
        yield 'a bar across the line' => [self::fill(220.0, 140.0, 280.0, 160.0), true];
        yield 'a bar across the end of a line drawn in pieces' => [self::fill(220.0, 140.0, 300.0, 160.0), true];
        yield 'a bar longer than the piece of the line it lies on' => [self::fill(120.0, 140.0, 280.0, 160.0), true];
        yield 'a tint longer than the lines that covers a part of them' => [self::fill(250.0, 100.0, 480.0, 300.0), false];
        yield 'a bar that stands on the line' => [self::fill(220.0, 120.0, 280.0, 150.5), false];
        yield 'a bar that hangs on the line' => [self::fill(220.0, 150.0, 280.0, 180.0), false];
        yield 'an image across the line' => [self::image(220.0, 140.0, 280.0, 160.0), false];
    }

    #[DataProvider('provideShapesOnALine')]
    public function testTellsWhetherAFillLiesOnALine(PaintedShape $shape, bool $expected): void
    {
        $line = [self::line(100.0, 150.0, 200.0, 150.5), self::line(200.0, 150.0, 300.0, 150.5)];
        $lines = [...self::frame(100.0, 100.0, 300.0, 300.0), ...$line, self::line(100.0, 200.0, 300.0, 200.5), self::line(100.0, 250.0, 300.0, 250.5)];

        self::assertSame([$expected, false], self::fillsOnLinesOf($this->gridsAmong([...$lines, $shape])[0]));
        self::assertSame([false, false], self::fillsOnLinesOf($this->gridsAmong([$shape, ...$lines])[0]), 'the line lies on it');
    }

    public function testManyStripesUnderALineAndABandAreNoLimit(): void
    {
        $stripes = static fn(int $count): array => array_map(static fn(int $index): PaintedShape => self::fill(5.0 + 3 * $index, 5.0, 8.0 + 3 * $index, 505.0, $index % 2 === 0 ? '#ff0000' : '#0000ff'), range(0, $count - 1));
        $lines = array_map(static fn(int $index): PaintedShape => self::line(5.0, 10.0 + 12 * $index, 3005.0, 10.5 + 12 * $index), range(0, 39));
        $bands = array_map(static fn(int $index): PaintedShape => self::fill(5.0, 10.0 + 12 * $index, 1505.0, 16.0 + 12 * $index), range(0, 39));
        $gridCountOf = static fn(array $shapes): int => count((new DrawnGridFinder())->find(new DrawnShapes(3010.0, 510.0, [], [], [], $shapes), 0));

        self::assertSame(1, $gridCountOf([...$stripes(1000), ...$lines]));
        self::assertSame(1, $gridCountOf([...$stripes(500), ...$bands]));
    }

    public function testAPageWithoutAnEndHasNoGrid(): void
    {
        $fills = [self::fill(100.0, 100.0, 200.0, 200.0), self::fill(200.0, 100.0, 300.0, 200.0, '#ff0000')];

        self::assertCount(1, (new DrawnGridFinder())->find(new DrawnShapes(595.0, 842.0, [], [], [], $fills), 0));
        self::assertSame([], (new DrawnGridFinder())->find(new DrawnShapes(INF, 842.0, [], [], [], $fills), 0));
        self::assertSame([], (new DrawnGridFinder())->find(new DrawnShapes(595.0, INF, [], [], [], $fills), 0));
    }

    public function testTheGridsStandFromTopToBottomAndFromLeftToRight(): void
    {
        $gridAt = static fn(float $left, float $top): array => [...self::frame($left, $top, $left + 100.0, $top + 100.0), self::line($left + 50.0, $top, $left + 50.5, $top + 100.0)];
        // Its lines down stand out above its uppermost line across.
        $gridWithLinesAboveIt = static fn(float $left, float $uppermostLine): array => [
            self::line($left, $uppermostLine, $left + 80.0, $uppermostLine + 0.5), self::line($left, 180.0, $left + 80.0, 180.5),
            ...array_map(static fn(float $offset): PaintedShape => self::line($left + $offset, 90.0, $left + $offset + 0.5, 180.0), [0.0, 40.0, 79.5]),
        ];
        $grids = $this->gridsAmong([...$gridAt(250.0, 100.0), ...$gridAt(100.0, 100.0), ...$gridAt(100.0, 300.0), ...$gridWithLinesAboveIt(400.0, 120.0), ...$gridWithLinesAboveIt(10.0, 130.0)]);

        self::assertSame([[90, 10], [90, 400], [100, 100], [100, 250], [300, 100]], array_map(
            static fn(DrawnGrid $grid): array => [(int) round($grid->top() / SvgDrawingReader::PIXELS_PER_POINT), (int) round($grid->left() / SvgDrawingReader::PIXELS_PER_POINT)],
            $grids,
        ));
    }

    public function testEndsOnAStaircaseOfThousandsOfLines(): void
    {
        $lines = [];

        for ($place = 10.0; $place < 10010.0; $place += 4.0) {
            $lines[] = self::line($place, $place, $place + 4.0, $place + 0.5);
            $lines[] = self::line($place + 4.0, $place, $place + 4.5, $place + 4.0);
        }

        $startedAt = hrtime(true);

        self::assertSame([], (new DrawnGridFinder())->find(new DrawnShapes(10020.0, 10020.0, [], [], [], $lines), 0));
        self::assertLessThan(5.0, (hrtime(true) - $startedAt) / 1e9);
    }

    public function testEndsOnAPageOfFiveThousandLines(): void
    {
        $lines = [];

        for ($index = 0; $index < 2500; ++$index) {
            $lines[] = self::line(10.0 + 4 * $index, 10.0, 10.5 + 4 * $index, 10010.0);
            $lines[] = self::line(10.0, 10.0 + 4 * $index, 10010.0, 10.5 + 4 * $index);
        }

        $startedAt = hrtime(true);

        self::assertSame([], (new DrawnGridFinder())->find(new DrawnShapes(10020.0, 10020.0, [], [], [], $lines), 0));
        self::assertLessThan(5.0, (hrtime(true) - $startedAt) / 1e9);
    }

    public function testEndsOnThousandsOfCellsDrawnApart(): void
    {
        $cellAt = static fn(int $row, int $column): DrawingBox => new DrawingBox(10.0 + 12 * $column, 10.0 + 12 * $row, 18.0 + 12 * $column, 18.0 + 12 * $row);
        $staircase = array_merge(...array_map(static fn(int $step): array => [$cellAt($step, $step), $cellAt($step, $step + 1)], range(0, 2399)));
        $field = array_map(static fn(int $index): DrawingBox => $cellAt(intdiv($index, 70), $index % 70), range(0, 4899));
        // Every three cells are a grid of their own, so each grid asks what is drawn between its cells.
        $corners = array_merge(...array_map(static fn(int $step): array => [$cellAt(3 * $step, 3 * $step), $cellAt(3 * $step, 3 * $step + 1), $cellAt(3 * $step + 1, 3 * $step + 1)], range(0, 1665)));
        $countGrids = static function (array $cells, float $pageSide): int {
            $tints = array_map(static fn(DrawingBox $cell): PaintedShape => self::fill($cell->left, $cell->top, $cell->right, $cell->bottom), $cells);

            return count((new DrawnGridFinder())->find(new DrawnShapes($pageSide, $pageSide, $cells, [], [], $tints), 0));
        };
        $secondsFor = static function (array $cells, float $pageSide, int $expectedGridCount) use ($countGrids): float {
            $startedAt = hrtime(true);
            self::assertSame($expectedGridCount, $countGrids($cells, $pageSide));

            return (hrtime(true) - $startedAt) / 1e9;
        };

        self::assertLessThan(5.0, $secondsFor($staircase, 29000.0, 0) + $secondsFor($field, 870.0, 1));
        self::assertLessThan(1.5, $secondsFor($corners, 60000.0, 1666));
    }

    public function testEndsOnAPageOfThousandsOfFillsThatCrossEachOther(): void
    {
        $fills = [];

        for ($index = 0; $index < 2000; ++$index) {
            $fills[] = new PaintedShape(PaintedShapeKind::Fill, new DrawingBox(5.0 + 4 * $index, 5.0, 8.0 + 4 * $index, 8005.0), '#ff0000');
        }

        for ($index = 0; $index < 2000; ++$index) {
            $fills[] = new PaintedShape(PaintedShapeKind::Fill, new DrawingBox(5.0, 5.0 + 4 * $index, 8005.0, 8.0 + 4 * $index), '#00ff00');
        }

        $startedAt = hrtime(true);

        self::assertSame([], (new DrawnGridFinder())->find(new DrawnShapes(8010.0, 8010.0, [], [], [], $fills), 0));
        self::assertLessThan(5.0, (hrtime(true) - $startedAt) / 1e9);
    }

    public function testEndsOnAPageOfAThousandLinesOverAThousandStripes(): void
    {
        self::assertSame([], $this->gridsOfLinesOverStripes(lineColour: '#00ff00'), 'a line in one colour, seen from end to end');
        self::assertSame([], $this->gridsOfLinesOverStripes(lineColour: '#ff0000'), 'a line that is seen on every second stripe');
    }

    /**
     * Within less than 100 MB: PHP often runs with a limit of 128.
     *
     * @return list<DrawnGrid>
     */
    private function gridsOfLinesOverStripes(string $lineColour): array
    {
        $shapes = [];

        for ($index = 0; $index < 1000; ++$index) {
            $shapes[] = self::fill(5.0 + 3 * $index, 5.0, 8.0 + 3 * $index, 5005.0, $index % 2 === 0 ? '#ff0000' : '#0000ff');
        }

        for ($index = 0; $index < 1000; ++$index) {
            $shapes[] = self::line(5.0, 10.0 + 4 * $index, 3005.0, 10.5 + 4 * $index, $lineColour);
        }

        memory_reset_peak_usage();
        $memoryBefore = memory_get_usage();
        $startedAt = hrtime(true);
        $grids = (new DrawnGridFinder())->find(new DrawnShapes(3010.0, 5010.0, [], [], [], $shapes), 0);

        self::assertLessThan(5.0, (hrtime(true) - $startedAt) / 1e9);
        self::assertLessThan(100e6, memory_get_peak_usage() - $memoryBefore);

        return $grids;
    }

    /**
     * @return list<DrawnGrid>
     */
    private function gridsOf(string $fixture): array
    {
        $svg = (string) file_get_contents(__DIR__ . '/../../fixtures/svg/' . $fixture);

        return (new DrawnGridFinder())->find((new SvgDrawingReader())->readDrawnShapes($svg, 0), 0);
    }

    /**
     * @param list<PaintedShape> $shapes on a page of A4
     *
     * @return list<DrawnGrid>
     */
    private function gridsAmong(array $shapes): array
    {
        return (new DrawnGridFinder())->find(new DrawnShapes(595.0, 842.0, [], [], [], $shapes), 0);
    }

    /**
     * @return array{int, int}
     */
    private function rowsAndColumnsOf(DrawnGrid $grid): array
    {
        return [count($grid->rowEdges) - 1, count($grid->columnEdges) - 1];
    }

    /**
     * @return array<int, DrawnGridCell>
     */
    private function openCellsOf(DrawnGrid $grid): array
    {
        return array_filter($grid->cells, static fn(DrawnGridCell $cell): bool => !$cell->isEnclosed);
    }

    /**
     * @return array{float, float, float, float} left, top, right and bottom
     */
    private function boxInPointsOf(DrawnGrid $grid): array
    {
        return [$grid->left() / SvgDrawingReader::PIXELS_PER_POINT, $grid->top() / SvgDrawingReader::PIXELS_PER_POINT, $grid->right() / SvgDrawingReader::PIXELS_PER_POINT, $grid->bottom() / SvgDrawingReader::PIXELS_PER_POINT];
    }

    private static function line(float $left, float $top, float $right, float $bottom, string $colour = '#000000'): PaintedShape
    {
        return new PaintedShape(PaintedShapeKind::Line, new DrawingBox($left, $top, $right, $bottom), $colour);
    }

    private static function fill(float $left, float $top, float $right, float $bottom, string $colour = '#d0d8e0'): PaintedShape
    {
        return new PaintedShape(PaintedShapeKind::Fill, new DrawingBox($left, $top, $right, $bottom), $colour);
    }

    private static function image(float $left, float $top, float $right, float $bottom): PaintedShape
    {
        return new PaintedShape(PaintedShapeKind::Image, new DrawingBox($left, $top, $right, $bottom), null);
    }

    /**
     * @return list<PaintedShape> the white fill that some programs paint first
     */
    private static function sheet(): array
    {
        return [self::fill(0.0, 0.0, 595.0, 842.0, '#ffffff')];
    }

    /**
     * @return list<PaintedShape>
     */
    private static function twoRowsOfTwoCells(string $colour): array
    {
        return array_map(static fn(array $box): PaintedShape => self::fill($box[0], $box[1], $box[2], $box[3], $colour), [
            [100.0, 100.0, 200.0, 120.0], [224.0, 100.0, 324.0, 120.0], [100.0, 150.0, 200.0, 170.0], [224.0, 150.0, 324.0, 170.0],
        ]);
    }

    /**
     * @return list<PaintedShape>
     */
    private static function frame(float $left, float $top, float $right, float $bottom): array
    {
        return [
            self::line($left, $top, $right, $top + 0.5),
            self::line($left, $bottom - 0.5, $right, $bottom),
            self::line($left, $top, $left + 0.5, $bottom),
            self::line($right - 0.5, $top, $right, $bottom),
        ];
    }

    /**
     * @return array{bool, bool} whether a fill lies on a line across the grid and on a line down
     */
    private static function fillsOnLinesOf(DrawnGrid $grid): array
    {
        return [$grid->hasAFillOnALineAcross, $grid->hasAFillOnALineDown];
    }
}
