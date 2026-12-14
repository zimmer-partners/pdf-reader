<?php

declare(strict_types=1);

namespace PdfReader\Structure;

use PdfReader\Document\FootnoteMarker;
use PdfReader\Profile\Conventions;

/**
 * Tells whether the text of a table cell is a number or an amount: digits, in groups of three after a thousands
 * separator (’, ‘, ', ´, . or a space; a number with spaces has one kind of space and no other separator, so that two
 * cells of other documents are not read as one number), with an optional decimal part, a sign in front, a percent sign and a currency word ("302’000",
 * "5'811’000", "8.1%", "CHF 1’200", "-15", "0.5 Mio.", "5 Mio. Fr."), the Swiss dash for no centimes ("150’000.-") and
 * parentheses around it ("(1’418’780)", a former value). A plain year ("2023") is a number, too. A date ("07.06.2023",
 * "11. Juni 1979") is no amount. Amounts are right-aligned in their column, and their right edges are column anchors.
 *
 * @internal Helper of the structure stages, not part of the public API.
 */
final class AmountText
{
    /** Digits and no letters ("F 2030" is a column heading): a cell of numbers, also one that is no amount. */
    private const string NUMBER_WITHOUT_LETTERS_PATTERN = '/^\P{L}*\d\P{L}*$/u';

    private readonly string $pattern;
    private readonly string $groupPattern;

    public function __construct(Conventions $conventions = new Conventions())
    {
        $quoted = static fn(array $words): string => implode('|', array_map(Conventions::quote(...), $words));
        $spaces = array_filter($conventions->thousandsSeparators, static fn(string $separator): bool => preg_match('/^[\s\x{00A0}\x{2009}\x{202F}]$/u', $separator) === 1);
        $marks = array_diff($conventions->thousandsSeparators, $spaces);
        $classOf = static fn(array $separators): string => '[' . implode('', array_map(Conventions::quote(...), $separators)) . ']';
        $groups = array_filter([
            $marks === [] ? null : '\d{1,3}(?:' . $classOf($marks) . '\d{3})+',
            // The first space decides which one stands between all groups.
            $spaces === [] ? null : '\d{1,3}(' . $classOf($spaces) . ')\d{3}(?:\g{-1}\d{3})*',
            '\d+',
        ]);
        $currencyWord = '(?:' . $quoted($conventions->currencyWords) . ')';
        $amount = '(?:(?:' . $quoted($conventions->currencyPrefixWords) . ')\s?)?[+\-−–]?(?:' . implode('|', $groups) . ')(?:[.,]\d+)?'
            . '(?:\.[\-–])?\s?%?(?:\s?(?:' . $currencyWord . '|' . Conventions::quote(rtrim($conventions->millionWord, '.')) . '\.?(?:\s?' . $currencyWord . ')?))?';

        $this->groupPattern = '/\d' . $classOf($conventions->thousandsSeparators) . '\d{3}(?!\d)/u';

        // An amount, or an amount in parentheses.
        $this->pattern = '/^(?:' . $amount . '|\(' . $amount . '\))$/u';
    }

    public static function isNumberWithoutLetters(string $text): bool
    {
        return preg_match(self::NUMBER_WITHOUT_LETTERS_PATTERN, $text) === 1;
    }

    /**
     * A footnote marker behind the amount ("300'000⁷") does not count.
     */
    public function isAmount(string $text): bool
    {
        return preg_match($this->pattern, trim(FootnoteMarker::strip($text))) === 1;
    }

    /**
     * An amount of at least one thousand written in groups ("34 190 364", "1’200"): a sum of money, unlike a page number
     * or a year.
     */
    public function isGroupedNumber(string $text): bool
    {
        return $this->isAmount($text) && preg_match($this->groupPattern, $text) === 1;
    }

    /**
     * Several amounts separated by spaces ("70 270.5 400"): pdftohtml delivered the cells of several columns as one piece,
     * so the columns cannot be told apart. A text that is one amount as a whole ("70 270 400") is not several.
     */
    public function isSeveralAmounts(string $text): bool
    {
        $words = preg_split('/\s+/u', trim($text)) ?: [];

        return count($words) >= 2 && !$this->isAmount($text) && array_filter($words, fn(string $word): bool => !$this->isAmount($word)) === [];
    }
}
