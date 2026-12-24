<?php

declare(strict_types=1);

namespace PdfReader\Layout;

/**
 * Everything pdftohtml delivers on one page: also the fragments that are left out later, such as a second copy, a text
 * outside the page or a rotated one. Only fragments of nothing but white space are missing.
 *
 * @internal Helper of the layout reader, not part of the public API.
 */
final readonly class DrawnPage
{
    /**
     * @param list<string>     $rawTexts         the texts of the fragments as written, with the spaces, at the same indexes
     * @param list<?string>    $fontColours      the colours of their fonts as they appear on white paper ("#d5d5d5",
     *                                           mixed with white by the opacity of the font, see FontColour), at the
     *                                           same indexes, null for a font without one; empty for a page turned upright
     * @param array<int, true> $watermarkIndexes the indexes of the fragments that are watermarks (Watermarks)
     */
    public function __construct(
        public PageFragments $page,
        public array $rawTexts,
        public array $fontColours = [],
        private array $watermarkIndexes = [],
    ) {}

    /**
     * @param array<int, true> $watermarkIndexes by the index of the fragment
     */
    public function withWatermarks(array $watermarkIndexes): self
    {
        return new self($this->page, $this->rawTexts, $this->fontColours, $watermarkIndexes);
    }

    public function isWatermark(int $fragmentIndex): bool
    {
        return isset($this->watermarkIndexes[$fragmentIndex]);
    }
}
