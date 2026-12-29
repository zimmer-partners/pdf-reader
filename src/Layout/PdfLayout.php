<?php

declare(strict_types=1);

namespace PdfReader\Layout;

use PdfReader\Completeness\RemovedText;

/**
 * What poppler tells about a PDF: the lines of every page and the bookmarks (pdftohtml), the images (pdfimages) and the
 * areas of vector graphics with the places of the images and the drawn grids (pdftocairo), added with withImages(),
 * withVectorRegions(), withPlacedImages() and withDrawnGrids() because they come from separate calls. The page numbering scheme and the text frames come from the
 * layout reader; it is null for a layout that was built by hand.
 * Why the drawn rules of the pages could not be read, null when they were not needed or were read.
 * The column regions (per page the regions of the column analysis, a page of a spread has those of both halves) come from the
 * layout reader and are empty for a layout that was built by hand.
 * A page whose text is set sideways on its sheet stands here turned upright, with its turned size; $pageTurns says how.
 * The placed images are positions of the sheet as it is drawn, unlike the vector regions: neither turned with their page
 * nor checked against the scale of the text, because they are compared only with images of the same drawing. Whoever
 * compares them with text must do both first. The drawn grids are positions of the sheet too; a stage that compares them
 * with text turns them (DrawnGrid::turnedWith()) and checks the size of their sheet first.
 */
