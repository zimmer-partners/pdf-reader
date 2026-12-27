<?php

declare(strict_types=1);

namespace PdfReader\Layout;

/**
 * One raster image as the drawing of a page places it, found by SvgDrawingReader. The page index counts from 0. The size
 * in pixels is the one of the image itself, as `pdfimages -list` gives it; it is not the size on the page. The box is the
 * part that can be seen, inside the clip paths and the page, in pdftohtml pixels (zoom 1.5) of the sheet like a
 * VectorRegion. The size of that sheet, the page of the drawing, is given in the same pixels.
 *
 * @internal Given by the vector graphics reader, not part of the public API.
 */
final readonly class PlacedImage
{
    public function __construct(
        public int $pageIndex,
        public int $widthPixels,
        public int $heightPixels,
        public float $top,
        public float $left,
        public float $bottom,
        public float $right,
        public float $sheetWidth,
        public float $sheetHeight,
    ) {}

    /**
     * Whether the visible boxes overlap or lie at most the given distance apart, horizontally and vertically, as
     * DrawingBox::isNear() says it of shapes. The pages are not compared.
     */
    public function isNear(self $other, float $distanceInPixels): bool
    {
        return $this->left - $distanceInPixels <= $other->right && $other->left - $distanceInPixels <= $this->right
            && $this->top - $distanceInPixels <= $other->bottom && $other->top - $distanceInPixels <= $this->bottom;
    }
}
