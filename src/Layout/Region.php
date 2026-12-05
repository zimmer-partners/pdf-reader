<?php

declare(strict_types=1);

namespace PdfReader\Layout;

/**
 * A stretch of a page from top to bottom with the columns measured in it (pixels at the zoom of pdftohtml).
 *
 * @internal Helper of the layout reader, not part of the public API.
 */
final readonly class Region
{
    /**
     * @param list<array{left: float, right: float}> $columns from left to right; one entry for a region of kind Single
     * @param 'left'|'right'|null $half the half of a double-page spread the region lies in
     */
    public function __construct(
        public float $top,
        public float $bottom,
        public array $columns,
        public RegionKind $kind,
        public ?string $half = null,
    ) {}
}
