<?php

declare(strict_types=1);

namespace PdfReader\Layout;

/**
 * A bookmark of the PDF. Depth 1 is a top-level bookmark; the page counts from 1.
 */
final readonly class OutlineEntry
{
    public function __construct(
        public string $title,
        public int $page,
        public int $depth,
    ) {
    }
}
