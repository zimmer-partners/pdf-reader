<?php

declare(strict_types=1);

namespace PdfReader\Layout;

/**
 * The edges of the text of one page, in the pixels of the layout: where the text starts at the top, where the body text
 * ends, where everything that belongs to the text ends (the footnotes under the body text included), and the lateral edges.
 *
 * @internal Helper of the text frame analysis, not part of the public API.
 */
final readonly class PageFrame
{
    /**
     * @param float $top                  top of the first row of the text
     * @param float $bodyBottom           bottom of everything above the first footnote row; without footnotes the bottom of the last row of the text
     * @param float $textBottom           bottom of the last row of the text; larger than $bodyBottom if footnotes follow the body text
     * @param float $left                 left edge of the text (measured and recorded, not used yet)
     * @param float $right                right edge of the text (measured and recorded, not used yet)
     * @param float $bodyLineHeight       height of one row of body text; the unit in which a page may deviate from the document frame
     */
    public function __construct(
        public float $top,
        public float $bodyBottom,
        public float $textBottom,
        public float $left,
        public float $right,
        public float $bodyLineHeight,
    ) {}

    public function hasFootnoteArea(): bool
    {
        return $this->textBottom > $this->bodyBottom;
    }
}
