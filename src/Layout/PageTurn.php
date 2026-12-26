<?php

declare(strict_types=1);

namespace PdfReader\Layout;

/**
 * The quarter turn that sets a page upright whose text runs sideways on its sheet: the one place of this geometry. The
 * turned page is as wide as the sheet is high. Positions are pdftohtml pixels from the upper left corner of the sheet,
 * or of the turned page once they are turned.
 *
 * The direction is the one of the text on the sheet. TextDirection knows the two quarter turns only, so every direction
 * is a valid turn. A sheet without a size is refused here, so that no turn fails later.
 *
 * @internal Helper of the layout reader, not part of the public API.
 */
final readonly class PageTurn
{
    public function __construct(
        public TextDirection $direction,
        public float $sheetWidth,
        public float $sheetHeight,
    ) {
        if (!self::isASize($sheetWidth) || !self::isASize($sheetHeight)) {
            throw new \InvalidArgumentException(sprintf(
                'A sheet to turn has a finite width and height above 0, not %F x %F.',
                $sheetWidth,
                $sheetHeight,
            ));
        }
    }

    public function pageWidth(): float
    {
        return $this->sheetHeight;
    }

    public function pageHeight(): float
    {
        return $this->sheetWidth;
    }

    /**
     * @return array{float, float, float, float} left, top, right and bottom on the turned page
     */
    public function turnBox(float $left, float $top, float $right, float $bottom): array
    {
        return match ($this->direction) {
            TextDirection::QuarterTurnLeft => [$this->sheetHeight - $bottom, $left, $this->sheetHeight - $top, $right],
            TextDirection::QuarterTurnRight => [$top, $this->sheetWidth - $right, $bottom, $this->sheetWidth - $left],
        };
    }

    /**
     * A horizontal line becomes a vertical one and the reverse.
     */
    public function turnRuledLine(RuledLine $line): RuledLine
    {
        if ($line->isHorizontal) {
            [$left, $top, , $bottom] = $this->turnBox($line->start, $line->position, $line->end, $line->position);

            return new RuledLine(false, $left, $top, $bottom);
        }

        [$left, $top, $right] = $this->turnBox($line->position, $line->start, $line->position, $line->end);

        return new RuledLine(true, $top, $left, $right);
    }

    public function turnRules(PageRules $rules): PageRules
    {
        return new PageRules(
            $this->turnedHeightOfDrawing($rules->pageHeight),
            array_map($this->turnRuledLine(...), $rules->lines),
            array_map($this->turnRegion(...), $rules->graphics),
        );
    }

    public function turnRegion(VectorRegion $region): VectorRegion
    {
        [$left, $top, $right, $bottom] = $this->turnBox($region->left, $region->top, $region->right, $region->bottom);

        return new VectorRegion(
            pageIndex: $region->pageIndex,
            top: $top,
            left: $left,
            bottom: $bottom,
            right: $right,
            pathCount: $region->pathCount,
            pageHeight: $this->turnedHeightOfDrawing($region->pageHeight),
            rasterOnly: $region->rasterOnly,
            backgroundBoxes: array_map($this->turnBackgroundBox(...), $region->backgroundBoxes),
            isJoinedByConnectors: $region->isJoinedByConnectors,
        );
    }

    /**
     * @param array{top: float, left: float, bottom: float, right: float} $box
     *
     * @return array{top: float, left: float, bottom: float, right: float}
     */
    private function turnBackgroundBox(array $box): array
    {
        [$left, $top, $right, $bottom] = $this->turnBox($box['left'], $box['top'], $box['right'], $box['bottom']);

        return ['top' => $top, 'left' => $left, 'bottom' => $bottom, 'right' => $right];
    }

    /**
     * Keeps the ratio of the drawing to the sheet, so that a drawing at another scale than its sheet is still told apart
     * by its height on the turned page. The plain width of the sheet would hide the difference.
     */
    private function turnedHeightOfDrawing(float $drawingHeight): float
    {
        return $drawingHeight * $this->sheetWidth / $this->sheetHeight;
    }

    private static function isASize(float $length): bool
    {
        return is_finite($length) && $length > 0.0;
    }
}
