<?php

declare(strict_types=1);

namespace PdfReader\Structure;

use PdfReader\Document\FootnoteMarker;

/**
 * Tells whether the text of a table cell is a number or an amount: digits, in groups of three after a thousands
 * separator (’, ‘, ', ´ or .), with an optional decimal part, a sign in front, a percent sign and a currency word ("302’000",
 * "5'811’000", "8.1%", "CHF 1’200", "-15", "0.5 Mio.", "5 Mio. Fr."), the Swiss dash for no centimes ("150’000.-") and
 * parentheses around it ("(1’418’780)", a former value). A plain year ("2023") is a number, too. A date ("07.06.2023",
 * "11. Juni 1979") is no amount. Amounts are right-aligned in their column, and their right edges are column anchors.
 *
 * @internal Helper of the structure stages, not part of the public API.
 */
final class AmountText
{
    private const SEPARATORS = '’‘\'´.';

    private const CURRENCY_WORD = '(?:CHF|Fr\.|Franken|EUR)';

    private const AMOUNT = '(?:(?:CHF|Fr\.|EUR)\s?)?[+\-−–]?(?:\d{1,3}(?:[' . self::SEPARATORS . ']\d{3})+|\d+)(?:[.,]\d+)?'
        . '(?:\.[\-–])?\s?%?(?:\s?(?:' . self::CURRENCY_WORD . '|Mio\.?(?:\s?' . self::CURRENCY_WORD . ')?))?';

    /** An amount, or an amount in parentheses. */
    private const PATTERN = '/^(?:' . self::AMOUNT . '|\(' . self::AMOUNT . '\))$/u';

    /**
     * A footnote marker behind the amount ("300'000⁷") does not count.
     */
    public static function isAmount(string $text): bool
    {
        return preg_match(self::PATTERN, trim(FootnoteMarker::strip($text))) === 1;
    }

    /**
     * Several amounts separated by spaces ("70 270 400"): pdftohtml delivered the cells of several columns as one piece,
     * so the columns cannot be told apart.
     */
    public static function isSeveralAmounts(string $text): bool
    {
        $words = preg_split('/\s+/u', trim($text)) ?: [];

        return count($words) >= 2 && array_filter($words, static fn(string $word): bool => !self::isAmount($word)) === [];
    }
}
