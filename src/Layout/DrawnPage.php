<?php

declare(strict_types=1);

namespace PdfReader\Layout;

/**
 * The texts of one page as pdftohtml delivers them, first all of them but those of nothing but white space, then without
 * the ones that are left out, such as a second copy, a text outside the page or a rotated one.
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
