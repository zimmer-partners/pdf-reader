<?php

declare(strict_types=1);

namespace PdfReader\Structure;

use PdfReader\Layout\LayoutRun;

/**
 * Where the cells of a table column line up: their left edge, or for amounts their right edge.
 *
 * @internal Helper of the structure stages, not part of the public API.
 */
final readonly class ColumnAnchor
{
    public function __construct(
        public float $position,
        public bool $isRightEdge,
    ) {}

    public function distanceTo(LayoutRun $segment): float
    {
        return abs(($this->isRightEdge ? $segment->right : $segment->left) - $this->position);
    }
}
