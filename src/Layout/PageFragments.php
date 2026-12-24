<?php

declare(strict_types=1);

namespace PdfReader\Layout;

/**
 * The fragments of one page in the order of the document, before any line is built, with the size of the page: the
 * readable ones for the analyses and the lines, all of them in a DrawnPage.
 *
 * @internal Helper of the layout reader, not part of the public API.
 */
final readonly class PageFragments
{
    /**
     * @param list<TextFragment> $fragments
     */
    public function __construct(
        public float $width,
        public float $height,
        public array $fragments,
    ) {}

    /**
     * The fragments that are far too narrow for their letters, high enough to be read and not outside the page: rotated
     * text and the names of glyphs.
     *
     * @return array<int, TextFragment> by their index in $fragments
     */
    public function selectReadableNarrowFragments(): array
    {
        return array_filter(
            $this->fragments,
            fn(TextFragment $fragment): bool => $fragment->isFarTooNarrow()
                && $fragment->height > PopplerXmlLayoutReader::MAX_UNREADABLE_HEIGHT
                && !$this->liesOutside($fragment),
        );
    }

    /**
     * On a page without a size nothing lies outside. A fragment without a width that stands on the edge is inside: its
     * place is the base line, and the letters can stand on the side of the page.
     */
    private function liesOutside(TextFragment $fragment): bool
    {
        if ($this->width <= 0.0 || $this->height <= 0.0) {
            return false;
        }

        return $fragment->right < 0.0 || $fragment->left > $this->width || $fragment->top + $fragment->height <= 0.0 || $fragment->top >= $this->height;
    }
}
