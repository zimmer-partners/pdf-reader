<?php

declare(strict_types=1);

namespace PdfReader\Layout;

/**
 * One image of a PDF as `pdfimages -list` reports it: the page (from 1), the size in pixels, the resolution in pixels per
 * inch and the id of the PDF object. The same object on several pages is the same image (a logo in the letterhead). A
 * soft mask is the transparency of another image, not an image of its own.
 */
final readonly class PdfImage
{
    public function __construct(
        public int $page,
        public int $widthPixels,
        public int $heightPixels,
        public int $horizontalPixelsPerInch,
        public int $verticalPixelsPerInch,
        public int $objectId,
        public bool $isSoftMask = false,
    ) {
    }

    /** The printed width in inches; 0 when the resolution is unknown. */
    public function printedWidthInches(): float
    {
        return $this->horizontalPixelsPerInch > 0 ? $this->widthPixels / $this->horizontalPixelsPerInch : 0.0;
    }

    /** The printed height in inches; 0 when the resolution is unknown. */
    public function printedHeightInches(): float
    {
        return $this->verticalPixelsPerInch > 0 ? $this->heightPixels / $this->verticalPixelsPerInch : 0.0;
    }

    /** The longer printed side divided by the shorter one (1 for a square); infinite for an image without area. */
    public function aspectRatio(): float
    {
        $width = $this->printedWidthInches();
        $height = $this->printedHeightInches();

        if ($width <= 0.0 || $height <= 0.0) {
            return INF;
        }

        return max($width, $height) / min($width, $height);
    }
}
