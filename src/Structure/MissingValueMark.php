<?php

declare(strict_types=1);

namespace PdfReader\Structure;

/**
 * What a table writes in a column of numbers instead of a number: the mark of a missing value (a dash, "n.a.", "n.v.",
 * "k.A." or "x") or a bound on a percentage (">100%", "<-100.0%", also with the escaped sign).
 *
 * @internal Helper of the structure stages, not part of the public API.
 */
final class MissingValueMark
{
    private const string DASH = '[-\x{2013}\x{2014}]';
    private const string WORD = 'n\.\s?[av]\.|k\.\s?A\.|[xX]';
    private const string BOUND = '(?:[<>]|&[lg]t;)\s*[\-+−]?\s*\d+(?:[.,]\d+)?\s*%';

    /** A dash or a word for no value. */
    public static function matches(string $text): bool
    {
        return preg_match('/^(?:' . self::DASH . '|' . self::WORD . ')$/Du', $text) === 1;
    }

    /** A word for no value or a bound: no number, but no dash either. */
    public static function isWordOrBound(string $text): bool
    {
        return preg_match('/^(?:' . self::WORD . '|' . self::BOUND . ')$/Du', $text) === 1;
    }

    public static function isBoundOfAPercentage(string $text): bool
    {
        return preg_match('/^' . self::BOUND . '$/Du', $text) === 1;
    }
}
