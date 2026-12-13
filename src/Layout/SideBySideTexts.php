<?php

declare(strict_types=1);

namespace PdfReader\Layout;

/**
 * Reads the rows of a region that the column analysis leaves unclear.
 *
 * The columns of the region are what gutters through all its rows separate (no text reaches across one). When a
 * sentence goes on from line to line in at least two of them, they hold texts side by side, and reading line by line
 * would weave these into each other: each column is read on its own. In a grid (every paragraph break of a column is a
 * break of the whole region, and at least two of the rows so formed hold a cell of several lines) the columns are read
 * cell by cell: between two breaks one column after the other, so that a question keeps its answers. Every other region
 * keeps its rows (a table of labels and values).
 *
 * @internal Helper of the layout reader, not part of the public API.
 */
final class SideBySideTexts
{
    /**
     * As wide as the gutter that makes a band of rows a candidate for columns. A word space is 4 to 5 pixels (zoom 1.5);
     * the narrowest gutter of the corpus that separates two texts is 12 (21.1729.02, page 13).
     */
    private const float MIN_GUTTER_WIDTH_IN_PIXELS = 12.0;

    /** One column with wrapped lines is a label column beside values; only two of them weave when read line by line. */
    private const int MIN_COLUMNS_WITH_A_WRAPPED_SENTENCE = 2;

    /**
     * White between two lines that is this much larger than between the lines of one column as a rule ends a paragraph
     * or a cell. Measured in pixels (zoom 1.5): the check list of 21.1729.02 page 13 leaves 4 between the lines of one cell
     * and 6 or more between its rows, the goals table of 26.1326.01 page 28 leaves 1 to 2 and 4 to 5.
     */
    private const float MIN_EXTRA_WHITE_OF_A_BREAK_IN_PIXELS = 2.0;

    /**
     * One row of wrapped cells can be chance: the captions below a row of pictures (number, short name and text below
     * each, bl-afp-2027-2030 page 3) are columns, not a grid of rows.
     */
    private const int MIN_ROWS_WITH_A_WRAPPED_CELL_IN_A_GRID = 2;

    /** A line that starts with a small letter goes on a sentence of the line above it, unless that one has ended. */
    private const string CONTINUATION_PATTERN = '/^\p{Ll}/u';
    private const string SENTENCE_END_PATTERN = '/[.:;!?]$/';

    /** A line that ends with a hyphen right after a letter breaks a word ("150’000.-" and a dash on its own do not). */
    private const string BROKEN_WORD_PATTERN = '/\p{L}-\s*$/u';

    /** A line that starts no more than this left of the piece above it lies below that piece. */
    private const float SAME_START_TOLERANCE_IN_PIXELS = 4.0;

    /**
     * @param list<non-empty-list<TextFragment>> $rows from top to bottom, each row from left to right
     *
     * @return list<non-empty-list<TextFragment>> the rows in reading order
     */
    public static function order(array $rows): array
    {
        $columnLefts = self::findColumnLefts($rows);
        $rowsOfColumns = self::cutAt($rows, $columnLefts);
        $wrappedColumns = count(array_filter($rowsOfColumns, self::holdsASentenceThatGoesOn(...)));

        if ($wrappedColumns < self::MIN_COLUMNS_WITH_A_WRAPPED_SENTENCE) {
            return $rows;
        }

        $minimumBreak = self::findLineSpacing($rowsOfColumns) + self::MIN_EXTRA_WHITE_OF_A_BREAK_IN_PIXELS;
        $breaks = self::findWhiteStripes(array_merge(...$rows), $minimumBreak);

        $rowsOfTheGrid = self::cutAtBreaks($rows, $breaks);
        $wrappedRows = count(array_filter($rowsOfTheGrid, static fn(array $block): bool => self::holdsACellOfSeveralLines($block, $columnLefts)));

        if ($wrappedRows < self::MIN_ROWS_WITH_A_WRAPPED_CELL_IN_A_GRID || !self::breaksTogether($rowsOfColumns, $breaks, $minimumBreak)) {
            return array_merge(...$rowsOfColumns);
        }

        $ordered = [];

        foreach ($rowsOfTheGrid as $block) {
            array_push($ordered, ...self::readRowOfAGrid($block, $columnLefts));
        }

        return $ordered;
    }

    /**
     * A row of one line cells stays one line; a row with a cell of several lines is read cell by cell.
     *
     * @param list<non-empty-list<TextFragment>> $row         the lines of one row of the grid
     * @param list<float>                        $columnLefts
     *
     * @return list<non-empty-list<TextFragment>>
     */
    private static function readRowOfAGrid(array $row, array $columnLefts): array
    {
        return self::holdsACellOfSeveralLines($row, $columnLefts) ? array_merge(...self::cutAt($row, $columnLefts)) : $row;
    }

    /**
     * @param list<non-empty-list<TextFragment>> $row
     * @param list<float>                        $columnLefts
     */
    private static function holdsACellOfSeveralLines(array $row, array $columnLefts): bool
    {
        return array_any(self::cutAt($row, $columnLefts), static fn(array $cell): bool => count($cell) > 1);
    }

    /**
     * @param list<non-empty-list<TextFragment>> $rows
     *
     * @return list<float> the left edge of every column between gutters, from left to right
     */
    private static function findColumnLefts(array $rows): array
    {
        $fragments = $rows === [] ? [] : array_merge(...$rows);
        usort($fragments, static fn(TextFragment $a, TextFragment $b): int => $a->left <=> $b->left);
        $lefts = [];
        $reach = -INF;

        foreach ($fragments as $fragment) {
            if ($fragment->left - $reach >= self::MIN_GUTTER_WIDTH_IN_PIXELS) {
                $lefts[] = $fragment->left;
            }

            $reach = max($reach, $fragment->right);
        }

        return $lefts;
    }

