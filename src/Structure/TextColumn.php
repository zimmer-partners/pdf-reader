<?php

declare(strict_types=1);

namespace PdfReader\Structure;

use PdfReader\Layout\LayoutLine;

/**
 * The lines of text in one column of a table, and on which side they end apart: a word that would still have found its place
 * beside a line would have stood there.
 *
 * A line leaves room on its right, up to the longest one. On its left it leaves room only where all lines end at the same
 * place or are centred; elsewhere what stands free there is an indent.
 *
 * @internal Helper of WrappedText, not part of the public API.
 */
final readonly class TextColumn
{
    /** The positions of centred lines are rounded on both sides. */
    private const float SAME_PLACE_IN_PIXELS = 2.0;

    private function __construct(
        private float $left,
        private float $right,
        private bool $hasRoomOnTheLeft,
    ) {}

    /**
     * @param non-empty-list<LayoutLine> $lines
     */
    public static function of(array $lines): self
    {
        $lefts = array_column($lines, 'left');
        $rights = array_column($lines, 'right');
        $centres = array_map(static fn(LayoutLine $line): float => ($line->left + $line->right) / 2, $lines);

        return new self(min($lefts), max($rights), self::isAtOnePlace($rights) || self::isAtOnePlace($centres));
    }

    public function hasRoomBeside(LayoutLine $line, float $widthInPixels): bool
    {
        $room = $this->right - $line->right + ($this->hasRoomOnTheLeft ? $line->left - $this->left : 0.0);

        return $room >= $widthInPixels;
    }

    /**
     * @param non-empty-list<float> $positions
     */
    private static function isAtOnePlace(array $positions): bool
    {
        return max($positions) - min($positions) <= self::SAME_PLACE_IN_PIXELS;
    }
}
