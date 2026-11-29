<?php

declare(strict_types=1);

namespace PdfReader\Layout;

/**
 * The printed size of a PDF page in inches, to compare images with the page they are on.
 */
final readonly class PageSize
{
    public function __construct(
        public float $widthInches,
        public float $heightInches,
    ) {
    }

    /**
     * Whether both sizes are known (a page read without its width has none).
     */
    public function isKnown(): bool
    {
        return $this->widthInches > 0.0 && $this->heightInches > 0.0;
    }
}
