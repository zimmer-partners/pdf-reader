<?php

declare(strict_types=1);

namespace PdfReader\Structure;

use PdfReader\Document\ColumnKind;
use PdfReader\Document\TableRow;
use PdfReader\Profile\Conventions;

/**
 * The kind of every column of a table, read from its finished body cells (header rows never count). A kind is set only
 * where every filled body cell meets the rule of the kind and at least two cells are filled (an account column needs
 * one); every other column is text. The rules reuse the patterns of the stages (AmountText, LabelCode):
 *
 * - account: the first column, every filled cell is a code of one to four digits or an indicator code (at least one of
 *   two to four digits or an indicator), and the column beside it holds words;
 * - reference: the last of at least three columns, every filled cell is a list of one to three numbers of up to three
 *   digits ("3", "2, 3"), and another column holds amounts;
 * - percent: every filled cell is an amount that ends in a percent sign (a dash may stand for none);
 * - year: every filled cell is a whole number from 1900 to 2100;
 * - text, not amount: a first column of plain whole numbers beside words (an explaining list) and a column of whole
 *   numbers of five or more digits without separator (project codes);
 * - amount: every filled cell is an amount, in brackets or not (a dash may stand for none), and at least one is a number.
 *
 * A marker cell ("n.a.", "k.A.", "x", ">100%") for no number is left out of the rule and is no filled cell.
 *
 * @internal Helper of the structure stages, not part of the public API.
 */
