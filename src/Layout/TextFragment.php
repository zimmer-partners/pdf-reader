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
        public bool $isMarginReference = false,
        public bool $isDrawnTwice = false,
    ) {}

    /**
     * The same fragment as a footnote reference in the right margin of its table.
     */
    public function asMarginReference(): self
    {
        return new self($this->text, $this->spaceBefore, $this->spaceAfter, $this->top, $this->left, $this->right, $this->height, $this->fontSize, $this->bold, $this->italic, true, $this->isDrawnTwice);
    }

    /**
     * The same fragment, whose second layer in the same place was dropped.
     */
    public function asDrawnTwice(): self
    {
        return new self($this->text, $this->spaceBefore, $this->spaceAfter, $this->top, $this->left, $this->right, $this->height, $this->fontSize, $this->bold, $this->italic, $this->isMarginReference, true);
    }

    public function centerHeight(): float
    {
        return $this->top + $this->height / 2;
    }
}
