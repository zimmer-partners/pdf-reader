<?php

declare(strict_types=1);

namespace PdfReader\Layout;

use PdfReader\Profile\Conventions;

/**
 * Measures where the text of a document stands on its pages: the top and the bottom edge (and the lateral edges) of the text,
 * separately for left-hand and right-hand pages.
 *
 * Everything above the top edge is a header, everything below the bottom edge is a footer, whatever its distance from the edge.
 * The analysis only coordinates three parts, each with its own rules and thresholds:
 *
 * - `RunningRowFinder` finds the running lines (headers, footers, page numbers) by the identity of their text, first, and they are cut
 *   from the rows before the frame is measured: they never count as text of the frame, never start a heading run and never widen the
 *   frame of the document. They are page furniture on pages without a frame too.
 * - `PageFrameMeasure` measures the frame of one page from the rows that are left (runs of text, body rows, footnote rows, edges).
 * - `DocumentFrameMeasure` groups the pages by their height, measures the frame of the document of each group and decides the frame
 *   every page takes (the envelope of the frame of the document and the frame measured on the page).
 *
 * The thresholds were tuned against the reference of frames (`tests/Corpus/frames.tsv`) and the 166 documents of bs-docs; every
 * constant names the page that justified it. The value of a constant is tuned on that real page; a test pins the rule, not the value.
 *
 * @internal Helper of the layout reader, not part of the public API.
 */
final class TextFrameAnalysis
{
    private readonly PageNumberForm $pageNumberForm;

    public function __construct(Conventions $conventions = new Conventions())
    {
        $this->pageNumberForm = new PageNumberForm($conventions);
    }

    /**
     * @param list<PageFragments> $pages
     */
    public function analyse(array $pages): TextFrames
    {
        $rowsOfPage = array_map(static fn(PageFragments $page): array => FragmentRows::of($page->fragments), $pages);
        $repeatedRowPositions = RepeatedRowPositions::ofPages($rowsOfPage);
        $footnoteRowFinder = new FootnoteRowFinder($repeatedRowPositions, $this->pageNumberForm);
        $documentStyle = BodyTextStyle::ofPages($pages);
        $pageFrameMeasure = new PageFrameMeasure($footnoteRowFinder, $repeatedRowPositions, $documentStyle, $this->pageNumberForm);
        $runningRowFinder = new RunningRowFinder($rowsOfPage, $documentStyle, $this->pageNumberForm);
        $runningRowsOfPage = [];
        $measuredFrameOfPage = [];

        foreach ($pages as $pageIndex => $page) {
            $runningRowsOfPage[] = $runningRowFinder->findOnPage($rowsOfPage[$pageIndex], $pageIndex);
            $rowsOfText = RunningRowFinder::cutMarkedRows($rowsOfPage[$pageIndex], $runningRowsOfPage[$pageIndex]);
            $measuredFrameOfPage[] = $pageFrameMeasure->measure($page, $rowsOfText);
        }

        $appliedFrameOfPage = new DocumentFrameMeasure()->decideFramesOfPages($pages, $measuredFrameOfPage);

        return TextFrames::ofPages($appliedFrameOfPage, $measuredFrameOfPage, $runningRowsOfPage);
    }
}
