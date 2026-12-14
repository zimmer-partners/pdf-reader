<?php

declare(strict_types=1);

namespace PdfReader\Structure;

use PdfReader\Document\TableCell;
use PdfReader\Document\TableRow;
use PdfReader\Document\TextBlock;
use PdfReader\Layout\LayoutLine;
use PdfReader\Layout\LayoutRun;

/**
 * The numbers beside the rows of a table of values that refer to explanations below it: the rightmost column, when it
 * holds only numbers from 1 to 99. A cell can name several notes ("1,2"), and a tab letter can follow ("2 PD").
 *
 * A table of values has a row, not a header row, with two or more amounts left of that column: the page numbers of a
 * printed table of contents are no margin numbers. A row of values that no table took, a line with two or more amounts
 * that ends in a margin number, counts like a table of that row (a table of a single row is not read as one).
 *
 * @internal Helper of the structure stages, not part of the public API.
 */
final class MarginNumbers
{
    private const string MARGIN_NUMBERS_PATTERN = '/^([1-9]\d?(?:\s?,\s?[1-9]\d?)*)(?: \p{Lu}{1,4})?$/u';
    private const int MIN_AMOUNTS_IN_A_ROW_OF_VALUES = 2;

    /**
     * @return list<int> from top to bottom, header rows left out; empty when the block has no column of margin numbers or
     *     is no table of values, as any block that is no table
     */
    public static function of(TextBlock $table, AmountText $amountText): array
    {
        return self::isATableOfValues($table, $amountText) ? self::readLastColumn(self::bodyRows($table)) : [];
    }

    public static function isATableOfValues(TextBlock $table, AmountText $amountText): bool
    {
        return array_any(self::bodyRows($table), static fn(TableRow $row): bool => self::isRowOfValues(
            array_map(static fn(TableCell $cell): string => $cell->text, $row->cells),
            $amountText,
        ));
    }

    /**
     * The margin numbers at the end of a row of values that no table took; empty for any other line.
     *
     * @return list<int>
     */
    public static function ofLine(LayoutLine $line, AmountText $amountText): array
    {
        $texts = array_map(static fn(LayoutRun $run): string => $run->text, TableLine::segmentsOf($line));

        return self::isRowOfValues($texts, $amountText) ? self::parseCell($texts[array_key_last($texts)]) : [];
    }

    /**
     * @return array<TableRow>
     */
    private static function bodyRows(TextBlock $table): array
    {
        return array_filter($table->rows, static fn(TableRow $row): bool => !$row->header);
    }

    /**
     * @param array<string> $cells
     */
    private static function isRowOfValues(array $cells, AmountText $amountText): bool
    {
        $amounts = array_filter(array_slice($cells, 0, -1), $amountText->isAmount(...));

        return count($amounts) >= self::MIN_AMOUNTS_IN_A_ROW_OF_VALUES;
    }

    /**
     * @return list<int> the numbers a margin cell names; empty when it is none
     */
    private static function parseCell(string $text): array
    {
        return preg_match(self::MARGIN_NUMBERS_PATTERN, $text, $match) === 1
            ? array_map(intval(...), explode(',', $match[1]))
            : [];
    }

    /**
     * @param array<TableRow> $rows
     *
     * @return list<int>
     */
    private static function readLastColumn(array $rows): array
    {
        $numbers = [];

        foreach ($rows as $row) {
            $text = $row->cells[array_key_last($row->cells)]->text;

            if ($text === '') {
                continue;
            }

            $numbersOfTheCell = self::parseCell($text);

            if ($numbersOfTheCell === []) {
                return [];
            }

            array_push($numbers, ...$numbersOfTheCell);
        }

        return $numbers;
    }
}
