<?php

declare(strict_types=1);

namespace PdfReader\Structure;

use PdfReader\Document\CellAlignment;
use PdfReader\Document\TableCell;
use PdfReader\Document\TableRow;

/**
 * Reads the account numbers in front of a label ("420 Ersatzabgaben", "30 Personalaufwand") and the codes of indicators
 * ("A1 Betreute Mitarbeitende", "C12 Fälle": a capital letter and one or two digits) as a column of their own.
 *
 * A table qualifies when at least three of its value rows (body rows with a cell other than the first that is not
 * empty) start with a number of two to four digits, one space and a capitalised word; a number that is a year is no
 * account number (one header cell like "Kt. Bezeichnung" is evidence enough for one row). Then every value row that
 * starts with one to four digits and a capitalised word or a bracket is split into number and label, a row that does not match (a total,
 * a group row without values) gets an empty number cell and keeps its text whole. A first header cell like
 * "Kt. Bezeichnung" is split over the two columns, any other header gets an empty first cell. Other tables are returned
 * unchanged.
 *
 * @internal Helper of the structure stages, not part of the public API.
 */
final class AccountNumberColumn
{
    private const ACCOUNT_PATTERN = '/^(' . LabelCode::NUMBER . '|' . LabelCode::INDICATOR . ') (\p{Lu}.*)$/us';
    /** Also a total of one digit ("5 Investitionsausgaben"). */
    private const SPLIT_PATTERN = '/^(\d{1,4}|' . LabelCode::INDICATOR . ') ((?:[\p{Lu}(]|[øØ∅] ).*)$/us';
    private const HEADER_PATTERN = '/^(\p{Lu}\p{L}{0,3}\.) (\p{Lu}\p{L}+)$/u';
    private const MIN_ROWS_WITH_ACCOUNT_NUMBER = 3;
    private const MIN_ROWS_WITH_ACCOUNT_NUMBER_UNDER_ACCOUNT_HEADER = 1;
    private const ROWS_OF_A_PAIR = 2;
    private const FIRST_YEAR = 1900;
    private const LAST_YEAR = 2100;

    /**
     * @param non-empty-list<TableRow> $rows
     *
     * @return non-empty-list<TableRow>
     */
    public function apply(array $rows): array
    {
        $rowsWithNumber = array_filter($rows, fn(TableRow $row): bool => $this->isValueRowWithNumber($row));

        $needed = $this->hasAccountHeader($rows) ? self::MIN_ROWS_WITH_ACCOUNT_NUMBER_UNDER_ACCOUNT_HEADER : self::MIN_ROWS_WITH_ACCOUNT_NUMBER;

        if (count($rowsWithNumber) < $needed && !$this->isPairOfConsecutiveIndicators($rowsWithNumber, $rows)) {
            return $rows;
        }

        return array_map(fn(TableRow $row): TableRow => $this->withNumberColumn($row), $rows);
    }

    /**
     * Two rows are enough where their codes follow each other in one series ("A1" and "A2", as in the pairs of
     * indicators of bl-afp): chance does not number two labels that way. Two codes of different letters ("A1", "B1") or
     * numbers that are no account numbers ("30", "31") stay a label with a number in front of it. The pair must be all
     * the value rows of the table: another row with values and no code ("Total") leaves two codes among labels.
     *
     * @param array<int, TableRow>     $rowsWithNumber
     * @param non-empty-list<TableRow> $rows
     */
    private function isPairOfConsecutiveIndicators(array $rowsWithNumber, array $rows): bool
    {
        $valueRows = array_filter($rows, fn(TableRow $row): bool => !$row->header && $this->hasValue($row));

        if (count($rowsWithNumber) !== self::ROWS_OF_A_PAIR || count($valueRows) !== self::ROWS_OF_A_PAIR) {
            return false;
        }

        $codes = array_map(fn(TableRow $row): string => $this->accountOf($row->cells[0])[0] ?? '', array_values($rowsWithNumber));

        return array_all($codes, static fn(string $code): bool => LabelCode::isIndicator($code))
            && $codes[0][0] === $codes[1][0]
            && (int) substr($codes[1], 1) === (int) substr($codes[0], 1) + 1;
    }

    /**
     * @param non-empty-list<TableRow> $rows
     */
    private function hasAccountHeader(array $rows): bool
    {
        return array_any($rows, fn(TableRow $row): bool => $row->header && preg_match(self::HEADER_PATTERN, $row->cells[0]->text) === 1);
    }

    private function isValueRowWithNumber(TableRow $row): bool
    {
        return !$row->header && $this->hasValue($row) && $this->accountOf($row->cells[0]) !== null;
    }

    private function hasValue(TableRow $row): bool
    {
        foreach (array_slice($row->cells, 1) as $cell) {
            if (!$cell->isEmpty()) {
                return true;
            }
        }

        return false;
    }

    /**
     * @return ?array{string, string} number and label
     */
    private function accountOf(TableCell $cell, string $pattern = self::ACCOUNT_PATTERN): ?array
    {
        if (preg_match($pattern, $cell->text, $matches) !== 1 || $this->isYear($matches[1])) {
            return null;
        }

        return [$matches[1], $matches[2]];
    }

    private function isYear(string $number): bool
    {
        return strlen($number) === 4 && (int) $number >= self::FIRST_YEAR && (int) $number <= self::LAST_YEAR;
    }

    private function withNumberColumn(TableRow $row): TableRow
    {
        $first = $row->cells[0];
        $rest = array_slice($row->cells, 1);

        if ($row->header) {
            $words = preg_match(self::HEADER_PATTERN, $first->text, $matches) === 1 ? [$matches[1], $matches[2]] : null;
        } else {
            $words = $this->hasValue($row) ? $this->accountOf($first, self::SPLIT_PATTERN) : null;
        }

        if ($words === null) {
            return new TableRow([new TableCell('', CellAlignment::Left, $first->bold), $first, ...$rest], $row->header);
        }

        return new TableRow([
            new TableCell($words[0], CellAlignment::Left, $first->bold),
            new TableCell($words[1], $first->alignment, $first->bold, $first->italic, $first->indent),
            ...$rest,
        ], $row->header);
    }
}
