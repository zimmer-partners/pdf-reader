<?php

declare(strict_types=1);

namespace PdfReader\Layout;

/**
 * A word of pdftotext with the box it fills on the page, in pixels of the layout.
 *
 * @internal Helper of the layout reader, not part of the public API.
 */
final readonly class BoxedWord
{
    public function __construct(
        public string $text,
        public float $left,
        public float $top,
        public float $right,
        public float $bottom,
    ) {}
}
