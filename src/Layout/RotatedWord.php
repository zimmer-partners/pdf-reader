<?php

declare(strict_types=1);

namespace PdfReader\Layout;

/**
 * A word that runs up or down the page, with the box it fills there, in pixels of the layout.
 *
 * @internal Helper of the layout reader, not part of the public API.
 */
final readonly class RotatedWord
{
    /**
     * @param int                   $lineIndex the index of its line among the lines that pdftotext found on the page
     * @param RotatedWordStyle|null $style     null when pdftohtml delivers no fragment for its line
     */
    public function __construct(
        public string $text,
        public float $left,
        public float $top,
        public float $right,
        public float $bottom,
        public TextDirection $direction,
        public int $lineIndex,
        public ?RotatedWordStyle $style,
    ) {}
}
