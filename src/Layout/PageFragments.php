<?php

declare(strict_types=1);

namespace PdfReader\Layout;

/**
 * The readable fragments of one page in the order of the document, before any line is built, with the size of the page.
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
}
