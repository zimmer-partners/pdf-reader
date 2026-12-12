<?php

declare(strict_types=1);

namespace PdfReader\Layout;

/**
 * The drawn lines and graphics of one page and the height of the drawing (pdftohtml pixels), so that a drawing at
 * another scale or turned can be told apart from the page of the text.
 *
 * @internal Helper of the layout reader, not part of the public API.
 */
final readonly class PageRules
{
    /**
     * @param list<RuledLine>    $lines
     * @param list<VectorRegion> $graphics the images, maps and charts of the page, as the graphic hints find them
     */
    public function __construct(
        public float $pageHeight,
        public array $lines,
        public array $graphics = [],
    ) {}
}