    /**
     * @param list<non-empty-list<TextFragment>> $rows
     * @param list<float>                        $columnLefts
     *
     * @return list<list<non-empty-list<TextFragment>>> per column its pieces of the rows
     */
    private static function cutAt(array $rows, array $columnLefts): array
    {
        $rowsOfColumns = array_fill(0, count($columnLefts), []);

        foreach ($rows as $row) {
            $pieces = [];

            foreach ($row as $fragment) {
                $column = count(array_filter($columnLefts, static fn(float $left): bool => $left <= $fragment->left)) - 1;
                $pieces[$column][] = $fragment;
            }

            foreach ($pieces as $column => $piece) {
                $rowsOfColumns[$column][] = $piece;
            }
        }

        return $rowsOfColumns;
    }

    /**
     * Whether a sentence goes on from one line to the next, below a piece of the line above (also indented below it, as
     * under a list item): that piece ends inside a word (a hyphen after a letter, also before a capital: "Basel-" /
     * "Stadt"), or the next line starts with a small letter and that piece has not ended its sentence.
     *
     * @param list<non-empty-list<TextFragment>> $lines of one column
     */
    private static function holdsASentenceThatGoesOn(array $lines): bool
    {
        for ($index = 1; $index < count($lines); ++$index) {
            foreach ($lines[$index] as $fragment) {
                if (array_any($lines[$index - 1], static fn(TextFragment $above): bool => self::liesBelow($fragment, $above) && self::goesOn($above->text, $fragment->text))) {
                    return true;
                }
            }
        }

        return false;
    }

    private static function liesBelow(TextFragment $fragment, TextFragment $above): bool
    {
        return $above->left <= $fragment->left + self::SAME_START_TOLERANCE_IN_PIXELS && $above->right >= $fragment->left;
    }

    private static function goesOn(string $line, string $nextLine): bool
    {
        return preg_match(self::BROKEN_WORD_PATTERN, $line) === 1
            || (preg_match(self::CONTINUATION_PATTERN, $nextLine) === 1 && preg_match(self::SENTENCE_END_PATTERN, $line) !== 1);
    }

    /**
     * The heights of the page that no text of the fragments covers, at least as high as a break.
     *
     * @param list<TextFragment> $fragments
     *
     * @return list<array{top: float, bottom: float}> from top to bottom
     */
    private static function findWhiteStripes(array $fragments, float $minimumHeight): array
    {
        usort($fragments, static fn(TextFragment $a, TextFragment $b): int => $a->top <=> $b->top);
        $stripes = [];
        $reach = INF;

        foreach ($fragments as $fragment) {
            if ($fragment->top - $reach >= $minimumHeight) {
                $stripes[] = ['top' => $reach, 'bottom' => $fragment->top];
            }

            $reach = $reach === INF ? $fragment->top + $fragment->height : max($reach, $fragment->top + $fragment->height);
        }

        return $stripes;
    }

    /**
     * Whether no column has a break where the text of another column runs on.
     *
     * @param list<list<non-empty-list<TextFragment>>> $rowsOfColumns
     * @param list<array{top: float, bottom: float}>    $breaks        of the whole region
     */
    private static function breaksTogether(array $rowsOfColumns, array $breaks, float $minimumBreak): bool
    {
        foreach ($rowsOfColumns as $lines) {
            foreach (self::findWhiteStripes(array_merge(...$lines), $minimumBreak) as $columnBreak) {
                $isShared = array_any($breaks, static fn(array $break): bool => $break['top'] < $columnBreak['bottom'] && $break['bottom'] > $columnBreak['top']);

                if (!$isShared) {
                    return false;
                }
            }
        }

        return true;
    }

    /**
     * @param list<non-empty-list<TextFragment>>      $rows
     * @param list<array{top: float, bottom: float}> $breaks
     *
     * @return list<list<non-empty-list<TextFragment>>> the rows between two breaks
     */
    private static function cutAtBreaks(array $rows, array $breaks): array
    {
        $blocks = [];

        foreach ($rows as $row) {
            $top = min(array_map(static fn(TextFragment $fragment): float => $fragment->top, $row));
            $block = count(array_filter($breaks, static fn(array $break): bool => $break['bottom'] <= $top));
            $blocks[$block][] = $row;
        }

        return array_values($blocks);
    }

    /**
     * The white between the lines of a paragraph: that of the densest column (the smallest median of the white between a
     * line and the next one of a column). A column of single values has only the white between its rows.
     *
     * @param list<list<non-empty-list<TextFragment>>> $rowsOfColumns
     */
    private static function findLineSpacing(array $rowsOfColumns): float
    {
        $medians = [];

        foreach ($rowsOfColumns as $lines) {
            $spacings = [];

            for ($index = 1; $index < count($lines); ++$index) {
                $spacings[] = min(array_map(static fn(TextFragment $fragment): float => $fragment->top, $lines[$index]))
                    - max(array_map(static fn(TextFragment $fragment): float => $fragment->top + $fragment->height, $lines[$index - 1]));
            }

            if ($spacings !== []) {
                sort($spacings);
                $medians[] = $spacings[intdiv(count($spacings), 2)];
            }
        }

        return $medians === [] ? 0.0 : max(0.0, min($medians));
    }
}
