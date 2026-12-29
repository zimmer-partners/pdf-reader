<?php

declare(strict_types=1);

namespace PdfReader\Structure;

use PdfReader\Layout\DrawnGrid;
use PdfReader\Layout\DrawnGridCell;
use PdfReader\Layout\LayoutLine;

/**
 * Adds to a drawn grid the columns that its text shows and its lines leave out (TextColumnsOfADrawnColumn), and parts the
 * cells over several columns whose text stands in these columns: many tables draw a line down only where it helps the eye.
 *
 * A cell over several columns, drawn so or with new columns in it, is cut at all of them when its text reaches over none and
 * - the cell stands in the body of a column that the text parts, also when it fills one of the new columns only or none; or
 * - its text has a gap at one of them ("5'Basel SBB", "10 32", "10 45" of a timetable).
 * Else it stays one cell: a label over a group of columns.
 *
 * Runs after RowsOfTheText: a column shows in several cells, and where the drawing has one row for the whole body, only the
 * rows of the text give it several. The rows need no columns, because lines stand side by side whatever pieces they have; and
 * they compare the lines of cells over the same columns, of which there would be fewer after the cut.
 *
 * @internal Helper of DrawnGridRows, not part of the public API.
 */
final class ColumnsOfTheText
{
    /**
     * @param DrawnGrid        $grid  in the positions of the lines
     * @param list<LayoutLine> $lines those with a piece of text in a cell of the grid
     */
    public static function addTo(DrawnGrid $grid, array $lines): DrawnGrid
    {
        $linesOfColumns = self::collectLinesOfDrawnColumns($grid, $lines);
        $edges = array_filter(array_map(TextColumnsOfADrawnColumn::edges(...), $linesOfColumns));
        $isInABody = array_fill_keys(self::findBodyCells($grid, array_intersect_key($linesOfColumns, $edges), $edges), true);
        $grid = $grid->withEdgesInColumns($edges);
        $linesByCell = self::collectLinesByCell($grid, $lines);
        $cutCells = array_filter(
            array_keys($grid->cells),
            static fn(int $position): bool => self::isCut($linesByCell[$position] ?? [], self::findEdgesInside($grid, $grid->cells[$position]), isset($isInABody[$position])),
        );

        return $grid->withCellsCutAtTheColumns(array_values($cutCells));
    }

    /**
     * @param array<int, non-empty-array<int, non-empty-list<LayoutLine>>> $linesOfColumns of the parted columns
     * @param array<int, non-empty-list<float>>                            $edges          inside these columns
     *
     * @return list<int> the positions of the cells that stand in one of these columns alone, from the first parted one on
     */
    private static function findBodyCells(DrawnGrid $grid, array $linesOfColumns, array $edges): array
    {
        $positions = [];

        foreach ($linesOfColumns as $column => $linesOfCells) {
            $firstRow = TextColumnsOfADrawnColumn::findFirstCellOfTheBody($linesOfCells, $edges[$column]);
            $isInTheBody = static fn(DrawnGridCell $cell): bool => $cell->columnCount === 1 && $cell->firstColumn === $column && $cell->firstRow >= $firstRow;
            array_push($positions, ...array_keys(array_filter($grid->cells, $isInTheBody)));
        }

        return $positions;
    }

    /**
     * @param list<LayoutLine> $lines
     *
     * @return array<int, non-empty-array<int, non-empty-list<LayoutLine>>> the lines of the cells with text by the column of
     *                                                                      the grid and by the first row of the cell; without
     *                                                                      the cells over several columns
     */
    public static function collectLinesOfDrawnColumns(DrawnGrid $grid, array $lines): array
    {
        $linesByColumn = [];

        foreach (self::collectLinesByCell($grid, $lines) as $position => $linesOfACell) {
            $cell = $grid->cells[$position];

            if ($cell->columnCount === 1) {
                $linesByColumn[$cell->firstColumn][$cell->firstRow] = $linesOfACell;
            }
        }

        return $linesByColumn;
    }

    /**
     * @param list<LayoutLine> $lines
     *
     * @return array<int, non-empty-list<LayoutLine>> by the position of the cell in the grid, ascending
     */
    private static function collectLinesByCell(DrawnGrid $grid, array $lines): array
    {
        $text = new DrawnGridText($grid);
        $linesByCell = [];

        foreach ($lines as $line) {
            foreach ($text->partByCell($line)['cells'] as $position => $runs) {
                $linesByCell[$position][] = RestOfALine::of($line, $runs);
            }
        }

        ksort($linesByCell);

        return $linesByCell;
    }

    /**
     * @return list<float> the column edges that the cell reaches over
     */
    private static function findEdgesInside(DrawnGrid $grid, DrawnGridCell $cell): array
    {
        return array_slice($grid->columnEdges, $cell->firstColumn + 1, $cell->columnCount - 1);
    }

    /**
     * @param list<LayoutLine> $lines       of the cell
     * @param list<float>      $edgesInside the column edges that it reaches over
     */
    private static function isCut(array $lines, array $edgesInside, bool $isInABody): bool
    {
        $piecesOfLines = array_map(PiecesOfALine::of(...), $lines);
        $hasAGapAt = static fn(float $edge): bool => array_any($piecesOfLines, static fn(PiecesOfALine $pieces): bool => $pieces->hasAGapAt($edge));
        $isUnderText = static fn(float $edge): bool => array_any($piecesOfLines, static fn(PiecesOfALine $pieces): bool => $pieces->hasTextOver($edge));

        return ($isInABody || array_any($edgesInside, $hasAGapAt)) && !array_any($edgesInside, $isUnderText);
    }
}
