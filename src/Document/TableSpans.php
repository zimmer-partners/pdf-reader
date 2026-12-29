<?php

declare(strict_types=1);

namespace PdfReader\Document;

/**
 * The cells of a table that a cell with a colspan or a rowspan covers. They stay in their rows, empty, so every row
 * keeps the same number of cells.
 *
 * @internal Helper of the table blocks and of what reads them, not part of the public API.
 */
final class TableSpans
{
    /**
     * Whether every span stays inside the table and covers only cells that are empty, have no span of their own and are
     * covered by no other span.
     *
     * @param list<TableRow> $rows
     */
    public static function areValidFor(array $rows): bool
    {
        $covered = [];

        foreach (self::positionsUnderSpans($rows) as [$row, $column]) {
            $cell = $rows[$row]->cells[$column] ?? null;

            if ($cell === null || !$cell->isEmpty() || self::hasSpan($cell) || isset($covered[$row][$column])) {
                return false;
            }

            $covered[$row][$column] = true;
        }

        return true;
    }

    /**
     * @param list<TableRow> $rows the rows of a table whose spans are valid, or some consecutive ones of them: a span may run past the rows given
     *
     * @return array<int, array<int, true>> the covered positions, by row (from the first one given) and column; also those past the last row given
     */
    public static function findCoveredCells(array $rows): array
    {
        $covered = [];

        foreach (self::positionsUnderSpans($rows) as [$row, $column]) {
            $covered[$row][$column] = true;
        }

        return $covered;
    }

    public static function hasSpan(TableCell $cell): bool
    {
        return $cell->colspan > 1 || $cell->rowspan > 1;
    }

    /**
     * The positions are given one by one, so a check can stop at the first one outside the table, however large a span
     * in raw data is.
     *
     * @param list<TableRow> $rows
     *
     * @return iterable<array{int, int}> row and column of every position under a span, without the spanning cell
     */
    private static function positionsUnderSpans(array $rows): iterable
    {
        foreach ($rows as $row => $tableRow) {
            foreach ($tableRow->cells as $column => $cell) {
                for ($offset = 1; $offset < $cell->colspan * $cell->rowspan; $offset++) {
                    yield [$row + intdiv($offset, $cell->colspan), $column + $offset % $cell->colspan];
                }
            }
        }
    }
}
