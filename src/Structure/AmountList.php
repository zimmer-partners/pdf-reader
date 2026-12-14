<?php

declare(strict_types=1);

namespace PdfReader\Structure;

use PdfReader\Document\TableCell;
use PdfReader\Document\TableRow;
use PdfReader\Document\TextBlock;

/**
 * A list of amounts that explains margin numbers, as TableDetector reads it: per row the number ('' for a further
 * amount of the entry above), a signed amount and the text, or only amount and text where the rows have no number at all.
 * Its rows are given in the form of the rows of ExplainingListRun.
 *
 * @internal Helper of the structure stages, not part of the public API.
 */
final class AmountList
{
    private const int CELLS_WITH_NUMBERS = 3;
    private const int CELLS_WITHOUT_NUMBERS = 2;
    private const string NUMBER_CELL_PATTERN = '/^(?:[1-9]\d?)?$/';
    private const string SIGNED_AMOUNT_CELL_PATTERN = '/^[+\-–]\d[\d’\']*(?:\.\d+)?$/u';

    public static function isOne(TextBlock $table): bool
    {
        return $table->rows !== [] && array_all($table->rows, self::isARowOfAList(...));
    }

    /**
     * @return list<array{string, string, string}> per row the number, the amount and the text
     */
    public static function rowsOf(TextBlock $list): array
    {
        return array_map(static function (TableRow $row): array {
            $texts = array_map(static fn(TableCell $cell): string => $cell->text, $row->cells);

            return count($texts) === self::CELLS_WITH_NUMBERS ? [$texts[0], $texts[1], $texts[2]] : ['', $texts[0], $texts[1] ?? ''];
        }, $list->rows);
    }

    /**
     * @param list<array{string, string, string}> $rows
     *
     * @return ?int the number of the last entry that has one
     */
    public static function lastNumberOf(array $rows): ?int
    {
        return self::firstNumberOf(array_reverse($rows));
    }

    /**
     * @param list<array{string, string, string}> $rows
     */
    public static function firstNumberOf(array $rows): ?int
    {
        $entry = array_find($rows, static fn(array $row): bool => $row[0] !== '');

        return $entry === null ? null : (int) $entry[0];
    }

    private static function isARowOfAList(TableRow $row): bool
    {
        $cells = $row->cells;

        if ($row->header) {
            return false;
        }

        if (count($cells) === self::CELLS_WITHOUT_NUMBERS) {
            return preg_match(self::SIGNED_AMOUNT_CELL_PATTERN, $cells[0]->text) === 1;
        }

        return count($cells) === self::CELLS_WITH_NUMBERS
            && preg_match(self::NUMBER_CELL_PATTERN, $cells[0]->text) === 1
            && preg_match(self::SIGNED_AMOUNT_CELL_PATTERN, $cells[1]->text) === 1;
    }
}
