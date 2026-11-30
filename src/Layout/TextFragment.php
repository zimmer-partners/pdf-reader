<?php

declare(strict_types=1);

namespace PdfReader\Layout;

/**
 * A run of text as pdftohtml delivers it. Several fragments make up one visible line.
 *
 * @internal Helper of the layout reader, not part of the public API.
 */
final readonly class TextFragment
{
    public function __construct(
        public string $text,
        public bool $spaceBefore,
        public bool $spaceAfter,
        public float $top,
        public float $left,
        public float $right,
        public float $height,
        public float $fontSize,
        public bool $bold,
        public bool $italic = false,
    ) {}

    public function centerHeight(): float
    {
        return $this->top + $this->height / 2;
    }
}
