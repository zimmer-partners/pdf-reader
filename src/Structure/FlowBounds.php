<?php

declare(strict_types=1);

namespace PdfReader\Structure;

use PdfReader\Layout\LayoutLine;

/**
 * Where an item of the flow lies on its page, in pdftohtml pixels: a line, or a block made of lines (a table, a heading, a
 * table of contents) or a graphic.
 */
final readonly class FlowBounds
{
    public function __construct(
        public float $top,
        public float $left,
        public float $bottom,
        public float $right,
    ) {}

    public static function ofLine(LayoutLine $line): self
    {
        return new self($line->top, $line->left, $line->top + $line->height, $line->right);
    }

    /**
     * The box around all the lines.
     *
     * @param non-empty-list<LayoutLine> $lines
     */
    public static function around(array $lines): self
    {
        return self::covering(array_map(self::ofLine(...), $lines));
    }

    /**
     * The box around all the boxes.
     *
     * @param non-empty-list<FlowBounds> $boxes
     */
    public static function covering(array $boxes): self
    {
        return new self(
            min(array_map(static fn(self $box): float => $box->top, $boxes)),
            min(array_map(static fn(self $box): float => $box->left, $boxes)),
            max(array_map(static fn(self $box): float => $box->bottom, $boxes)),
            max(array_map(static fn(self $box): float => $box->right, $boxes)),
        );
    }

    public function area(): float
    {
        return max(0.0, $this->bottom - $this->top) * max(0.0, $this->right - $this->left);
    }
}
