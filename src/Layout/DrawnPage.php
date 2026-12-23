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
     * @param list<string> $rawTexts the texts of the fragments as written, with the spaces, at the same indexes
     */
    public function __construct(
        public PageFragments $page,
        public array $rawTexts,
    ) {}
}
