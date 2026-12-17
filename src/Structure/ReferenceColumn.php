<?php

declare(strict_types=1);

namespace PdfReader\Structure;

use PdfReader\Document\CellAlignment;
use PdfReader\Document\TableCell;
use PdfReader\Document\TableRow;
use PdfReader\Layout\LayoutRun;

/**
 * The footnote references in the margin beside a table become a last column of their own, so that each stays
 * with its row and no amount gets a digit glued to it. The layout reader does not mark every reference (a list such as
 * "3,4"): where those already are the last column, the others go into it.
 *
 * @internal Helper of the structure stages, not part of the public API.
 */
final class ReferenceColumn
{
    /**
     * @param non-empty-list<TableRow> $rows
     * @param array<int, list<string>> $referencesByRow
     * @param array<int, string>       $tabLetters      header row index => the heading of the column
     *
     * @return non-empty-list<TableRow> the rows with the references in a new last column, unchanged when there are none
     */
    public static function appendReferenceColumn(array $rows, array $referencesByRow, array $tabLetters): array
    {
        if ($referencesByRow === []) {
            return $rows;
        }

        return array_map(static fn(int $rowIndex, TableRow $row): TableRow => new TableRow(
            [...$row->cells, self::referenceCell($row, $rowIndex, $referencesByRow, $tabLetters)],
            $row->header,
        ), array_keys($rows), $rows);
    }

    /**
     * The references go into the empty cells of the last column; its own texts stay.
     *
     * @param non-empty-list<TableRow> $rows
     * @param array<int, list<string>> $referencesByRow
     * @param array<int, string>       $tabLetters      header row index => the heading of the column
     *
     * @return non-empty-list<TableRow>
     */
    public static function fillLastColumnWithReferences(array $rows, array $referencesByRow, array $tabLetters): array
    {
        return array_map(static function (int $rowIndex, TableRow $row) use ($referencesByRow, $tabLetters): TableRow {
            $cells = $row->cells;
            $last = array_pop($cells);
            $cells[] = $last->isEmpty()
                ? self::referenceCell($row, $rowIndex, $referencesByRow, $tabLetters)
                : new TableCell($last->text, CellAlignment::Left, $last->bold, $last->italic, $last->indent, $last->spans);

            return new TableRow($cells, $row->header);
        }, array_keys($rows), $rows);
    }

    /**
     * @param array<int, list<string>> $referencesByRow
     * @param array<int, string>       $tabLetters
     */
    private static function referenceCell(TableRow $row, int $rowIndex, array $referencesByRow, array $tabLetters): TableCell
    {
        $text = $tabLetters[$rowIndex] ?? implode(' ', $referencesByRow[$rowIndex] ?? []);

        return new TableCell($text, CellAlignment::Left, $row->header && isset($tabLetters[$rowIndex]));
    }

    /**
     * Whether the column stands where the references stand, holds nothing but reference lists below the header and
     * leaves room in every row that has a reference.
     *
     * @param list<?LayoutRun> $column          the cell of the column in every row
     * @param list<TableLine>  $lines
     * @param list<int>        $rowsWithEntries the rows that have a reference or a tab letter
     * @param int              $headerRows      the number of header rows, whose labels may be any text
     */
    public static function isTheColumnOfTheReferences(array $column, array $lines, array $rowsWithEntries, int $headerRows): bool
    {
        $extents = array_filter(array_map(static fn(TableLine $line): ?array => $line->referenceExtent(), $lines));
        $cells = array_filter($column);

        if ($extents === [] || array_intersect(array_keys($cells), $rowsWithEntries) !== []) {
            return false;
        }

        $left = min(array_column($extents, 0));
        $right = max(array_column($extents, 1));

        return array_all($cells, static fn(LayoutRun $cell, int $row): bool => $cell->right > $left && $cell->left < $right
            && ($row < $headerRows || TableLine::isReferenceList($cell->text)));
    }
}
