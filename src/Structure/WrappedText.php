<?php

declare(strict_types=1);

namespace PdfReader\Structure;

use PdfReader\Layout\LayoutLine;

/**
 * Tells wrapped text from rows where the cells of a drawn row hold the same number of lines at the same heights
 * (TextRowsOfADrawnRow). The lines are rows when they show one of two signs, else they are taken for wrapped text:
 *
 * - Breaks that no wrapping makes: wrapped text goes to the next line only where the next word finds no room beside the
 *   line. A break with room in some of the cells and not in the others stands between two rows, one without room in any
 *   cell inside wrapped text; the former have to be more. With room in every cell a break tells nothing: two versions of a
 *   paragraph under the same titles stand side by side in a synopsis, and each title ends early, or each first line is
 *   indented, in both cells. The room is what the lines of the column leave free beside it (TextColumn); no cell is measured.
 * - A column with a single word in each of three lines or more (numbers, names), where the line lengths tell nothing. Two
 *   such lines are not enough: an amount with the former one in brackets below it looks so.
 *
 * @internal Helper of RowsOfTheText, not part of the public API.
 */
final class WrappedText
{
    private const int MIN_LINES_OF_SINGLE_WORDS = 3;

    /**
     * @param array<int, non-empty-array<int, non-empty-list<LayoutLine>>> $linesByRow the lines of the cells of each drawn
     *                                                                                 row, by the columns of the cell; with
     *                                                                                 the header, often the longest line
     *
     * @return array<int, TextColumn> by the columns of the cells
     */
    public static function measureColumns(array $linesByRow): array
    {
        $linesByColumn = [];

        foreach ($linesByRow as $linesOfCells) {
            foreach ($linesOfCells as $column => $lines) {
                $linesByColumn[$column] = [...$linesByColumn[$column] ?? [], ...$lines];
            }
        }

        return array_map(TextColumn::of(...), $linesByColumn);
    }

    /**
     * @param non-empty-array<int, non-empty-list<LayoutLine>> $linesOfCells with as many lines in every cell, by the columns of the cell
     * @param array<int, TextColumn>                           $columns      see measureColumns()
     */
    public static function isWrapped(array $linesOfCells, array $columns): bool
    {
        return !self::hasAColumnOfSingleWords($linesOfCells) && !self::hasMoreBreaksBetweenRowsThanInsideText($linesOfCells, $columns);
    }

    /**
     * @param non-empty-array<int, non-empty-list<LayoutLine>> $linesOfCells
     */
    private static function hasAColumnOfSingleWords(array $linesOfCells): bool
    {
        $isASingleWord = static fn(LayoutLine $line): bool => !str_contains($line->text, ' ');

        return array_any($linesOfCells, static fn(array $lines): bool => count($lines) >= self::MIN_LINES_OF_SINGLE_WORDS && array_all($lines, $isASingleWord));
    }

    /**
     * @param non-empty-array<int, non-empty-list<LayoutLine>> $linesOfCells
     * @param array<int, TextColumn>                           $columns
     */
    private static function hasMoreBreaksBetweenRowsThanInsideText(array $linesOfCells, array $columns): bool
    {
        $breaksBetweenRows = 0;
        $breaksInsideText = 0;
        $lineCount = count($linesOfCells[array_key_first($linesOfCells)]);

        for ($index = 1; $index < $lineCount; ++$index) {
            $cellsWithRoom = array_filter(
                $linesOfCells,
                static fn(array $lines, int $column): bool => $columns[$column]->hasRoomBeside($lines[$index - 1], self::measureFirstWord($lines[$index])),
                ARRAY_FILTER_USE_BOTH,
            );
            $breaksInsideText += $cellsWithRoom === [] ? 1 : 0;
            $breaksBetweenRows += $cellsWithRoom !== [] && count($cellsWithRoom) < count($linesOfCells) ? 1 : 0;
        }

        return $breaksBetweenRows > $breaksInsideText;
    }

    /**
     * The width of the word with a space: its share of the characters of its line.
     */
    private static function measureFirstWord(LayoutLine $line): float
    {
        $word = explode(' ', $line->text)[0];

        return (mb_strlen($word) + 1) * $line->width() / max(1, mb_strlen($line->text));
    }
}
