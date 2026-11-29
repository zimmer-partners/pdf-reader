<?php

declare(strict_types=1);

namespace PdfReader\Structure;

/**
 * Makes two spellings of a title comparable: lower case, only letters and digits.
 */
final class ComparisonKey
{
    public static function of(string $text): string
    {
        return (string) preg_replace('/[^\p{L}\p{N}]+/u', '', mb_strtolower($text));
    }
}
