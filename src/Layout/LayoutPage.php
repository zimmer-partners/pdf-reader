<?php

declare(strict_types=1);

namespace PdfReader\Layout;

final readonly class LayoutPage
{
    /** pdftohtml writes its coordinates at a zoom of 1.5: 1.5 pixels per point, 72 points per inch. */
    private const PIXELS_PER_INCH = 1.5 * 72;

    /**
     * @param list<LayoutLine> $lines in reading order
     */
    public function __construct(
        public float $height,
        public array $lines,
        public float $width = 0.0,
    ) {
    }

    /**
     * The printed size of the page; a width of 0 (not read) gives a size that is not known.
     */
    public function size(): PageSize
    {
        return new PageSize($this->width / self::PIXELS_PER_INCH, $this->height / self::PIXELS_PER_INCH);
    }
}
