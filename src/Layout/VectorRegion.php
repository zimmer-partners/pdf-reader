<?php

declare(strict_types=1);

namespace PdfReader\Layout;

/**
 * The area of a page where the PDF draws a graphic with vector paths (an organigram, a chart, a sketch), found by
 * SvgDrawingReader. Positions are pdftohtml pixels (zoom 1.5) like those of the lines; the page index counts from 0.
 * The page height is the one of the drawing, so a stage can check that drawing and text layout share one scale.
 *
 * A region may be no graphic but what a text stands on: a photograph with a panel, the tinted cells of a table. When
 * every shape of the region is such a background shape (a placed image, or a filled shape as good as a rectangle), the
 * region carries their boxes. One other shape among them, or a raster-only region, and it carries none. A region is
 * raster-only when it holds nothing but images, or a large image with small filled marks (SvgDrawingReader).
 *
 * Some shapes of a region may belong to it only through a connector, a thin line that bridges the gap to the others: the
 * filled boxes of an organigram. One such connector is enough to mark the region; it keeps the background boxes it has (a
 * raster-only region has none). The mark keeps the region from
 * being taken for the background of its text (GraphicRegionFilter); the ruled grids do not ask it, because one of the
 * rules of a table with tinted bands may bridge a gap too.
 */
final readonly class VectorRegion
{
    /**
     * @param list<array{top: float, left: float, bottom: float, right: float}> $backgroundBoxes the boxes of the shapes
     *        when all of them are background shapes, else empty; a raster-only region carries none (SvgDrawingReader never
     *        builds one with both)
     * @param bool $isJoinedByConnectors whether at least one connector bridges a gap between shapes of the region that do
     *        not lie close enough together to be one region without it
     */
    public function __construct(
        public int $pageIndex,
        public float $top,
        public float $left,
        public float $bottom,
        public float $right,
        public int $pathCount,
        public float $pageHeight,
        public bool $rasterOnly = false,
        public array $backgroundBoxes = [],
        public bool $isJoinedByConnectors = false,
    ) {}

    public function width(): float
    {
        return $this->right - $this->left;
    }

    public function height(): float
    {
        return $this->bottom - $this->top;
    }

    public function area(): float
    {
        return $this->width() * $this->height();
    }

    /**
     * The share of the given box that lies inside the region: 1 when the box lies completely inside, 0 when it lies
     * outside or has no area.
     */
    public function shareInside(float $top, float $left, float $bottom, float $right): float
    {
        $boxArea = ($bottom - $top) * ($right - $left);

        if ($boxArea <= 0.0) {
            return 0.0;
        }

        return $this->overlapWith($top, $left, $bottom, $right) / $boxArea;
    }

    /**
     * The area that the region shares with the given box (0 when they do not overlap).
     */
    public function overlapWith(float $top, float $left, float $bottom, float $right): float
    {
        $overlapWidth = min($this->right, $right) - max($this->left, $left);
        $overlapHeight = min($this->bottom, $bottom) - max($this->top, $top);

        return $overlapWidth > 0.0 && $overlapHeight > 0.0 ? $overlapWidth * $overlapHeight : 0.0;
    }
}
