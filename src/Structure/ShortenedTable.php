<?php

declare(strict_types=1);

namespace PdfReader\Structure;

use PdfReader\Document\CellAlignment;
use PdfReader\Document\TableCell;
use PdfReader\Document\TableRow;

/**
 * The table above a line that does not fit its columns. A candidate that TableBuilder refuses as a whole, such as a
 * table whose total is set differently, is shortened row by row from its end, each row with its continuation lines,
 * until the builder accepts it.
 *
 * A shortened table is accepted only when nothing speaks for a piece cut out of something else: it has a column of
 * amounts beside its first column, no row of figures heads it, it holds no running text, and the first line it leaves
 * out does not go on with a cell of its last line.
 *
 * @internal Helper of TableDetector, not part of the public API.
 */
final readonly class ShortenedTable
{
    private const int MIN_LINES = 3;
    /** Characters; a longer cell with a sentence end is a sentence. The longest group title measured has 59. */
    private const int MAX_LENGTH_OF_A_SENTENCE_FREE_CELL = 70;
    /** A cell of fewer words that goes on below is a short entry repeated in its column, not a line of running text. */
    private const int MIN_WORDS_OF_RUNNING_TEXT = 3;

    public function __construct(private TableBuilder $builder) {}

    /**
     * The longest table at the start of a refused candidate, null when there is none.
     *
     * @param non-empty-list<TableLine> $lines
     *
     * @return ?array{non-empty-list<TableLine>, non-empty-list<TableRow>} the lines of the table and its rows
     */
    public function of(array $lines): ?array
    {
        for ($length = count($lines) - 1; $length >= self::MIN_LINES; --$length) {
            $kept = array_slice($lines, 0, $length);
            $firstLeftOut = $lines[$length];

            if ($firstLeftOut->isContinuation || !$this->endsWithATabularRow($kept) || $this->goesOnBelow($kept[$length - 1], $firstLeftOut)) {
                continue;
            }

            $rows = $this->builder->build($kept);

            if ($rows !== null && $this->isATableOfItsOwn($rows)) {
                return [$kept, $rows];
            }
        }

        return null;
    }

    /**
     * @param non-empty-list<TableLine> $lines
     */
    private function endsWithATabularRow(array $lines): bool
    {
        for ($index = count($lines) - 1; $lines[$index]->isContinuation && $index > 0; --$index);

        return $lines[$index]->isTabularRow();
    }

    /**
     * Whether a line without values goes on with a cell above: with the rest of a hyphenated word, or at the left edge
     * of a cell that wraps (TableLine::wrapsOnto).
     */
    private function goesOnBelow(TableLine $last, TableLine $below): bool
    {
        foreach ($below->segments as $segment) {
            if ($this->builder->isValue($segment->text)) {
                return false;
            }
        }

        foreach ($last->segments as $above) {
            foreach ($below->segments as $segment) {
                if (TableLine::goesOnWithTheHyphenatedWordOf($above, $segment)
                    || (abs($above->left - $segment->left) <= TableBuilder::ANCHOR_TOLERANCE && TableLine::wrapsOnto($above->text, $segment->text))) {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * @param non-empty-list<TableRow> $rows
     */
    private function isATableOfItsOwn(array $rows): bool
    {
        return $this->hasAmountsBesideTheFirstColumn($rows[0])
            && !$this->isHeadedByFigures($rows[0])
            && !$this->holdsRunningText($rows);
    }

    private function hasAmountsBesideTheFirstColumn(TableRow $row): bool
    {
        return array_any(array_slice($row->cells, 1), static fn(TableCell $cell): bool => $cell->alignment === CellAlignment::Right);
    }

    /**
     * A bold row of figures without the header line above it, such as a subtotal that starts the rest of a table.
     */
    private function isHeadedByFigures(TableRow $first): bool
    {
        return $first->header && array_any($first->cells, fn(TableCell $cell): bool => $this->builder->isValue($cell->text));
    }

    /**
     * Sentences beside figures, or text that runs from row to row in a column other than the first: the explanations
     * below a table, or the text beside a chart whose axis looks like a column of amounts.
     *
     * @param non-empty-list<TableRow> $rows
     */
    private function holdsRunningText(array $rows): bool
    {
        foreach ($rows as $index => $row) {
            foreach ($row->cells as $column => $cell) {
                if (mb_strlen($cell->text) > self::MAX_LENGTH_OF_A_SENTENCE_FREE_CELL && SentenceEnd::isAt($cell->text)) {
                    return true;
                }

                $below = $column > 0 ? ($rows[$index + 1]->cells[$column]->text ?? '') : '';

                if ($below !== '' && preg_match_all('/\p{L}{2,}/u', $cell->text) >= self::MIN_WORDS_OF_RUNNING_TEXT && TableLine::wrapsOnto($cell->text, $below)) {
                    return true;
                }
            }
        }

        return false;
    }
}
