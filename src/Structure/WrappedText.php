<?php

declare(strict_types=1);

namespace PdfReader\Structure;

use PdfReader\Layout\LayoutLine;

/**
 * Tells wrapped text from rows where the cells of a drawn row hold the same number of lines at the same heights
 * (TextRowsOfADrawnRow). The lines are rows when they show one of two signs, else they are taken for wrapped text:
 *
 * - Breaks that no wrapping makes: wrapped text goes to the next line only where the next word finds no room beside the
 *   line. A break with room in some of the cells and not in the others is one between two rows, a break without room in any
 *   cell one inside wrapped text; the former have to be more. With room in every cell a break tells nothing, a paragraph
 *   may end there in all of them. The room is that of the longest line of the column; no cell is measured.
 * - Two columns or more with a single word in each of three lines or more (numbers, names), where the line lengths tell
 *   nothing. Two such lines are not enough: titles of narrow columns look so ("Stellenplan / 2027").
 *
 * @internal Helper of RowsOfTheText, not part of the public API.
 */
final class WrappedText
{
    private const int MIN_COLUMNS_OF_SINGLE_WORDS = 2;
    private const int MIN_LINES_OF_SINGLE_WORDS = 3;

    /**
     * @param array<int, non-empty-array<int, non-empty-list<LayoutLine>>> $linesByRow the lines of the cells of each drawn
     *                                                                                 row, by the columns of the cell
     *
     * @return array<int, float> the width of the longest line by the columns of the cells
     */
    public static function measureLongestLines(array $linesByRow): array
    {
        $longest = [];

        foreach ($linesByRow as $linesOfCells) {
            foreach ($linesOfCells as $column => $lines) {
                $widths = array_map(static fn(LayoutLine $line): float => $line->width(), $lines);
                $longest[$column] = max($longest[$column] ?? 0.0, ...$widths);
            }
        }

        return $longest;
    }

    /**
     * @param non-empty-array<int, non-empty-list<LayoutLine>> $linesOfCells with as many lines in every cell, by the columns of the cell
     * @param array<int, float>                                $longestLines see measureLongestLines()
     */
    public static function fills(array $linesOfCells, array $longestLines): bool
    {
        return !self::holdsColumnsOfSingleWords($linesOfCells) && !self::hasMoreBreaksBetweenRowsThanInsideText($linesOfCells, $longestLines);
    }

    /**
     * @param non-empty-array<int, non-empty-list<LayoutLine>> $linesOfCells
     */
    private static function holdsColumnsOfSingleWords(array $linesOfCells): bool
    {
        $isASingleWord = static fn(LayoutLine $line): bool => !str_contains($line->text, ' ');
        $columns = array_filter($linesOfCells, static fn(array $lines): bool => count($lines) >= self::MIN_LINES_OF_SINGLE_WORDS && array_all($lines, $isASingleWord));

        return count($columns) >= self::MIN_COLUMNS_OF_SINGLE_WORDS;
    }

    /**
     * @param non-empty-array<int, non-empty-list<LayoutLine>> $linesOfCells
     * @param array<int, float>                                $longestLines
     */
    private static function hasMoreBreaksBetweenRowsThanInsideText(array $linesOfCells, array $longestLines): bool
    {
        $breaksBetweenRows = 0;
        $breaksInsideText = 0;
        $lineCount = count($linesOfCells[array_key_first($linesOfCells)]);

        for ($index = 1; $index < $lineCount; ++$index) {
            $cellsWithRoom = array_filter(
                $linesOfCells,
                static fn(array $lines, int $column): bool => self::hasRoomForTheFirstWord($lines[$index - 1], $lines[$index], $longestLines[$column]),
                ARRAY_FILTER_USE_BOTH,
            );
            $breaksInsideText += $cellsWithRoom === [] ? 1 : 0;
            $breaksBetweenRows += $cellsWithRoom !== [] && count($cellsWithRoom) < count($linesOfCells) ? 1 : 0;
        }

        return $breaksBetweenRows > $breaksInsideText;
    }

    /**
     * Whether the first word of the lower line, with a space, would have stood beside the upper one. The width of the word is
     * its share of the characters of its line.
     */
    private static function hasRoomForTheFirstWord(LayoutLine $upper, LayoutLine $lower, float $longestLine): bool
    {
        $word = explode(' ', $lower->text)[0];
        $characterWidth = $lower->width() / max(1, mb_strlen($lower->text));

        return $upper->width() + (mb_strlen($word) + 1) * $characterWidth <= $longestLine;
    }
}
