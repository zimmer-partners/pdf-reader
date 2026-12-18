<?php

declare(strict_types=1);

namespace PdfReader\Layout;

/**
 * The result of the text frame analysis: for every page the frame that applies to it (its own or the frame of the document)
 * and, separately, the frame that was measured on the page itself. Answers whether a line lies above the text (header zone),
 * below it (footer zone) or among the footnotes under the body text.
 *
 * A page without a frame has no zone of its own: the header and footer zone of such a page are only the running lines found by the
 * identity of their text (`RunningRows`, see the marks of the page); the footnote area of a page without a measured frame is always false.
 *
 * @internal Helper of the layout reader and the structure stages, not part of the public API.
 */
final readonly class TextFrames
{
    /**
     * @param list<?PageFrame> $appliedFrameOfPage by page index; null = the page has no frame
     * @param list<?PageFrame> $measuredFrameOfPage by page index; the frame measured on the page itself, null for a page with too little body text
     * @param list<list<RunningRowMark>> $runningRowsOfPage by page index; the running lines found by the identity of their text, which are page furniture whether the page has a frame or not
     */
    private function __construct(
        private array $appliedFrameOfPage,
        private array $measuredFrameOfPage,
        private array $runningRowsOfPage,
    ) {}

    /**
     * @param list<?PageFrame> $appliedFrameOfPage by page index; null = the page has no frame
     * @param list<?PageFrame> $measuredFrameOfPage by page index; only a page in this list has a footnote area
     * @param list<list<RunningRowMark>> $runningRowsOfPage by page index
     */
    public static function ofPages(array $appliedFrameOfPage, array $measuredFrameOfPage = [], array $runningRowsOfPage = []): self
    {
        return new self($appliedFrameOfPage, $measuredFrameOfPage, $runningRowsOfPage);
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

    /**
     * Above the text, or a running header of the page (found by the identity of its text, also on a page without a frame).
     */
    public function isInHeaderZone(int $pageIndex, float $lineTop, float $lineHeight): bool
    {
        $frame = $this->frameOfPage($pageIndex);
        $center = self::centerOf($lineTop, $lineHeight);

        return ($frame !== null && $center < $frame->top) || $this->isRunningRow($pageIndex, $center, FrameEdge::Top);
    }

    /**
     * Below the text, or a running footer of the page (found by the identity of its text, also on a page without a frame).
     */
    public function isInFooterZone(int $pageIndex, float $lineTop, float $lineHeight): bool
    {
        $frame = $this->frameOfPage($pageIndex);
        $center = self::centerOf($lineTop, $lineHeight);

        return ($frame !== null && $center > $frame->textBottom) || $this->isRunningRow($pageIndex, $center, FrameEdge::Bottom);
    }

    /**
     * A running line that is a page number (the outermost row of the page, read by the forms of the conventions).
     */
    public function isRunningPageNumber(int $pageIndex, float $lineTop, float $lineHeight): bool
    {
        $center = self::centerOf($lineTop, $lineHeight);

        return array_any($this->runningRowsOfPage[$pageIndex] ?? [], static fn(RunningRowMark $mark): bool => $mark->isPageNumber && $mark->contains($center));
    }

    private function isRunningRow(int $pageIndex, float $center, FrameEdge $edge): bool
    {
        return array_any($this->runningRowsOfPage[$pageIndex] ?? [], static fn(RunningRowMark $mark): bool => $mark->edge === $edge && $mark->contains($center));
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
