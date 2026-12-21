<?php

declare(strict_types=1);

namespace PdfReader\Structure;

use PdfReader\Layout\TextFrames;

/**
 * Whether a line stands in the header or footer zone of its page: above or below the text frame of the draft, where page
 * numbers and running headers stand. A draft without frames has no zones.
 *
 * @internal Helper of the structure stages, not part of the public API.
 */
final readonly class ZoneOfLine
{
    /** A line that reaches this far beyond a side of the frame is outside it (the measured edges are rounded). */
    private const SIDE_TOLERANCE_PIXELS = 4.0;

    private function __construct(private ?TextFrames $textFrames) {}

    public static function of(StructureDraft $draft): self
    {
        return new self($draft->textFrames);
    }

    public function contains(FlowItem $item): bool
    {
        return $this->isInHeader($item) || $this->isInFooter($item);
    }

    public function isInHeader(FlowItem $item): bool
    {
        $line = $item->line;

        return $line !== null && $this->textFrames?->isInHeaderZone($item->pageIndex, $line->top, $line->height) === true;
    }

    public function isInFooter(FlowItem $item): bool
    {
        $line = $item->line;

        return $line !== null && $this->textFrames?->isInFooterZone($item->pageIndex, $line->top, $line->height) === true;
    }

    /**
     * The line stands outside the text frame of its page: in the header or footer zone, or reaching out of a side of the
     * frame by more than a rounding error.
     */
    public function isOutsideTheFrame(FlowItem $item): bool
    {
        $line = $item->line;
        $frame = $this->textFrames?->frameOfPage($item->pageIndex);
        if ($line === null || $frame === null) {
            return false;
        }

        return $this->contains($item) || $line->left < $frame->left - self::SIDE_TOLERANCE_PIXELS || $line->right > $frame->right + self::SIDE_TOLERANCE_PIXELS;
    }

    /**
     * The line is a page number in the outermost row of its page (found by the text frame analysis through the forms of the conventions).
     */
    public function isRunningPageNumber(FlowItem $item): bool
    {
        $line = $item->line;

        return $line !== null && $this->textFrames?->isRunningPageNumber($item->pageIndex, $line->top, $line->height) === true;
    }
}
