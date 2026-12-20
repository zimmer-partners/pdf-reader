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
     *
     * @internal the parameters and the properties $pageNumberingScheme, $textFrames, $columnRegions,
     *           $ruledLinesShortfall and $removedTexts expose @internal types: they are not covered by semantic versioning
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
    ) {}

    /**
     * @param list<PdfImage> $images
     */
    public function withImages(array $images): self
    {
        return new self($this->pages, $this->outline, $images, $this->vectorRegions, $this->pageNumberingScheme, $this->textFrames, $this->columnRegions, $this->ruledLinesShortfall, $this->removedTexts);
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

        return new self($this->pages, $this->outline, $this->images, $matching, $this->pageNumberingScheme, $this->textFrames, $this->columnRegions, $this->ruledLinesShortfall, $this->removedTexts);
    }
}
