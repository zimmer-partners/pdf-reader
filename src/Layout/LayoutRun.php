<?php

declare(strict_types=1);

namespace PdfReader\Layout;

/**
 * A piece of a line with its horizontal position: the fragments of pdftohtml that touch, written together. The gaps
 * between the runs of a line tell table cells apart; a footnote marker belongs to the run before it.
 *
 * A footnote reference in the right margin of a table is a run of its own, marked so: it is no cell of a column.
 */
final readonly class LayoutRun
{
    public function __construct(
        public string $text,
        public float $left,
        public float $right,
        public bool $bold = false,
        public bool $italic = false,
        /** @internal set by the measured column reading for the table stages; not covered by semantic versioning */
        public bool $isMarginReference = false,
    ) {}

    public function withText(string $text): self
    {
        return new self($text, $this->left, $this->right, $this->bold, $this->italic, $this->isMarginReference);
    }
}
