<?php

declare(strict_types=1);

namespace PdfReader\Layout;

/**
 * Everything SvgDrawingReader takes from the SVG of one page before it joins the shapes to graphics.
 *
 * @internal Helper of the vector graphics reader, not part of the public API.
 */
final readonly class DrawnShapes
{
    /**
     * @param float              $pageWidth     in points
     * @param float              $pageHeight    in points
     * @param list<DrawingBox>   $boxes         the painted paths and placed areas, in points
     * @param list<RuledLine>    $ruledLines    empty unless they were asked for
     * @param list<PlacedImage>  $placedImages  in the order of the drawing
     * @param list<PaintedShape> $paintedShapes in the order of the drawing, a later one covers an earlier one; empty unless
     *                                          they were asked for
     * @param ?string            $refusalOfTheRuledLines why there are no ruled lines, though they were asked for
     * @param list<DrawingBox>   $lightSlantedLines the strokes in a very light tint that are neither horizontal nor vertical,
     *                                          so that neither the boxes nor the painted shapes have them; read with these
     */
    public function __construct(
        public float $pageWidth,
        public float $pageHeight,
        public array $boxes,
        public array $ruledLines,
        public array $placedImages,
        public array $paintedShapes = [],
        public ?string $refusalOfTheRuledLines = null,
        public array $lightSlantedLines = [],
    ) {}
}
