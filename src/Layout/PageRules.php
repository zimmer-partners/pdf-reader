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
    /** A drawing whose page height differs by more than this share from the one of the text is not its page. */
    public const MAX_SHARE_OF_HEIGHT_DIFFERENCE_TO_THE_TEXT = 0.02;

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
