<?php

declare(strict_types=1);

namespace PdfReader\Structure;

use PdfReader\Layout\DrawnGrid;
use PdfReader\Layout\LayoutLine;

/**
 * Tells whether a drawn row holds several rows of the text that the grid cannot part:
 *
 * - Two of its cells or more hold as many lines at the same heights, or one holds several lines of numbers, and a cell
 *   beside them that reaches over the next drawn row too has a line at each of these heights. That cell names every row in a
 *   line of its own, but a cell over several drawn rows is never cut (RowsOfTheText): the table would have one row with two
 *   names and two amounts in each cell (26.1097.01, page 51). Nothing asks what these lines say: wrapped text at the same heights in all these cells is refused
 *   too; the corpora have no such grid, and its page stays text.
 * - Two of its cells or more still hold several lines of numbers (WrappedText::hasSeveralCellsOfNumbers()) when the text has
 *   parted what it can: the label beside them has more lines or fewer, so nobody can tell which amount belongs to what.
 *
 * @internal Helper of DrawnGridRule, not part of the public API.
 */
final readonly class JoinedGridRows
{
    /**
     * @param DrawnGrid        $grid  in the positions of the lines
     * @param list<LayoutLine> $lines those of its page
     */
    public static function areIn(DrawnGrid $grid, array $lines): bool
    {
        return self::areNamedInACellOverRows($grid, $lines) || self::areLinesOfNumbers($grid, $lines);
    }

    /**
     * @param list<LayoutLine> $lines
     */
    private static function areLinesOfNumbers(DrawnGrid $grid, array $lines): bool
    {
        $parted = ColumnsOfTheText::addTo(RowsOfTheText::addTo($grid, $lines), $lines);

        return array_any(RowsOfTheText::collectLinesByDrawnRow($parted, $lines), WrappedText::hasSeveralCellsOfNumbers(...));
    }

    /**
     * @param list<LayoutLine> $lines
     */
    private static function areNamedInACellOverRows(DrawnGrid $grid, array $lines): bool
    {
        $heightsOfCellsOverRows = self::collectHeightsOfCellsOverRows($grid, $lines);

        if ($heightsOfCellsOverRows === []) {
            return false;
        }

        // A cell with lines at the heights of the row reaches over it.
        $areNamed = static fn(array $linesOfACell): bool => array_any(
            $heightsOfCellsOverRows,
            static fn(array $heightsOfTheCell): bool => array_diff(array_column($linesOfACell, 'top'), $heightsOfTheCell) === [],
        );

        return array_any(
            RowsOfTheText::collectLinesByDrawnRow($grid, $lines),
            static fn(array $linesOfCells): bool => array_any(self::findCellsOfSeveralRows($linesOfCells), $areNamed),
        );
    }

    /**
     * @param non-empty-array<int, non-empty-list<LayoutLine>> $linesOfCells of a drawn row
     *
     * @return array<int, non-empty-list<LayoutLine>> the cells whose lines may be rows: all of several lines when these stand
     *                                                side by side, else those of numbers
     */
    private static function findCellsOfSeveralRows(array $linesOfCells): array
    {
        $cellsOfSeveralLines = array_filter($linesOfCells, static fn(array $linesOfACell): bool => count($linesOfACell) > 1);

        return $cellsOfSeveralLines !== [] && TextRowsOfADrawnRow::hasLinesSideBySide($cellsOfSeveralLines)
            ? $cellsOfSeveralLines
            : array_filter($cellsOfSeveralLines, WrappedText::holdsSeveralLinesOfNumbers(...));
    }

    /**
     * @param list<LayoutLine> $lines
     *
     * @return array<int, non-empty-list<float>> the upper edges of the lines of each cell over several rows, by its position
     */
    private static function collectHeightsOfCellsOverRows(DrawnGrid $grid, array $lines): array
    {
        $text = new DrawnGridText($grid);
        $heights = [];

        foreach ($lines as $line) {
            foreach (array_keys($text->partByCell($line)['cells']) as $position) {
                if ($grid->cells[$position]->rowCount > 1) {
                    $heights[$position][] = $line->top;
                }
            }
        }

        return $heights;
    }
}
