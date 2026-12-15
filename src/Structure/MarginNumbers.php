<?php

declare(strict_types=1);

namespace PdfReader\Structure;

use PdfReader\Document\TableCell;
use PdfReader\Document\TableRow;
use PdfReader\Document\TextBlock;

/**
 * The numbers beside the rows of a table of values that refer to explanations below it: the rightmost column, when it
 * holds only numbers from 1 to 99. A cell can name several notes ("1,2"), and a tab letter can follow ("2 PD"). A long
 * cell can wrap into a row without values, which then holds the rest of it: further numbers (",11") or the last digit
 * of one ("1,1" and "0").
 *
 * A table of values has a row, not a header row, with two or more amounts left of that column: the page numbers of a
 * printed table of contents are no margin numbers.
 *
 * @internal Helper of the structure stages, not part of the public API.
 */
final class MarginNumbers
{
    private const string MARGIN_NUMBERS_PATTERN = '/^([1-9]\d?(?:\s?,\s?[1-9]\d?)*)(?: \p{Lu}{1,4})?$/u';
    private const string NAMED_NUMBERS = '([1-9]\d?(?:\s?,\s?[1-9]\d?)*(?: \p{Lu}{1,4})?)$';
    private const string NAMED_BY_A_CELL_PATTERN = '/(?<!\S)' . self::NAMED_NUMBERS . '/u';
    /** A line names numbers only behind a value. */
    private const string NAMED_BY_A_LINE_PATTERN = '/[\d%]\s+' . self::NAMED_NUMBERS . '/u';
    private const string REST_OF_A_WRAPPED_CELL_PATTERN = '/^(?:,.*|0)$/';
    private const string GLUED_FOOTNOTE_PATTERN = '/\p{Ll}(\d{1,2})$/u';
    private const int MIN_AMOUNTS_IN_A_ROW_OF_VALUES = 2;
    /** The label is in the first cell, or in the second when a code stands in front of it. */
    private const int FIRST_VALUE_COLUMN_AFTER_A_LABEL = 1;
    private const int FIRST_VALUE_COLUMN_AFTER_A_CODE_AND_A_LABEL = 2;
    private const string LETTER_PATTERN = '/\p{L}/u';

    /**
     * @return list<int> from top to bottom, header rows left out; empty when the block has no column of margin numbers or
     *     is no table of values, as any block that is no table
     */
    public static function of(TextBlock $table, AmountText $amountText): array
    {
        return self::isATableOfValues($table, $amountText) ? self::readLastColumn(self::bodyRows($table)) : [];
    }

    /**
     * The footnotes the labels of a table name: numbers glued to a word ("Beratungen1"), in any cell but the last of
     * its row.
     *
     * @return list<int>
     */
    public static function readFootnoteNumbers(TextBlock $table): array
    {
        $numbers = [];

        foreach ($table->rows as $row) {
            foreach (array_slice($row->cells, 0, -1) as $cell) {
                array_push($numbers, ...self::readNumbersAtTheEnd($cell->text, self::GLUED_FOOTNOTE_PATTERN));
            }
        }

        return $numbers;
    }

    /**
     * The numbers the last column names at all: also those of a column that is none of margin numbers, because a number
     * is fused to the value before it ("31.6 1").
     *
     * @return list<int>
     */
    public static function readNamedNumbers(TextBlock $table): array
    {
        $numbers = [];

        foreach (self::bodyRows($table) as $row) {
            array_push($numbers, ...self::readNumbersAtTheEnd($row->cells[array_key_last($row->cells)]->text, self::NAMED_BY_A_CELL_PATTERN));
        }

        return $numbers;
    }

    /**
     * The numbers a row of a table that no table block holds names behind its last value.
     *
     * @return list<int>
     */
    public static function readNamedNumbersOfARowLine(string $text): array
    {
        return self::readNumbersAtTheEnd($text, self::NAMED_BY_A_LINE_PATTERN);
    }

    /**
     * @return list<int>
     */
    private static function readNumbersAtTheEnd(string $text, string $pattern): array
    {
        return preg_match($pattern, $text, $match) === 1 ? self::parseCell($match[1]) : [];
    }

    public static function isATableOfValues(TextBlock $table, AmountText $amountText): bool
    {
        return array_any(self::bodyRows($table), static fn(TableRow $row): bool => self::isRowOfValues($row, $amountText));
    }

    /**
     * @return array<TableRow>
     */
    private static function bodyRows(TextBlock $table): array
    {
        return array_filter($table->rows, static fn(TableRow $row): bool => !$row->header);
    }

    private static function isRowOfValues(TableRow $row, AmountText $amountText): bool
    {
        $amounts = array_filter(array_slice($row->cells, 0, -1), static fn(TableCell $cell): bool => $amountText->isAmount($cell->text));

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

        foreach (self::joinWrappedCells($rows, self::hasAColumnOfCodes($rows) ? self::FIRST_VALUE_COLUMN_AFTER_A_CODE_AND_A_LABEL : self::FIRST_VALUE_COLUMN_AFTER_A_LABEL) as $text) {
            $numbersOfTheCell = self::parseCell($text);

            if ($numbersOfTheCell === []) {
                return [];
            }

            array_push($numbers, ...$numbersOfTheCell);
        }

        return $numbers;
    }

    /**
     * @param array<TableRow> $rows
     * @param int             $firstValueColumn the cells from this one on hold values (1: the label is the first cell; 2: a code is)
     *
     * @return list<string> the texts of the filled cells of the last column, the rest of a wrapped cell joined to it
     */
    private static function joinWrappedCells(array $rows, int $firstValueColumn): array
    {
        $texts = [];
        $isFilledAbove = false;

        foreach ($rows as $row) {
            $text = $row->cells[array_key_last($row->cells)]->text;

            if ($texts !== [] && $isFilledAbove && self::isWithoutValues($row, $firstValueColumn) && preg_match(self::REST_OF_A_WRAPPED_CELL_PATTERN, $text) === 1) {
                $texts[array_key_last($texts)] .= $text;
            } elseif ($text !== '') {
                $texts[] = $text;
            }

            $isFilledAbove = $text !== '';
        }

        return $texts;
    }

    private static function isWithoutValues(TableRow $row, int $firstValueColumn): bool
    {
        return array_all(array_slice($row->cells, $firstValueColumn, -1), static fn(TableCell $cell): bool => $cell->isEmpty());
    }

    /**
     * Whether the first cells are codes ("A1", "420") in front of labels with letters: then the label is in the second
     * cell, also of a row that wrapped.
     *
     * @param array<TableRow> $rows
     */
    private static function hasAColumnOfCodes(array $rows): bool
    {
        $rowsWithACode = array_filter($rows, static fn(TableRow $row): bool => $row->cells[0]->text !== '');

        return $rowsWithACode !== []
            && array_all($rowsWithACode, static fn(TableRow $row): bool => count($row->cells) > 2
                && preg_match(LabelCode::WHOLE_PATTERN, $row->cells[0]->text) === 1
                && preg_match(self::LETTER_PATTERN, $row->cells[1]->text) === 1);
    }
}
