<?php

declare(strict_types=1);

namespace PdfReader\Layout;

/**
 * Measures the frame of the document from the frames measured on its pages, and decides the frame every page takes.
 *
 * The pages are grouped by their height (a page belongs to the group of the first page whose height it equals within 2 %); every group
 * with at least three measured pages of a parity has a document frame of its own (a landscape page among portrait pages is measured
 * against the other landscape pages). The frame of a page is the envelope of the frame of the document and the frame measured on the
 * page: a page may widen the frame of the document, never cut it. A page in a group with fewer measured pages takes only its own
 * measure, or no frame.
 *
 * @internal Helper of the text frame analysis, not part of the public API.
 */
final readonly class DocumentFrameMeasure
{
    /** The document has a frame only if at least this many pages (of one parity, else of all) have enough body text (a letter of two pages has none). */
    private const MIN_PAGES_FOR_DOCUMENT_FRAME = 3;

    /**
     * A page counts as a full page for the frame of the document if its text is at least this share as high as the highest
     * page text (the last page of a letter or a signature page is shorter; 26.1078.02 and 26.0555.01 p8 of bs-docs).
     */
    private const FULL_PAGE_SHARE = 0.8;

    /** A page belongs to the group of pages of one height if its height differs by at most this share from the first page of the group. */
    private const PAGE_HEIGHT_TOLERANCE_SHARE = 0.02;

    /**
     * @param list<PageFragments> $pages
     * @param list<?PageFrame> $measuredFrameOfPage the frame measured on each page; null if the page has too little body text
     *
     * @return list<?PageFrame> the frame each page takes
     */
    public function decideFramesOfPages(array $pages, array $measuredFrameOfPage): array
    {
        $groupOfPage = $this->groupPagesByHeight($pages);
        $documentFrameOfGroup = $this->measureDocumentFrameOfEachGroup($measuredFrameOfPage, $groupOfPage);
        $appliedFrameOfPage = [];

        foreach (array_keys($pages) as $pageIndex) {
            $appliedFrameOfPage[] = $this->decideFrameOfPage(
                $measuredFrameOfPage[$pageIndex],
                $documentFrameOfGroup[$groupOfPage[$pageIndex]][$pageIndex % 2] ?? null,
            );
        }

        return $appliedFrameOfPage;
    }

    /**
     * A page of a group that has no document frame (fewer than three measured pages of its height) takes only its own measure.
     */
    private function decideFrameOfPage(?PageFrame $measuredFrame, ?PageFrame $documentFrame): ?PageFrame
    {
        if ($documentFrame === null) {
            return $measuredFrame;
        }

        return $measuredFrame === null ? $documentFrame : $this->buildEnvelope($documentFrame, $measuredFrame);
    }

    private function buildEnvelope(PageFrame $documentFrame, PageFrame $pageFrame): PageFrame
    {
        return new PageFrame(
            top: min($documentFrame->top, $pageFrame->top),
            bodyBottom: max($documentFrame->bodyBottom, $pageFrame->bodyBottom),
            textBottom: max($documentFrame->textBottom, $pageFrame->textBottom),
            left: min($documentFrame->left, $pageFrame->left),
            right: max($documentFrame->right, $pageFrame->right),
            bodyLineHeight: $pageFrame->bodyLineHeight,
        );
    }

    /**
     * @param list<?PageFrame> $measuredFrameOfPage
     * @param list<int> $groupOfPage
     *
     * @return array<int, array{?PageFrame, ?PageFrame}> by group, the document frame of the even and of the odd page indexes
     */
    private function measureDocumentFrameOfEachGroup(array $measuredFrameOfPage, array $groupOfPage): array
    {
        $framesOfGroupAndParity = [];
        $allFramesOfGroup = [];

        foreach ($measuredFrameOfPage as $pageIndex => $frame) {
            if ($frame !== null) {
                $framesOfGroupAndParity[$groupOfPage[$pageIndex]][$pageIndex % 2][] = $frame;
                $allFramesOfGroup[$groupOfPage[$pageIndex]][] = $frame;
            }
        }

        $documentFrameOfGroup = [];

        foreach ($allFramesOfGroup as $group => $allFrames) {
            $documentFrameOfGroup[$group] = count($allFrames) < self::MIN_PAGES_FOR_DOCUMENT_FRAME
                ? [null, null]
                : [
                    $this->takeMedianFrame($this->chooseFramesOfDocumentFrame($framesOfGroupAndParity[$group][0] ?? [], $allFrames)),
                    $this->takeMedianFrame($this->chooseFramesOfDocumentFrame($framesOfGroupAndParity[$group][1] ?? [], $allFrames)),
                ];
        }

        return $documentFrameOfGroup;
    }

    /**
     * The full pages of the parity, if there are enough; else all pages of the parity (a letter of few pages: the first page with
     * its letterhead must not set the frame alone); else the full pages of all pages, else all.
     *
     * @param list<PageFrame> $framesOfParity
     * @param non-empty-list<PageFrame> $allFrames
     *
     * @return non-empty-list<PageFrame>
     */
    private function chooseFramesOfDocumentFrame(array $framesOfParity, array $allFrames): array
    {
        if (count($framesOfParity) >= self::MIN_PAGES_FOR_DOCUMENT_FRAME) {
            $fullFrames = $this->keepFullPages($framesOfParity);

            return count($fullFrames) >= self::MIN_PAGES_FOR_DOCUMENT_FRAME ? $fullFrames : $framesOfParity;
        }

        $fullFrames = $this->keepFullPages($allFrames);

        return count($fullFrames) >= self::MIN_PAGES_FOR_DOCUMENT_FRAME ? $fullFrames : $allFrames;
    }

    /**
     * The last page of a letter or a signature page ends high up and would pull the bottom edge of the document frame up.
     *
     * @param non-empty-list<PageFrame> $frames
     *
     * @return non-empty-list<PageFrame> the frames whose text is at least the full page share of the highest text high
     */
    private function keepFullPages(array $frames): array
    {
        $heights = array_map(static fn(PageFrame $frame): float => $frame->textBottom - $frame->top, $frames);
        $minHeight = self::FULL_PAGE_SHARE * max($heights);
        $fullFrames = array_values(array_filter($frames, static fn(PageFrame $frame): bool => $frame->textBottom - $frame->top >= $minHeight));

        return $fullFrames === [] ? $frames : $fullFrames;
    }

    /**
     * @param non-empty-list<PageFrame> $frames
     */
    private function takeMedianFrame(array $frames): PageFrame
    {
        return new PageFrame(
            top: Median::of(array_map(static fn(PageFrame $frame): float => $frame->top, $frames)),
            bodyBottom: Median::of(array_map(static fn(PageFrame $frame): float => $frame->bodyBottom, $frames)),
            textBottom: Median::of(array_map(static fn(PageFrame $frame): float => $frame->textBottom, $frames)),
            left: Median::of(array_map(static fn(PageFrame $frame): float => $frame->left, $frames)),
            right: Median::of(array_map(static fn(PageFrame $frame): float => $frame->right, $frames)),
            bodyLineHeight: Median::of(array_map(static fn(PageFrame $frame): float => $frame->bodyLineHeight, $frames)),
        );
    }

    /**
     * Pages of one height (within the tolerance) form a group: the A4 pages of one report differ by 1 pixel, a landscape page by
     * 30 %. Every group with enough pages gets a frame of its own.
     *
     * @param list<PageFragments> $pages
     *
     * @return list<int> the group of every page
     */
    private function groupPagesByHeight(array $pages): array
    {
        $heightOfGroup = [];
        $groupOfPage = [];

        foreach ($pages as $page) {
            $group = array_find_key($heightOfGroup, fn(float $height): bool => abs($page->height - $height) <= self::PAGE_HEIGHT_TOLERANCE_SHARE * $height);

            if ($group === null) {
                $group = count($heightOfGroup);
                $heightOfGroup[$group] = $page->height;
            }

            $groupOfPage[] = $group;
        }

        return $groupOfPage;
    }
}
