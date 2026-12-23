<?php

declare(strict_types=1);

namespace PdfReader\Layout;

/**
 * The lines of one page as pdftotext places them.
 *
 * @internal Helper of the layout reader, not part of the public API.
 */
final readonly class PageWordBoxes
{
    /**
     * @param list<BoxedLine> $lines empty for a page without text
     */
    public function __construct(public array $lines) {}
}