final readonly class PdfLayout
{
    /** A drawing whose page height differs more from the page of the text is drawn at another scale or turned. */

    /**
     * @param list<LayoutPage>   $pages
     * @param list<OutlineEntry> $outline
     * @param list<PdfImage>     $images
     * @param list<VectorRegion> $vectorRegions in the positions of the pages, on a turned page turned already;
     *                                          withVectorRegions() takes positions of the sheet instead, so the regions of
     *                                          a layout given back to it would be turned twice
     * @param list<list<Region>> $columnRegions by page index; empty for a layout without column analysis (built by hand)
     * @param list<RemovedText>  $removedTexts the texts the reader left out, in reading order of the pages, but for the
     *                                         rotated lines that rotatedWordsOfUprightPages() holds
     * @param list<int>          $emptiedPageIndexes the pages whose content withoutTheContentOfPages() took out (scan pages),
     *                                               by page index from 0, ascending; a paragraph does not go on over them
     * @param array<int, non-empty-list<RotatedWord>> $rotatedWords the words that run up or down, by page index, line by line
     *                                                              in reading order; the lines of the pages do not hold them.
     *                                                              Of a turned page only the words that it does not hold, in
     *                                                              pixels of its sheet and in no fixed order
     * @param array<int, WordBoxShortfall> $wordBoxShortfalls why the word boxes of a page with rotated text are missing, by
     *                                                        page index
     * @param array<int, PageTurn> $pageTurns how the pages whose text is set sideways on their sheet were turned upright,
     *                                        by page index; the page has its turned size already
     * @param array<int, string>   $pagesNotTurned the fault that kept a page with rotated text from being turned, by page
     *                                             index; the fault can come before it is known whether the text is set sideways
     * @param list<PlacedImage>    $placedImages the images that the drawings of the pages place, in positions of the sheet
     * @param list<DrawnGrid>      $drawnGrids   the grids that the drawings of the pages show, in positions of the sheet
     *
     * @internal the parameters and the properties $pageNumberingScheme, $textFrames, $columnRegions,
     *           $ruledLinesShortfall, $removedTexts, $emptiedPageIndexes, $rotatedWords, $wordBoxShortfalls,
     *           $pageTurns, $pagesNotTurned, $placedImages and $drawnGrids expose @internal types or meanings: they are not
     *           covered by semantic versioning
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
        public array $pageTurns = [],
        public array $pagesNotTurned = [],
        public array $placedImages = [],
        public array $drawnGrids = [],
    ) {}

    /**
     * The rotated words that the structuring still has to read or to list as removed. Those of a page that was turned, or
     * that could not be turned, are listed in $removedTexts already.
     *
     * @return array<int, non-empty-list<RotatedWord>> by page index
     *
     * @internal
     */
    public function rotatedWordsOfUprightPages(): array
    {
        return array_diff_key($this->rotatedWords, $this->pageTurns, $this->pagesNotTurned);
    }

    /**
     * @param list<PdfImage> $images
     */
    public function withImages(array $images): self
    {
        return new self($this->pages, $this->outline, $images, $this->vectorRegions, $this->pageNumberingScheme, $this->textFrames, $this->columnRegions, $this->ruledLinesShortfall, $this->removedTexts, $this->emptiedPageIndexes, $this->rotatedWords, $this->wordBoxShortfalls, $this->pageTurns, $this->pagesNotTurned, $this->placedImages, $this->drawnGrids);
    }

    /**
     * Keeps the regions that lie on a page of the layout drawn at the same scale as its text: positions of a drawing
     * and of the text can only be compared when the page heights agree (within 2 %).
     * A drawing shows the sheet as it is, so the regions of a turned page are turned like its text first.
     *
     * @param list<VectorRegion> $vectorRegions in the positions of the sheet
     */
    public function withVectorRegions(array $vectorRegions): self
    {
        $regionsOnThePages = array_map(function (VectorRegion $region): VectorRegion {
            $turn = $this->pageTurns[$region->pageIndex] ?? null;

            return $turn === null ? $region : $turn->turnRegion($region);
        }, $vectorRegions);
        $matching = array_values(array_filter($regionsOnThePages, function (VectorRegion $region): bool {
            $page = $this->pages[$region->pageIndex] ?? null;

            return $page !== null && $page->height > 0.0
                && abs($region->pageHeight - $page->height) <= PageRules::MAX_SHARE_OF_HEIGHT_DIFFERENCE_TO_THE_TEXT * $page->height;
        }));

        return new self($this->pages, $this->outline, $this->images, $matching, $this->pageNumberingScheme, $this->textFrames, $this->columnRegions, $this->ruledLinesShortfall, $this->removedTexts, $this->emptiedPageIndexes, $this->rotatedWords, $this->wordBoxShortfalls, $this->pageTurns, $this->pagesNotTurned, $this->placedImages, $this->drawnGrids);
    }

    /**
     * The images as the drawings of the pages place them; the layout keeps them as they are given (see the class).
     *
     * @param list<PlacedImage> $placedImages in the positions of the sheet
     *
     * @internal not covered by semantic versioning
     */
    public function withPlacedImages(array $placedImages): self
    {
        return new self($this->pages, $this->outline, $this->images, $this->vectorRegions, $this->pageNumberingScheme, $this->textFrames, $this->columnRegions, $this->ruledLinesShortfall, $this->removedTexts, $this->emptiedPageIndexes, $this->rotatedWords, $this->wordBoxShortfalls, $this->pageTurns, $this->pagesNotTurned, $placedImages, $this->drawnGrids);
    }

    /**
     * The grids that the drawings of the pages show; the layout keeps them as they are given, like the placed images.
     *
     * @param list<DrawnGrid> $drawnGrids in the positions of the sheet
     *
     * @internal not covered by semantic versioning
     */
    public function withDrawnGrids(array $drawnGrids): self
    {
        return new self($this->pages, $this->outline, $this->images, $this->vectorRegions, $this->pageNumberingScheme, $this->textFrames, $this->columnRegions, $this->ruledLinesShortfall, $this->removedTexts, $this->emptiedPageIndexes, $this->rotatedWords, $this->wordBoxShortfalls, $this->pageTurns, $this->pagesNotTurned, $this->placedImages, $drawnGrids);
    }

    /**
     * The same layout with nothing on the given pages: no lines, no images, no column regions, no rotated words, no word
     * box shortfall and no entries of the list of removed text there. The pages themselves stay (with their size), so page
     * indexes do not move. Used for scan pages, whose text comes from pdftotext instead; the image of a scan page is the
     * page itself, so it gives no hint. Vector regions, placed images, drawn grids, outline, page numbering scheme, text
     * frames, the rules shortfall and the turns of the pages (done or failed) stay: an emptied page keeps its turned size, so regions added
     * later are still turned. The pages are named in $emptiedPageIndexes, so that the structure stages know that text
     * stood there (a paragraph does not go on over them).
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

        return new self($pages, $this->outline, $images, $this->vectorRegions, $this->pageNumberingScheme, $this->textFrames, $columnRegions, $this->ruledLinesShortfall, $removedTexts, $emptiedPageIndexes, $rotatedWords, $wordBoxShortfalls, $this->pageTurns, $this->pagesNotTurned, $this->placedImages, $this->drawnGrids);
    }
}
