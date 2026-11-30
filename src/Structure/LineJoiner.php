<?php

declare(strict_types=1);

namespace PdfReader\Structure;

/**
 * Joins two lines of a paragraph. A word hyphenated at the line end is closed up ("Verwal-" + "tung"); the hyphen of an
 * enumeration ("Bau-" + "und Strassenlinien") or of a compound ("Basel-" + "Stadt") stays. A hyphen inside a web
 * address or a DOI ("10.3929/ethz-" + "b-000417933") is part of the address: it stays and no space is added.
 *
 * @internal Helper of the structure stages, not part of the public API.
 */
final class LineJoiner
{
    /** Words after a hyphen at a line end that show the hyphen belongs to an enumeration. */
    private const CONJUNCTIONS = ['und', 'oder', 'sowie', 'bzw', 'resp', 'bis', 'statt'];

    /** The last word of a line is (the start of) a web address or a DOI. */
    private const WEB_ADDRESS_OR_DOI_PATTERN = '~(?:://|\bwww\.|\bdoi:|\b10\.\d{4,}/)~i';

    public function join(string $current, string $next): string
    {
        if (str_ends_with($current, '-') && $this->lastWordIsWebAddressOrDoi($current) && preg_match('/^[\p{Ll}\d]/u', $next) === 1) {
            return $current . $next;
        }

        // Only the end of the paragraph matters; matching the whole paragraph on every line would grow quadratically.
        if (preg_match('/^\p{L}-$/u', mb_substr($current, -2)) !== 1) {
            return $current . ' ' . $next;
        }

        if (preg_match('/^\p{Lu}/u', $next) === 1) {
            return $current . $next;
        }

        $firstWord = mb_strtolower(rtrim((string) strtok($next, ' '), '.,;:'));

        if (preg_match('/^\p{Ll}/u', $next) === 1 && !in_array($firstWord, self::CONJUNCTIONS, true)) {
            return substr($current, 0, -1) . $next; // the hyphen is one byte
        }

        return $current . ' ' . $next;
    }

    private function lastWordIsWebAddressOrDoi(string $text): bool
    {
        $lastSpace = strrpos($text, ' ');
        $lastWord = $lastSpace === false ? $text : substr($text, $lastSpace + 1);

        return preg_match(self::WEB_ADDRESS_OR_DOI_PATTERN, $lastWord) === 1;
    }
}
