<?php

declare(strict_types=1);

namespace PdfReader\Layout;

/**
 * The drawn lines of one page and the height of the drawing (pdftohtml pixels), so that a drawing at another scale or
 * turned can be told apart from the page of the text.
 *
 * @internal Helper of the layout reader, not part of the public API.
 */
final readonly class PageRules
{
    /**
     * @param list<RuledLine> $lines
     */
    public function __construct(
        public float $pageHeight,
        public array $lines,
    ) {}
}
