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

    /**
     * Whether the other number is the next one in an outline: after 2.1 comes 2.1.1, 2.2 or 3.
     */
    public function isFollowedBy(self $next): bool
    {
        $own = array_map(intval(...), explode('.', $this->number));
        $others = array_map(intval(...), explode('.', $next->number));

        if ($others === [...$own, 1]) {
            return true;
        }

        $last = array_pop($others);
        $depth = count($others);

        return $others === array_slice($own, 0, $depth) && isset($own[$depth]) && $last === $own[$depth] + 1;
    }
}
