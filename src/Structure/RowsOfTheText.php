<?php

declare(strict_types=1);

namespace PdfReader\Structure;

use PdfReader\Layout\DrawnGrid;
use PdfReader\Layout\LayoutLine;

/**
 * Adds to a drawn grid the rows that its text shows and its lines leave out (TextRowsOfADrawnRow): many tables draw a line
 * under their header and between groups of rows only.
 *
 * Wrapped cells have to stay whole, so the drawn rows below the first one with text (the header) are cut only when
 * - in every one of them with more than one line the lines stand side by side in all cells, and none is a row of
 *   wrapped text (WrappedText): then each line is a row; or
 * - only one of them has text (the grid draws no line between two rows of its body) and its lines do not stand side by
 *   side: then the gaps in all cells part its rows.
 *
 * A cell over several drawn rows is never cut and tells nothing about their rows.
 *
 * @internal Helper of DrawnGridRows, not part of the public API.
 */
final class RowsOfTheText
{
    /**
     * @param DrawnGrid        $grid  in the positions of the lines
     * @param list<LayoutLine> $lines those with a piece of text in a cell of the grid
     */
    public static function addTo(DrawnGrid $grid, array $lines): DrawnGrid
    {
        $linesByRow = self::collectLinesByDrawnRow($grid, $lines);
        $body = array_slice($linesByRow, 1, preserve_keys: true);
        $rowsOfSeveralLines = array_filter($body, static fn(array $linesOfCells): bool => max(array_map(count(...), $linesOfCells)) > 1);

        if (!self::hasRowsInItsText($rowsOfSeveralLines, count($body) === 1, WrappedText::measureColumns($linesByRow))) {
            return $grid;
        }

        $edges = array_map(static fn(array $linesOfCells): array => self::findEdgesBetween(TextRowsOfADrawnRow::split($linesOfCells)), $rowsOfSeveralLines);

        return $grid->withEdgesInRows(array_filter($edges));
    }

    /**
     * @param list<LayoutLine> $lines
     *
     * @return array<int, non-empty-array<int, non-empty-list<LayoutLine>>> the lines of the cells with text by drawn row,
     *                                                                      ascending, and by the columns of the cell;
     *                                                                      without the cells over several rows
     */
    public static function collectLinesByDrawnRow(DrawnGrid $grid, array $lines): array
    {
        $text = new DrawnGridText($grid);
        $linesByRow = [];

        foreach ($lines as $line) {
            foreach ($text->partByCell($line)['cells'] as $position => $runs) {
                $cell = $grid->cells[$position];

                if ($cell->rowCount === 1) {
                    // A title over two columns is no line of the first of them, so the number of columns is part of the key.
                    $linesByRow[$cell->firstRow][$cell->firstColumn * count($grid->columnEdges) + $cell->columnCount][] = RestOfALine::of($line, $runs);
                }
            }
        }

        ksort($linesByRow);

        return $linesByRow;
    }

    /**
     * @param array<int, non-empty-array<int, non-empty-list<LayoutLine>>> $rowsOfSeveralLines
     * @param array<int, TextColumn>                                       $columns by the columns of the cell
     */
    private static function hasRowsInItsText(array $rowsOfSeveralLines, bool $isOneDrawnRow, array $columns): bool
    {
        return array_all($rowsOfSeveralLines, static fn(array $linesOfCells): bool => TextRowsOfADrawnRow::hasLinesSideBySide($linesOfCells)
            ? !WrappedText::isWrapped($linesOfCells, $columns)
            : $isOneDrawnRow);
    }

    /**
     * @param list<non-empty-array<int, non-empty-list<LayoutLine>>> $textRows
     *
     * @return list<float> the height halfway between the lines of each row and those of the next one
     */
    private static function findEdgesBetween(array $textRows): array
    {
        $centres = array_map(
            static fn(array $linesOfCells): array => array_map(static fn(LayoutLine $line): float => $line->top + $line->height / 2, array_merge(...array_values($linesOfCells))),
            $textRows,
        );
        $edges = [];

        for ($index = 1; $index < count($centres); ++$index) {
            $edges[] = (max($centres[$index - 1]) + min($centres[$index])) / 2;
        }

        return $edges;
    }
}
