<?php

declare(strict_types=1);

namespace PdfReader\Layout;

/**
 * The result of the text frame analysis: for every page the frame that applies to it (its own or the frame of the document)
 * and, separately, the frame that was measured on the page itself. Answers whether a line lies above the text (header zone),
 * below it (footer zone) or among the footnotes under the body text.
 *
 * No frame means no zone: every question about a page without a frame is answered with false.
 *
 * @internal Helper of the layout reader and the structure stages, not part of the public API.
 */
final readonly class TextFrames
{
    /**
     * @param list<?PageFrame> $appliedFrameOfPage by page index; null = the page has no frame
     * @param list<?PageFrame> $measuredFrameOfPage by page index; the frame measured on the page itself, null for a page with too little body text
     */
    private function __construct(
        private array $appliedFrameOfPage,
        private array $measuredFrameOfPage,
    ) {}

    /**
     * @param list<?PageFrame> $appliedFrameOfPage by page index; null = the page has no frame
     * @param list<?PageFrame> $measuredFrameOfPage by page index; only a page in this list has a footnote area
     */
    public static function ofPages(array $appliedFrameOfPage, array $measuredFrameOfPage = []): self
    {
        return new self($appliedFrameOfPage, $measuredFrameOfPage);
    }

    public function hasFrame(int $pageIndex): bool
    {
        return $this->frameOfPage($pageIndex) !== null;
    }

    public function frameOfPage(int $pageIndex): ?PageFrame
    {
        return $this->appliedFrameOfPage[$pageIndex] ?? null;
    }

    /**
     * @return ?PageFrame the frame measured on the page itself; null for a page with too little body text, which takes the frame of the document
     */
    public function measuredFrameOfPage(int $pageIndex): ?PageFrame
    {
        return $this->measuredFrameOfPage[$pageIndex] ?? null;
    }

    public function isInHeaderZone(int $pageIndex, float $lineTop, float $lineHeight): bool
    {
        $frame = $this->frameOfPage($pageIndex);

        return $frame !== null && self::centerOf($lineTop, $lineHeight) < $frame->top;
    }

    public function isInFooterZone(int $pageIndex, float $lineTop, float $lineHeight): bool
    {
        $frame = $this->frameOfPage($pageIndex);

        return $frame !== null && self::centerOf($lineTop, $lineHeight) > $frame->textBottom;
    }

    /**
     * Only the frame measured on the page itself knows its footnotes; a page that takes the frame of the document has none.
     */
    public function isInFootnoteArea(int $pageIndex, float $lineTop, float $lineHeight): bool
    {
        $frame = $this->measuredFrameOfPage[$pageIndex] ?? null;

        if ($frame === null || $this->frameOfPage($pageIndex) === null) {
            return false;
        }

        $center = self::centerOf($lineTop, $lineHeight);

        return $center > $frame->bodyBottom && $center <= $frame->textBottom;
    }

    private static function centerOf(float $lineTop, float $lineHeight): float
    {
        return $lineTop + $lineHeight / 2;
    }
}
