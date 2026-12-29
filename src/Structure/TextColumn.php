<?php

declare(strict_types=1);

namespace PdfReader\Structure;

use PdfReader\Layout\LayoutLine;

/**
 * The width that the lines of text in one column of a table take, and the room that it leaves beside a line: a word that
 * would still have found its place there would have stood there.
 *
 * The room is all that is free, on the left as on the right: columns are set from the left, centred, or so that they end at
 * one place. An indent counts as room too: where the next word fits into it in every cell, it tells nothing about rows
 * (WrappedText).
 *
 * @internal Helper of WrappedText, not part of the public API.
 */
final readonly class TextColumn
{
    private function __construct(private float $widthInPixels) {}

    /**
     * @param non-empty-list<LayoutLine> $lines
     */
    public static function of(array $lines): self
    {
        return new self(max(array_column($lines, 'right')) - min(array_column($lines, 'left')));
    }

    public function hasRoomBeside(LayoutLine $line, float $widthInPixels): bool
    {
        return $this->widthInPixels - $line->width() >= $widthInPixels;
    }
}
