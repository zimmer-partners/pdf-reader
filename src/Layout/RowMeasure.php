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
    /**
     * What is left of a page form once its digits are replaced by 0 and its case is ignored: "0", "seite 0", "seite 0/0",
     * "0 von 0", "- 0 -".
     */
    private const PAGE_FORM_PATTERN = '/^(?:\p{L}+\.?\s*)?[-–]?\s*0(?:\s*(?:\/|von|of)\s*0)?\s*[-–]?$/u';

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
        $textWithoutDigits = (string) preg_replace('/\d+/u', '0', mb_strtolower(self::textOf($row)));

        return preg_match(self::PAGE_FORM_PATTERN, $textWithoutDigits) === 1;
    }
}
