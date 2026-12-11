<?php

declare(strict_types=1);

namespace PdfReader\Layout;

/**
 * Measures one row of fragments (the fragments of one visible line, as {@see FragmentRows} delivers them).
 *
 * @internal Helper of the text frame analysis, not part of the public API.
 */
final class RowMeasure
{
    /** A row that repeats on other pages is running text only with at least this many letters. */
    private const MIN_LETTERS_OF_RUNNING_TEXT = 6;

    /**
     * What is left of a page form once its digits are replaced by 0 and its case is ignored: "0", "seite 0", "seite 0/0",
     * "0 von 0", "- 0 -".
     */
    private const PAGE_FORM_PATTERN = '/^(?:\p{L}+\.?\s*)?[-–]?\s*0(?:\s*(?:\/|von|of)\s*0)?\s*[-–]?$/u';

    /**
     * The text with every group of digits read as 0 and the case ignored: the text of a line that stands on every page with another
     * number ("Seite 3", "Seite 4" are "seite 0"). The one key that `RunningRows`, `RepeatedRowPositions` and the page form share.
     */
    public static function keyOfText(string $text): string
    {
        return (string) preg_replace('/\d+/u', '0', mb_strtolower($text));
    }

    /**
     * @param non-empty-list<TextFragment> $row
     */
    public static function topOf(array $row): float
    {
        return min(array_map(static fn(TextFragment $fragment): float => $fragment->top, $row));
    }

    /**
     * @param non-empty-list<TextFragment> $row
     */
    public static function bottomOf(array $row): float
    {
        return max(array_map(static fn(TextFragment $fragment): float => $fragment->top + $fragment->height, $row));
    }

    /**
     * @param non-empty-list<TextFragment> $row
     */
    public static function leftOf(array $row): float
    {
        return min(array_map(static fn(TextFragment $fragment): float => $fragment->left, $row));
    }

    /**
     * @param non-empty-list<TextFragment> $row
     */
    public static function rightOf(array $row): float
    {
        return max(array_map(static fn(TextFragment $fragment): float => $fragment->right, $row));
    }

    /**
     * @param non-empty-list<TextFragment> $row
     */
    public static function textOf(array $row): string
    {
        return trim(implode('', array_map(static fn(TextFragment $fragment): string => $fragment->text, $row)));
    }

    /**
     * @param non-empty-list<TextFragment> $row
     */
    public static function largestFontSizeOf(array $row): float
    {
        return max(array_map(static fn(TextFragment $fragment): float => $fragment->fontSize, $row));
    }

    /**
     * A row is a body row when at least half of its characters are set in the body text style (a footnote number or a bold
     * lead-in does not make a body line something else).
     *
     * @param non-empty-list<TextFragment> $row
     */
    public static function isMostlySetIn(array $row, BodyTextStyle $style): bool
    {
        $styledCharacters = 0;
        $allCharacters = 0;

        foreach ($row as $fragment) {
            $length = mb_strlen(trim($fragment->text));
            $allCharacters += $length;
            $styledCharacters += $style->matches($fragment) ? $length : 0;
        }

        return $allCharacters > 0 && $styledCharacters * 2 >= $allCharacters;
    }

    /**
     * Whether two fragments of the row stand further apart than the given distance: the row is made of columns (a table row).
     *
     * @param non-empty-list<TextFragment> $row from left to right
     */
    public static function hasGapWiderThan(array $row, float $gapInPixels): bool
    {
        for ($index = 1; $index < count($row); ++$index) {
            if ($row[$index]->left - $row[$index - 1]->right > $gapInPixels) {
                return true;
            }
        }

        return false;
    }

    /**
     * Whether the row is a page form: a bare page number or "Seite 7/8", "7 von 8", "- 7 -".
     *
     * @param non-empty-list<TextFragment> $row
     */
    public static function isPageForm(array $row): bool
    {
        $textWithoutDigits = self::keyOfText(self::textOf($row));

        return preg_match(self::PAGE_FORM_PATTERN, $textWithoutDigits) === 1;
    }

    /**
     * Whether the row has enough letters for running text: a reference such as "SG 780.100" at a fixed place under the text of many
     * pages is a footnote, "12 Geschäftsbericht 2025" is a running line.
     *
     * @param non-empty-list<TextFragment> $row
     */
    public static function hasLettersOfRunningText(array $row): bool
    {
        return preg_match_all('/\p{L}/u', self::textOf($row)) >= self::MIN_LETTERS_OF_RUNNING_TEXT;
    }

    /**
     * Whether a row of only a number continues the row above it: the row above does not end a sentence ("... insb. N. 7, 14 und" /
     * "37") and the number stands at the left edge of that row, where no page number stands.
     *
     * @param non-empty-list<TextFragment> $row
     * @param non-empty-list<TextFragment> $previousRow
     */
    public static function continuesTheLineAbove(array $row, array $previousRow, float $maxLeftDistance): bool
    {
        return preg_match('/^\d{1,4}$/', trim(self::textOf($row))) === 1
            && preg_match('/[.?!:»«)]$/u', trim(self::textOf($previousRow))) !== 1
            && abs($row[0]->left - $previousRow[0]->left) <= $maxLeftDistance;
    }
}
