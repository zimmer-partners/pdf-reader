<?php

declare(strict_types=1);

namespace PdfReader\Structure;

use PdfReader\Layout\LayoutLine;

/**
 * The rows that the text shows inside one drawn row of a grid. Two signs: every cell with text holds the same number of
 * lines at the same heights (each line is a row), or a gap stands in all cells at once (TextCellRows::groupIntoRows()).
 *
 * Two cells of wrapped text can show the first sign too, so whoever asks has to know that the text is not wrapped
 * (RowsOfTheText).
 *
 * @internal Helper of DrawnGridRows, not part of the public API.
 */
final class TextRowsOfADrawnRow
{
    /**
     * @param non-empty-array<int, non-empty-list<LayoutLine>> $linesOfCells the lines of each cell with text, from top to
     *                                                                       bottom, by the column of the cell
     *
     * @return list<non-empty-array<int, non-empty-list<LayoutLine>>> the lines of each row in the same form; at least one row
     */
    public static function split(array $linesOfCells): array
    {
        if (count($linesOfCells) < 2) {
            return [$linesOfCells];
        }

        return self::hasLinesSideBySide($linesOfCells) ? self::splitAtEveryLine($linesOfCells) : self::splitAtGapsInAllCells($linesOfCells);
    }

    /**
     * Whether two cells or more hold as many lines at the same heights. The layout writes what stands at one height as one
     * line, so the heights need no tolerance. A value in another font can be a line of its own a few pixels higher
     * (arxiv-resnet p8, the bold results); such a drawn row stays whole.
     *
     * @param array<int, non-empty-list<LayoutLine>> $linesOfCells
     */
    public static function hasLinesSideBySide(array $linesOfCells): bool
    {
        $heights = array_map(static fn(array $lines): array => array_column($lines, 'top'), array_values($linesOfCells));

        return count($heights) >= 2 && array_all($heights, static fn(array $ofACell): bool => $ofACell === $heights[0]);
    }

    /**
     * @param non-empty-array<int, non-empty-list<LayoutLine>> $linesOfCells
     *
     * @return list<non-empty-array<int, non-empty-list<LayoutLine>>>
     */
    private static function splitAtEveryLine(array $linesOfCells): array
    {
        $indexes = array_keys($linesOfCells[array_key_first($linesOfCells)]);

        return array_map(static fn(int $index): array => array_map(static fn(array $lines): array => [$lines[$index]], $linesOfCells), $indexes);
    }

    /**
     * @param non-empty-array<int, non-empty-list<LayoutLine>> $linesOfCells
     *
     * @return list<non-empty-array<int, non-empty-list<LayoutLine>>>
     */
    private static function splitAtGapsInAllCells(array $linesOfCells): array
    {
        $linesByHeight = [];

        foreach ($linesOfCells as $column => $lines) {
            foreach ($lines as $line) {
                $height = (string) $line->top;
                $linesByHeight[$height] ??= ['top' => $line->top, 'height' => $line->height, 'columns' => []];
                $linesByHeight[$height]['columns'][$column] = [...$linesByHeight[$height]['columns'][$column] ?? [], ...$line->runs];
            }
        }

        usort($linesByHeight, static fn(array $a, array $b): int => $a['top'] <=> $b['top']);
        $textCells = new TextCellRows(new LineJoiner());
        $rows = $textCells->groupIntoRows($linesByHeight, $textCells->findLinePitch($linesByHeight), [], false);

        return self::sortIntoRows($linesOfCells, $rows);
    }

    /**
     * @param non-empty-array<int, non-empty-list<LayoutLine>> $linesOfCells
     * @param list<array<int, list<array{top: float}>>>        $rows         the heights of the lines of each row by column, as
     *                                                                       TextCellRows gives them
     *
     * @return list<non-empty-array<int, non-empty-list<LayoutLine>>>
     */
    private static function sortIntoRows(array $linesOfCells, array $rows): array
    {
        $rowByHeight = [];

        foreach ($rows as $index => $row) {
            foreach (array_merge(...$row) as $line) {
                $rowByHeight[(string) $line['top']] = $index;
            }
        }

        $linesByRow = [];

        foreach ($linesOfCells as $column => $lines) {
            foreach ($lines as $line) {
                $linesByRow[$rowByHeight[(string) $line->top]][$column][] = $line;
            }
        }

        ksort($linesByRow);

        return array_values($linesByRow);
    }
}
