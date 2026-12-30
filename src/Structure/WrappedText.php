<?php

declare(strict_types=1);

namespace PdfReader\Structure;

use PdfReader\Layout\LayoutLine;

/**
 * Tells wrapped text from rows where the cells of a drawn row hold the same number of lines at the same heights
 * (TextRowsOfADrawnRow). The lines are rows when they show one of three signs, else they are taken for wrapped text:
 *
 * - Breaks that no wrapping makes: wrapped text goes to the next line only where the next word finds no room beside the
 *   line. A break with room in some of the cells and not in the others stands between two rows, one without room in any
 *   cell inside wrapped text; the former have to be more. With room in every cell a break tells nothing: two versions of a
 *   paragraph under the same titles stand side by side in a synopsis, and each title ends early, or each first line is
 *   indented, in both cells. The room is what the lines of the column leave free beside it (TextColumn); no cell is measured.
 * - A column with a single word in each of three lines or more (numbers, names), where the line lengths tell nothing. Two
 *   such lines are not enough: an amount with the former one in brackets below it looks so.
 * - Two cells or more with nothing but numbers in every line, none in brackets: an amount and its share ("11'992'568 50.6")
 *   are two words, and no amount is wrapped (410694, page 75). A range is: "01.01.2026 –" with the last day below it.
 *
 * @internal Helper of RowsOfTheText, not part of the public API.
 */
final class WrappedText
{
    private const int MIN_LINES_OF_SINGLE_WORDS = 3;

    private const int MIN_CELLS_OF_NUMBERS = 2;

    /**
     * Digits with their signs, or dashes for no amount. No letter, and no bracket, which marks a former amount. A sign alone is
     * none: the "×" of "32 × 32" can be a line of its own (arxiv-resnet, page 7).
     */
    private const string LINE_OF_NUMBERS_PATTERN = '/^(?:[^\p{L}(]*\d[^\p{L}(]*|[-–—\s]+)$/u';

    /** "01.01.2026 –" or "2027–": the range goes on in the next line. Neither "100.–" nor "1'234.50-", whose minus stands behind. */
    private const string BEGUN_RANGE_PATTERN = '/\d(?:\s+[-–—]|[–—])$/u';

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
        return !self::hasAColumnOfSingleWords($linesOfCells) && !self::hasSeveralCellsOfNumbers($linesOfCells) && !self::hasMoreBreaksBetweenRowsThanInsideText($linesOfCells, $columns);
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
     * Whether two cells or more hold several lines of numbers only.
     *
     * @param array<int, non-empty-list<LayoutLine>> $linesOfCells
     */
    public static function hasSeveralCellsOfNumbers(array $linesOfCells): bool
    {
        return count(array_filter($linesOfCells, self::holdsSeveralLinesOfNumbers(...))) >= self::MIN_CELLS_OF_NUMBERS;
    }

    /**
     * @param non-empty-list<LayoutLine> $lines of a cell
     */
    public static function holdsSeveralLinesOfNumbers(array $lines): bool
    {
        $isARangeOverTwoLines = array_any(array_slice($lines, 0, -1), static fn(LayoutLine $line): bool => preg_match(self::BEGUN_RANGE_PATTERN, $line->text) === 1);

        return count($lines) > 1
            && !$isARangeOverTwoLines
            && array_all($lines, static fn(LayoutLine $line): bool => preg_match(self::LINE_OF_NUMBERS_PATTERN, $line->text) === 1)
            && array_any($lines, static fn(LayoutLine $line): bool => AmountText::isNumberWithoutLetters($line->text));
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
    public static function measureFirstWord(LayoutLine $line): float
    {
        $word = explode(' ', $line->text)[0];

        return (mb_strlen($word) + 1) * $line->width() / max(1, mb_strlen($line->text));
    }
}
