<?php

declare(strict_types=1);

namespace PdfReader\Structure;

use PdfReader\Document\TableRow;
use PdfReader\Layout\NumericShare;
use PdfReader\Profile\Conventions;

/**
 * The column whose cells name their rows, decided for the whole table: the first, or the second when the first holds
 * only codes (account numbers, indicator codes). A table of texts (a synopsis, parallel texts in two languages, a box of
 * challenges and measures) has none: one cell of running text in the label column shows that the column holds text and
 * no labels, unless the table is a table of amounts. Moved from the HtmlRenderer, which now reads the result from the
 * model.
 *
 * @internal Helper of the structure stages, not part of the public API.
 */
final class RowHeaderColumn
{
    /** A longer text in the first column that ends a sentence is running text, not the label of its row. */
    private const MAX_ROW_LABEL_SENTENCE_LENGTH_IN_CHARACTERS = 80;

    /**
     * A longer text in the first column is running text even without a sentence end (cut by a page break, or a list
     * without punctuation). The longest label of an amount table in the corpora has 119 characters.
     */
    private const MAX_ROW_LABEL_LENGTH_IN_CHARACTERS = 130;

    /** A full-time equivalent ("+3.0 FTE") is a unit of the amounts in a table of positions, besides the currencies. */
    private const FULL_TIME_EQUIVALENT_UNIT = 'FTE';

    /** A line of a cell as a list item: the bullet in front, then the text. */
    private const LEADING_BULLET_PATTERN = '/^\s*' . ListMarker::BULLET . '\s*/u';

    /** An amount with a second one behind it in parentheses: "18'000 CHF (-0.15 FTE)". */
    private const AMOUNT_WITH_PARENTHESES_PATTERN = '/^([^()]+?)\s*\(([^()]+)\)$/u';

    /** A line that stands for no amount in a cell of several amounts. */
    private const DASH_LINE_PATTERN = '/^[\-–—]$/u';

    /**
     * @param list<TableRow> $rows
     * @param Conventions    $conventions the profile's (its currency words decide what an amount is)
     *
     * @return ?int null for a table of running text
     */
    public static function of(array $rows, Conventions $conventions = new Conventions()): ?int
    {
        $labelColumn = self::labelColumn($rows);

        return self::isTableOfAmounts($rows, $conventions) || !self::hasRunningTextInColumn($rows, $labelColumn) ? $labelColumn : null;
    }

    /**
     * The first column of a table of amounts labels the amounts, whatever else stands in it (a paragraph that the table
     * reading took in as a row). A table of amounts: at least 40 % of the filled cells right of the first column, below
     * the header row, are amounts, see isCellOfAmounts().
     *
     * @param list<TableRow> $rows
     */
    private static function isTableOfAmounts(array $rows, Conventions $conventions): bool
    {
        $filledCells = 0;
        $numberCells = 0;

        foreach ($rows as $row) {
            foreach ($row->header ? [] : array_slice($row->cells, 1) as $cell) {
                if (!$cell->isEmpty()) {
                    ++$filledCells;
                    $numberCells += self::isCellOfAmounts($cell->text, $conventions) ? 1 : 0;
                }
            }
        }

        return $filledCells > 0 && $numberCells / $filledCells >= NumericShare::MIN_SHARE_OF_A_TABLE_OF_AMOUNTS;
    }

    /**
     * The column that labels the rows: the first, or the second when the first holds only account numbers ("30" before
     * "Personalaufwand", empty for a total) and at least one of them, and the second holds words.
     *
     * @param list<TableRow> $rows
     */
    private static function labelColumn(array $rows): int
    {
        $numbers = 0;

        foreach ($rows as $row) {
            if ($row->header) {
                continue;
            }

            if (count($row->cells) < 2) {
                return 0;
            }

            $text = $row->cells[0]->text;

            if (($text !== '' && preg_match(LabelCode::WHOLE_PATTERN, $text) !== 1) || preg_match('/\p{L}/u', $row->cells[1]->text) !== 1 && !$row->cells[1]->isEmpty()) {
                return 0;
            }

            $numbers += $text === '' ? 0 : 1;
        }

        return $numbers > 0 ? 1 : 0;
    }

    /**
     * A number without letters, or one amount per line: with a currency word, "Mio." or FTE, as a list item and with a
     * second amount in parentheses or not; a dash may stand on a line of its own. A line with any other word makes the
     * cell text ("Total 6.0 Mio. CHF"). Only the row headers are decided by this, the readers have their own measure.
     */
    private static function isCellOfAmounts(string $text, Conventions $conventions): bool
    {
        if (AmountText::isNumberWithoutLetters($text)) {
            return true;
        }

        $amounts = new AmountText(new Conventions(
            thousandsSeparators: $conventions->thousandsSeparators,
            currencyWords: [...$conventions->currencyWords, self::FULL_TIME_EQUIVALENT_UNIT],
            currencyPrefixWords: $conventions->currencyPrefixWords,
            millionWord: $conventions->millionWord,
        ));
        $hasAmount = false;

        foreach (explode("\n", $text) as $line) {
            $line = trim((string) preg_replace(self::LEADING_BULLET_PATTERN, '', $line));

            if (preg_match(self::DASH_LINE_PATTERN, $line) === 1) {
                continue;
            }

            $parts = preg_match(self::AMOUNT_WITH_PARENTHESES_PATTERN, $line, $matches) === 1 ? [$matches[1], $matches[2]] : [$line];

            if (array_filter($parts, static fn(string $part): bool => !$amounts->isAmount($part)) !== []) {
                return false;
            }

            $hasAmount = true;
        }

        return $hasAmount;
    }

    /**
     * A row header must be a label. One cell of running text in the label column (header rows apart) shows that the
     * column holds text and no labels: a cell that begins as a list item, a sentence longer than 80 characters or any
     * text longer than 130 characters. A line break alone is no sign of it: a label can carry a short list below it. It is
     * decided for the whole table, so that a column does not mix both.
     *
     * @param list<TableRow> $rows
     */
    private static function hasRunningTextInColumn(array $rows, int $column): bool
    {
        foreach ($rows as $row) {
            if (!$row->header && self::isRunningText($row->cells[$column]->text)) {
                return true;
            }
        }

        return false;
    }

    private static function isRunningText(string $text): bool
    {
        $length = mb_strlen($text);

        return str_starts_with($text, ListMarker::BULLET)
            || $length > self::MAX_ROW_LABEL_LENGTH_IN_CHARACTERS
            || ($length > self::MAX_ROW_LABEL_SENTENCE_LENGTH_IN_CHARACTERS && SentenceEnd::isAt($text));
    }
}
