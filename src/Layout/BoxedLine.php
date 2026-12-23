<?php

declare(strict_types=1);

namespace PdfReader\Layout;

/**
 * A line of pdftotext with its words in reading order, in pixels of the layout. The line can run in any direction.
 *
 * @internal Helper of the layout reader, not part of the public API.
 */
final readonly class BoxedLine
{
    /**
     * @param non-empty-list<BoxedWord> $words
     */
    public function __construct(
        public float $left,
        public float $top,
        public float $right,
        public float $bottom,
        public array $words,
    ) {}
}
