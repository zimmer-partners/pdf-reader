<?php

declare(strict_types=1);

namespace PdfReader\Layout;

/**
 * A piece of a line with its horizontal position: the fragments of pdftohtml that touch, written together. The gaps
 * between the runs of a line tell table cells apart; a footnote marker belongs to the run before it.
 */
final readonly class LayoutRun
{
    public function __construct(
        public string $text,
        public float $left,
        public float $right,
        public bool $bold = false,
        public bool $italic = false,
    ) {
    }

    public function withText(string $text): self
    {
        return new self($text, $this->left, $this->right, $this->bold, $this->italic);
    }
}