final readonly class ColumnKinds
{
    private const int MIN_FILLED_CELLS = 2;
    private const int MIN_YEAR = 1900;
    private const int MAX_YEAR = 2100;
    private const int MIN_COLUMNS_OF_A_REFERENCE_TABLE = 3;

    /** One to three numbers of one to three digits, separated by commas: the notes a row refers to. */
    private const string REFERENCE_PATTERN = '/^\d{1,3}(?:,\s*\d{1,3}){0,2}$/D';

    /** A code of an account column: one to four digits (a one-digit total) or an indicator code. */
    private const string ACCOUNT_CELL_PATTERN = '/^(?:\d{1,4}|' . LabelCode::INDICATOR . ')$/D';

    /** A whole number of five or more digits without a separator: a project code, no amount. */
    private const string PROJECT_CODE_PATTERN = '/^\d{5,}$/D';

    /** A cell that stands for no amount. */
    private const string DASH_PATTERN = '/^[\-–—]$/u';

    /**
     * A cell that means "no number here": "n.a.", "n.v.", "k.A.", "x", or a bound on a percentage (">100%", "<-100.0%",
     * also with the escaped sign). It does not break the kind of its column, counts as no filled cell and has no value.
     */
    private const string MARKER_PATTERN = '/^(?:n\.\s?a\.|n\.\s?v\.|k\.\s?A\.|x|X|(?:[<>]|&[lg]t;)\s*[\-+−]?\s*\d+(?:[.,]\d+)?\s*%)$/Du';

    private AmountText $amounts;

    private function __construct(Conventions $conventions)
    {
        $this->amounts = new AmountText($conventions);
    }

    /**
     * @param list<TableRow> $rows
     *
     * @return list<ColumnKind> one per column of the first row
     */
    public static function of(array $rows, Conventions $conventions = new Conventions()): array
    {
        return (new self($conventions))->read($rows);
    }

    /**
     * @param list<TableRow> $rows
     *
     * @return list<ColumnKind>
     */
    private function read(array $rows): array
    {
        $columns = $rows === [] ? 0 : count($rows[0]->cells);
        $kinds = [];

        for ($column = 0; $column < $columns; $column++) {
            $kinds[] = $this->kindOf($this->filledCells($rows, $column), $column, $this->wordsBeside($rows, $column));
        }

        if ($columns >= self::MIN_COLUMNS_OF_A_REFERENCE_TABLE && in_array(ColumnKind::Amount, array_slice($kinds, 0, -1), true)
            && $this->hasNoLabelOver($rows, $columns - 1) && $this->areReferences($this->filledCells($rows, $columns - 1))) {
            $kinds = [...array_slice($kinds, 0, -1), ColumnKind::Reference];
        }

        return $kinds;
    }

    /**
     * @param list<string> $cells the filled cells of the body rows
     */
    private function kindOf(array $cells, int $column, bool $hasWordsBeside): ColumnKind
    {
        if ($column === 0 && $hasWordsBeside && $this->areAccountCodes($cells)) {
            return ColumnKind::Account;
        }

        $cells = array_values(array_filter($cells, static fn(string $text): bool => preg_match(self::MARKER_PATTERN, $text) !== 1));

        // The numbers of an explaining list and project codes are labels, no amounts.
        if (count($cells) < self::MIN_FILLED_CELLS
            || ($column === 0 && $hasWordsBeside && $this->areAll($cells, '/^\d+$/D'))
            || $this->areAll($cells, self::PROJECT_CODE_PATTERN)) {
            return ColumnKind::Text;
        }

        return match (true) {
            $this->areYears($cells) => ColumnKind::Year,
            $this->arePercentages($cells) => ColumnKind::Percent,
            $this->areAmounts($cells) => ColumnKind::Amount,
            default => ColumnKind::Text,
        };
    }

    /**
     * @param list<string> $cells
     */
    private function areAccountCodes(array $cells): bool
    {
        return $this->areAll($cells, self::ACCOUNT_CELL_PATTERN)
            && array_any($cells, static fn(string $text): bool => preg_match(LabelCode::WHOLE_PATTERN, $text) === 1);
    }

    /**
     * @param list<string> $cells
     */
    private function areAll(array $cells, string $pattern): bool
    {
        return $cells !== [] && array_all($cells, static fn(string $text): bool => preg_match($pattern, $text) === 1);
    }

    /**
     * The texts of the filled cells of the body rows in one column.
     *
     * @param list<TableRow> $rows
     *
     * @return list<string>
     */
    private function filledCells(array $rows, int $column): array
    {
        $cells = [];

        foreach ($rows as $row) {
            if (!$row->header && !$row->cells[$column]->isEmpty()) {
                $cells[] = trim($row->cells[$column]->text);
            }
        }

        return $cells;
    }

    /**
     * Whether the column beside the first holds words: every body cell of it is empty or has a letter.
     *
     * @param list<TableRow> $rows
     */
    private function wordsBeside(array $rows, int $column): bool
    {
        $hasCell = false;

        foreach ($rows as $row) {
            if ($row->header) {
                continue;
            }

            if (!isset($row->cells[$column + 1])) {
                return false;
            }

            $next = $row->cells[$column + 1];
            if (!$next->isEmpty() && preg_match('/\p{L}/u', $next->text) !== 1) {
                return false;
            }

            $hasCell = $hasCell || !$next->isEmpty();
        }

        return $hasCell;
    }

    /**
     * @param list<string> $cells
     */
    private function areYears(array $cells): bool
    {
        return array_filter($cells, static fn(string $text): bool => preg_match('/^\d{4}$/D', $text) !== 1 || (int) $text < self::MIN_YEAR || (int) $text > self::MAX_YEAR) === [];
    }

    /**
     * @param list<string> $cells
     */
    private function arePercentages(array $cells): bool
    {
        $amounts = array_filter($cells, fn(string $text): bool => preg_match(self::DASH_PATTERN, $text) !== 1);

        return count($amounts) >= self::MIN_FILLED_CELLS
            && array_filter($amounts, fn(string $text): bool => !$this->amounts->isAmount($text) || !str_ends_with(rtrim($text, ')'), '%')) === [];
    }

    /**
     * @param list<string> $cells
     */
    private function areAmounts(array $cells): bool
    {
        $amounts = array_filter($cells, fn(string $text): bool => preg_match(self::DASH_PATTERN, $text) !== 1);

        return $amounts !== [] && array_filter($amounts, fn(string $text): bool => !$this->amounts->isAmount($text)) === [];
    }

    /**
     * The column of references has no label of its own over it: its header cells are empty or one tab letter ("B"). A
     * last column of small whole numbers under "2030" holds amounts. Without a header row nothing is known.
     *
     * @param list<TableRow> $rows
     */
    private function hasNoLabelOver(array $rows, int $column): bool
    {
        $headers = array_filter($rows, static fn(TableRow $row): bool => $row->header);

        return $headers !== [] && array_all($headers, static fn(TableRow $row): bool => preg_match('/^\p{Lu}?$/u', trim($row->cells[$column]->text)) === 1);
    }

    /**
     * @param list<string> $cells
     */
    private function areReferences(array $cells): bool
    {
        return count($cells) >= self::MIN_FILLED_CELLS && array_filter($cells, static fn(string $text): bool => preg_match(self::REFERENCE_PATTERN, $text) !== 1) === [];
    }
}
