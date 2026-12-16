<?php

declare(strict_types=1);

namespace PdfReader\Structure;

/**
 * The mark a table writes where a column has no value: a dash, "n.a.", "n.v.", "k.A." or "x".
 *
 * @internal Helper of the structure stages, not part of the public API.
 */
final class MissingValueMark
{
    private const string PATTERN = '/^(?:[-\x{2013}\x{2014}]|n\.\s?[av]\.|k\.\s?A\.|[xX])$/Du';

    public static function matches(string $text): bool
    {
        return preg_match(self::PATTERN, $text) === 1;
    }
}
