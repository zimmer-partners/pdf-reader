<?php

declare(strict_types=1);

namespace PdfReader\Structure;

use PdfReader\Document\CellAlignment;
use PdfReader\Document\TableCell;
use PdfReader\Document\TableRow;
use PdfReader\Layout\LayoutRun;

/**
 * The footnote references marked in the margin beside a table become a last column of their own, so that each stays
 * with its row and no amount gets a digit glued to it. The layout reader does not mark every reference (a list such as
 * "3,4"): where those already are the last column, the marked ones go into it.
 *
 * @internal Helper of the structure stages, not part of the public API.
 */
final class ReferenceColumn
{
    /**
     * @param non-empty-list<TableRow>     $rows
     * @param array<int, list<string>>     $referencesByRow
     * @param array<int, string>           $tabLetters      header row index => the heading of the column
     * @param bool                         $isLastColumn    whether the last column of the rows is the one of the references
     *
     * @return non-empty-list<TableRow>
     */
    public static function add(array $rows, array $referencesByRow, array $tabLetters, bool $isLastColumn): array
    {
        if ($referencesByRow === []) {
            return $rows;
        }

        return array_map(static function (int $rowIndex, TableRow $row) use ($referencesByRow, $tabLetters, $isLastColumn): TableRow {
            $text = $tabLetters[$rowIndex] ?? implode(' ', $referencesByRow[$rowIndex] ?? []);
            $cells = $row->cells;
            $last = $isLastColumn ? array_pop($cells) : null;
            $cells[] = $last === null || $last->isEmpty()
                ? new TableCell($text, CellAlignment::Left, $row->header && isset($tabLetters[$rowIndex]))
                : new TableCell($last->text, CellAlignment::Left, $last->bold, $last->italic, $last->indent, $last->spans);

            return new TableRow($cells, $row->header);
        }, array_keys($rows), $rows);
    }

    /**
     * Whether the column stands where the marked references stand, holds nothing but reference lists below the header
     * and leaves room in every row that has a marked one.
     *
     * @param list<?LayoutRun> $column          the cell of the column in every row
     * @param list<TableLine>  $lines
     * @param list<int>        $rowsWithEntries the rows that have a marked reference or a tab letter
     * @param int              $headerRows      the number of header rows, whose labels may be any text
     */
    public static function isTheColumnOfTheReferences(array $column, array $lines, array $rowsWithEntries, int $headerRows): bool
    {
        $extents = array_filter(array_map(static fn(TableLine $line): ?array => $line->marginReferenceExtent(), $lines));
        $cells = array_filter($column);

        if ($extents === [] || $cells === [] || array_intersect(array_keys($cells), $rowsWithEntries) !== []) {
            return false;
        }

        $left = min(array_column($extents, 0));
        $right = max(array_column($extents, 1));

        return array_all($cells, static fn(LayoutRun $cell, int $row): bool => $cell->right > $left && $cell->left < $right
            && ($row < $headerRows || TableLine::isReferenceList($cell->text)));
    }
}
