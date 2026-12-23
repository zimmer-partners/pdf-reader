<?php

declare(strict_types=1);

namespace PdfReader\Layout;

use PdfReader\Completeness\RemovedText;

/**
 * What poppler tells about a PDF: the lines of every page and the bookmarks (pdftohtml), the images (pdfimages) and the
 * areas of vector graphics (pdftocairo), the last two added with withImages() and withVectorRegions() because they come
 * from separate calls. The page numbering scheme and the text frames come from the layout reader; it is null for a layout that was built by hand.
 * Why the drawn rules of the pages could not be read, null when they were not needed or were read.
 * The column regions (per page the regions of the column analysis, a page of a spread has those of both halves) come from the
 * layout reader and are empty for a layout that was built by hand.
 */
final readonly class PdfLayout
{
    /** A drawing whose page height differs more from the page of the text is drawn at another scale or turned. */

    /**
     * @param list<LayoutPage>   $pages
     * @param list<OutlineEntry> $outline
     * @param list<PdfImage>     $images
     * @param list<VectorRegion> $vectorRegions
     * @param list<list<Region>> $columnRegions by page index; empty for a layout without column analysis (built by hand)
     * @param list<RemovedText>  $removedTexts the texts the reader left out, in reading order of the pages
     * @param list<int>          $emptiedPageIndexes the pages whose content withoutTheContentOfPages() took out (scan pages),
     *                                               by page index from 0, ascending; a paragraph does not go on over them
     * @param array<int, non-empty-list<RotatedWord>> $rotatedWords the words that run up or down, by page index, line by line
     *                                                              in reading order; the lines of the pages do not hold them
     * @param array<int, WordBoxShortfall> $wordBoxShortfalls why the word boxes of a page with rotated text are missing, by
     *                                                        page index
     *
     * @internal the parameters and the properties $pageNumberingScheme, $textFrames, $columnRegions,
     *           $ruledLinesShortfall, $removedTexts, $emptiedPageIndexes, $rotatedWords and $wordBoxShortfalls expose
     *           @internal types or meanings: they are not covered by semantic versioning
     */
    public function __construct(
        public array $pages,
        public array $outline = [],
        public array $images = [],
        public array $vectorRegions = [],
        public ?PageNumberingScheme $pageNumberingScheme = null,
        public ?TextFrames $textFrames = null,
        public array $columnRegions = [],
        public ?RulesShortfall $ruledLinesShortfall = null,
        public array $removedTexts = [],
        public array $emptiedPageIndexes = [],
        public array $rotatedWords = [],
        public array $wordBoxShortfalls = [],
    ) {}

    /**
     * @param list<PdfImage> $images
     */
    public function withImages(array $images): self
    {
        return new self($this->pages, $this->outline, $images, $this->vectorRegions, $this->pageNumberingScheme, $this->textFrames, $this->columnRegions, $this->ruledLinesShortfall, $this->removedTexts, $this->emptiedPageIndexes, $this->rotatedWords, $this->wordBoxShortfalls);
    }

    /**
     * Keeps the regions that lie on a page of the layout drawn at the same scale as its text: positions of a drawing
     * and of the text can only be compared when the page heights agree (within 2 %).
     *
     * @param list<VectorRegion> $vectorRegions
     */
    public function withVectorRegions(array $vectorRegions): self
    {
        $matching = array_values(array_filter($vectorRegions, function (VectorRegion $region): bool {
            $page = $this->pages[$region->pageIndex] ?? null;

            return $page !== null && $page->height > 0.0
                && abs($region->pageHeight - $page->height) <= PageRules::MAX_SHARE_OF_HEIGHT_DIFFERENCE_TO_THE_TEXT * $page->height;
        }));

        return new self($this->pages, $this->outline, $this->images, $matching, $this->pageNumberingScheme, $this->textFrames, $this->columnRegions, $this->ruledLinesShortfall, $this->removedTexts, $this->emptiedPageIndexes, $this->rotatedWords, $this->wordBoxShortfalls);
    }

    /**
     * The same layout with nothing on the given pages: no lines, no images, no column regions, no rotated words, no word
     * box shortfall and no entries of the list of removed text there. The pages themselves stay (with their size), so page
     * indexes do not move. Used for scan pages, whose text comes from pdftotext instead; the image of a scan page is the
     * page itself, so it gives no hint. Vector regions, outline, page numbering scheme, text frames and the rules
     * shortfall stay. The pages are named in $emptiedPageIndexes, so that the structure stages know that text stood there
     * (a paragraph does not go on over them).
     *
     * The vector regions of an emptied page stay on purpose, so a graphic hint beside the scan text is possible in
     * principle. The measure of the four corpora (2026-12-21) found none: vector regions on scan pages stand only in
     * three private documents, each nearly the size of the page (the frames of a scanned form), and give no hint. No
     * rule drops them without such a case.
     *
     * @param list<int> $pdfPages from 1
     *
     * @internal
     */
    public function withoutTheContentOfPages(array $pdfPages): self
    {
        if ($pdfPages === []) {
            return $this;
        }

        $isEmptied = static fn(int $pdfPage): bool => in_array($pdfPage, $pdfPages, true);
        $pages = array_map(
            static fn(LayoutPage $page, int $pageIndex): LayoutPage => $isEmptied($pageIndex + 1) ? new LayoutPage($page->height, [], $page->width) : $page,
            $this->pages,
            array_keys($this->pages),
        );
        $columnRegions = array_map(
            static fn(array $regions, int $pageIndex): array => $isEmptied($pageIndex + 1) ? [] : $regions,
            $this->columnRegions,
            array_keys($this->columnRegions),
        );
        $images = array_values(array_filter($this->images, static fn(PdfImage $image): bool => !$isEmptied($image->page)));
        $removedTexts = array_values(array_filter($this->removedTexts, static fn(RemovedText $removed): bool => !$isEmptied($removed->pdfPage)));
        $rotatedWords = array_filter($this->rotatedWords, static fn(int $pageIndex): bool => !$isEmptied($pageIndex + 1), ARRAY_FILTER_USE_KEY);
        $wordBoxShortfalls = array_filter($this->wordBoxShortfalls, static fn(int $pageIndex): bool => !$isEmptied($pageIndex + 1), ARRAY_FILTER_USE_KEY);
        $emptiedPageIndexes = array_values(array_unique([...$this->emptiedPageIndexes, ...array_map(static fn(int $pdfPage): int => $pdfPage - 1, $pdfPages)]));
        sort($emptiedPageIndexes);

        return new self($pages, $this->outline, $images, $this->vectorRegions, $this->pageNumberingScheme, $this->textFrames, $columnRegions, $this->ruledLinesShortfall, $removedTexts, $emptiedPageIndexes, $rotatedWords, $wordBoxShortfalls);
    }
}
