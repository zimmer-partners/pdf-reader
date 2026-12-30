<?php

declare(strict_types=1);

namespace PdfReader\Structure;

use PdfReader\Document\TableCell;

/**
 * Joins the last row of a table with the rest of it that a page break moved into a box at the top of the next page. It
 * only joins where a cell plainly goes on: a word is hyphenated at its end, or it has no sentence end and the rest
 * starts with a small letter. A comma at its end is a weaker sign (the column titles of a new table would follow it,
 * too): it counts only where the rest has text in this one column. So a new row or a new table that starts at the top of
 * a page stays one.
 *
 * @internal Helper of the structure stages, not part of the public API.
 */
final class TextCellContinuation
{
    private const string HYPHENATED_END_PATTERN = '/\p{L}-$/u';
    private const string SMALL_LETTER_PATTERN = '/^\p{Ll}/u';

    public function __construct(private readonly LineJoiner $lineJoiner) {}

    /**
     * @param non-empty-list<TableCell>                 $lastRow of the table
     * @param non-empty-list<non-empty-list<TableCell>> $rest    the rows that the box was cut into
     *
     * @return non-empty-list<TableCell>|null the joined row; null when no cell goes on or the columns differ
     */
    public function join(array $lastRow, array $rest): ?array
    {
        $restCells = $this->joinRows($rest);

        $isTextInOneColumn = count(array_filter($restCells, static fn(TableCell $cell): bool => !$cell->isEmpty())) === 1;

        if (count($restCells) !== count($lastRow)
            || !array_any($restCells, static fn(TableCell $cell, int $column): bool => self::goesOn($lastRow[$column]->text, $cell->text, $isTextInOneColumn))) {
            return null;
        }

        return array_map($this->joinCells(...), $lastRow, $restCells);
    }

    /**
     * The box is one row without a drawn rule in it: what the gaps cut apart are paragraphs of its cells.
     *
     * @param non-empty-list<non-empty-list<TableCell>> $rows
     *
     * @return non-empty-list<TableCell>
     */
    private function joinRows(array $rows): array
    {
        $cells = $rows[0];

        foreach (array_slice($rows, 1) as $row) {
            $cells = array_map($this->joinCells(...), $cells, $row);
        }

        return $cells;
    }

    /**
     * @param string $above             the text of a cell at the foot of a page, or its last line
     * @param string $below             that of the cell of the same column at the top of the next page, or its first line
     * @param bool   $isTextInOneColumn whether the rest has text in this column only
     */
    public static function goesOn(string $above, string $below, bool $isTextInOneColumn): bool
    {
        if ($above === '' || $below === '') {
            return false;
        }

        return preg_match(self::HYPHENATED_END_PATTERN, $above) === 1
            || ($isTextInOneColumn && str_ends_with($above, ','))
            || (!SentenceEnd::isAt($above) && preg_match(self::SMALL_LETTER_PATTERN, $below) === 1 && ListMarker::parse($below) === null);
    }

    private function joinCells(TableCell $above, TableCell $below): TableCell
    {
        if ($below->isEmpty()) {
            return $above;
        }

        if ($above->isEmpty()) {
            return $below;
        }

        $startsParagraph = ListMarker::parse($below->text)?->style === 'bullet'
            || (SentenceEnd::isAt($above->text) && preg_match(self::SMALL_LETTER_PATTERN, $below->text) !== 1);
        $text = $startsParagraph ? $above->text . "\n" . $below->text : $this->lineJoiner->join($above->text, $below->text);

        return new TableCell($text, $above->alignment, $above->bold && $below->bold, $above->italic && $below->italic, $above->indent);
    }
}
