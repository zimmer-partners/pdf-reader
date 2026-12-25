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
    /** Labels of one row start at the same height within half a letter height (spec of step 9Bc, "Measured", section 3). */
    private const float MAX_DIFFERENCE_OF_ONE_HEIGHT_IN_LETTER_HEIGHTS = 0.5;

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

    /**
     * Whether the lower or the upper edges of the two labels stand at the same height, measured in the smaller letters. For
     * text turned left the lower edge is its start, for text turned right the upper one.
     */
    public function startsOrEndsAtTheHeightOf(self $other): bool
    {
        $tolerance = self::MAX_DIFFERENCE_OF_ONE_HEIGHT_IN_LETTER_HEIGHTS * min($this->letterHeight, $other->letterHeight);

        return abs($this->bottom - $other->bottom) <= $tolerance || abs($this->top - $other->top) <= $tolerance;
    }

    /**
     * How far the label stands beside a box, across the page.
     *
     * @return float 0 when the two touch or overlap in width
     */
    public function sidewaysGapTo(float $left, float $right): float
    {
        return max(0.0, $left - $this->right, $this->left - $right);
    }
}
