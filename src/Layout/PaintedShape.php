<?php

declare(strict_types=1);

namespace PdfReader\Layout;

/**
 * One thing a page paints that can show or hide the border of a table cell: a line, a filled rectangle or an image. White
 * and very light colours are shapes too, unlike in the graphics and the ruled lines. The box is what the clip paths and
 * the page leave of the shape, in points (y grows downwards).
 *
 * @internal Helper of the vector graphics reader, not part of the public API.
 */
final readonly class PaintedShape
{
    /**
     * @param ?string $colour as #rrggbb, a transparent one as it looks on white paper; null for an image
     */
    public function __construct(
        public PaintedShapeKind $kind,
        public DrawingBox $box,
        public ?string $colour,
    ) {}
}
