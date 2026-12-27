<?php

declare(strict_types=1);

namespace PdfReader\Layout;

/**
 * What SvgDrawingReader finds in the drawing of one page: its graphics and the images it places.
 *
 * @internal Given by the vector graphics reader, not part of the public API.
 */
final readonly class PageDrawing
{
    /**
     * @param list<VectorRegion> $regions      the graphics, from top to bottom
     * @param list<PlacedImage>  $placedImages in the order of the drawing
     */
    public function __construct(
        public array $regions,
        public array $placedImages,
    ) {}
}
