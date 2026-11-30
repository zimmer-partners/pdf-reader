<?php

declare(strict_types=1);

namespace PdfReader\Structure;

/**
 * The number in front of a heading: "2.2.1 Stellenwert" has the number 2.2.1, depth 3 and the title "Stellenwert".
 *
 * @internal Helper of the structure stages, not part of the public API.
 */
final readonly class HeadingNumber
{
    private const PATTERN = '/^(\d{1,2}(?:\.\d{1,2}){0,4})\.?\s+(\S.*)$/u';

    private function __construct(
        public string $number,
        public int $depth,
        public string $title,
    ) {}

    public static function parse(string $text): ?self
    {
        if (preg_match(self::PATTERN, trim($text), $match) !== 1) {
            return null;
        }

        return new self($match[1], substr_count($match[1], '.') + 1, $match[2]);
    }
}
