<?php

declare(strict_types=1);

namespace PdfReader\Structure;

use PdfReader\Document\TableCell;

/**
 * Whether the first row of a table of text cells holds the titles of its columns: every filled cell is short (at most 80
 * characters, no line break inside the cell), has no sentence end and is bold; above a row whose cells are all bullet lists
 * it need not be bold.
 *
 * @internal Helper of the structure stages, not part of the public API.
 */
final class TextCellHeaderRow
{
    private const int MAX_HEADER_CELL_LENGTH_IN_CHARACTERS = 80;

    /**
     * @param non-empty-list<TableCell> $cells   of the row
     * @param list<TableCell>           $nextRow the cells below them
     */
    public static function isHeaderRow(array $cells, array $nextRow): bool
    {
        $filled = array_filter($cells, static fn(TableCell $cell): bool => !$cell->isEmpty());
        $standsOverLists = $nextRow !== [] && array_all($nextRow, static fn(TableCell $cell): bool => str_starts_with($cell->text, ListMarker::BULLET . ' '));

        foreach ($filled as $cell) {
            if ((!$cell->bold && !$standsOverLists) || mb_strlen($cell->text) > self::MAX_HEADER_CELL_LENGTH_IN_CHARACTERS || str_contains($cell->text, "\n") || SentenceEnd::isAt($cell->text)) {
                return false;
            }
        }

        return $filled !== [];
    }
}
