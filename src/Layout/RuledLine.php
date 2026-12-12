<?php

declare(strict_types=1);

namespace PdfReader\Layout;

/**
 * A drawn horizontal or vertical line of a page (a border of a table cell, a separator), in pdftohtml pixels: a
 * horizontal line runs from $start to $end along x at the height $position, a vertical one from $start to $end along y
 * at the x $position.
 *
 * @internal Helper of the layout reader, not part of the public API.
 */
final readonly class RuledLine
{
    public function __construct(
        public bool $isHorizontal,
        public float $position,
        public float $start,
        public float $end,
    ) {}
}
