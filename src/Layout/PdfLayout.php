<?php

declare(strict_types=1);

namespace PdfReader\Layout;

/**
 * What poppler tells about a PDF: the lines of every page and the bookmarks (pdftohtml), the images (pdfimages) and the
 * areas of vector graphics (pdftocairo), the last two added with withImages() and withVectorRegions() because they come
 * from separate calls. The page numbering scheme and the text frames come from the layout reader; it is null for a layout that was built by hand.
 */
final readonly class PdfLayout
{
    /** A drawing whose page height differs more from the page of the text is drawn at another scale or turned. */
    private const MAX_PAGE_HEIGHT_DIFFERENCE = 0.02;

    /**
     * @param list<LayoutPage>   $pages
     * @param list<OutlineEntry> $outline
     * @param list<PdfImage>     $images
     * @param list<VectorRegion> $vectorRegions
     *
     * @internal the parameters and the properties $pageNumberingScheme and $textFrames expose @internal types: they are not covered by semantic versioning
     */
    public function __construct(
        public array $pages,
        public array $outline = [],
        public array $images = [],
        public array $vectorRegions = [],
        public ?PageNumberingScheme $pageNumberingScheme = null,
        public ?TextFrames $textFrames = null,
    ) {}

    /**
     * @param list<PdfImage> $images
     */
    public function withImages(array $images): self
    {
        return new self($this->pages, $this->outline, $images, $this->vectorRegions, $this->pageNumberingScheme, $this->textFrames);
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
                && abs($region->pageHeight - $page->height) <= self::MAX_PAGE_HEIGHT_DIFFERENCE * $page->height;
        }));

        return new self($this->pages, $this->outline, $this->images, $matching, $this->pageNumberingScheme, $this->textFrames);
    }
}
