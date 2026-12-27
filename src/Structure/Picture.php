<?php

declare(strict_types=1);

namespace PdfReader\Structure;

use PdfReader\Layout\PageTurn;
use PdfReader\Layout\SvgDrawingReader;

/**
 * A picture as a reader sees it on a page: the images that touch each other there, with the box around what can be seen
 * of them. The page index counts from 0; the box and the size of the sheet are given in the pixels of a PlacedImage, or
 * in those of the turned page once the picture is turned with it.
 *
 * @internal Helper of the structure stages, not part of the public API.
 */
final readonly class Picture
{
    private const PIXELS_PER_INCH = SvgDrawingReader::PIXELS_PER_POINT * 72;

    public function __construct(
        public int $pageIndex,
        public float $top,
        public float $left,
        public float $bottom,
        public float $right,
        public float $sheetWidth,
        public float $sheetHeight,
    ) {}

    public function widthInches(): float
    {
        return ($this->right - $this->left) / self::PIXELS_PER_INCH;
    }

    public function heightInches(): float
    {
        return ($this->bottom - $this->top) / self::PIXELS_PER_INCH;
    }

    /**
     * Whether the picture has at least the given share of its sheet in width and in height; false for a sheet without a
     * size.
     */
    public function coversItsSheet(float $share): bool
    {
        return $this->sheetWidth > 0.0 && $this->sheetHeight > 0.0
            && $this->right - $this->left >= $share * $this->sheetWidth
            && $this->bottom - $this->top >= $share * $this->sheetHeight;
    }

    /**
     * The same picture on the page that is set upright; the page is as wide as the sheet is high.
     */
    public function turnedWith(PageTurn $turn): self
    {
        [$left, $top, $right, $bottom] = $turn->turnBox($this->left, $this->top, $this->right, $this->bottom);

        return new self($this->pageIndex, $top, $left, $bottom, $right, $this->sheetHeight, $this->sheetWidth);
    }
}
