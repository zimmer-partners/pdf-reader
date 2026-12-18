<?php

declare(strict_types=1);

namespace PdfReader\Layout;

/**
 * The place of a running line on a page (a header, a footer or a page number found by the identity of its text), as the rows of
 * the text frame analysis measured it.
 *
 * @internal Helper of the text frame analysis, not part of the public API.
 */
final readonly class RunningRowMark
{
    public function __construct(
        public float $top,
        public float $bottom,
        public FrameEdge $edge,
        public bool $isPageNumber,
    ) {}

    public function contains(float $center): bool
    {
        return $center >= $this->top && $center <= $this->bottom;
    }
}
