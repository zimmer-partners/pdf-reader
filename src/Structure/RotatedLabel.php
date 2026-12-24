<?php

declare(strict_types=1);

namespace PdfReader\Structure;

use PdfReader\Layout\TextDirection;

/**
 * One or more lines of rotated text that belong together, with the box they fill on the page, in pixels of the layout.
 *
 * @internal Helper of the structure stages, not part of the public API.
 */
final readonly class RotatedLabel
{
    /**
     * @param string                 $text         the lines joined, a word hyphenated at the end of a line closed up
     * @param float                  $letterHeight the median thickness of the lines, measured across the way they run
     * @param non-empty-list<string> $textsOfLines the text of each line as it stands on the page, in reading order
     */
    public function __construct(
        public int $pageIndex,
        public string $text,
        public float $left,
        public float $top,
        public float $right,
        public float $bottom,
        public TextDirection $direction,
        public float $letterHeight,
        public array $textsOfLines,
    ) {}
}
