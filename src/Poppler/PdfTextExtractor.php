<?php

declare(strict_types=1);

namespace PdfReader\Poppler;

use PdfReader\Exception\TextExtractionFailedException;
use PdfReader\Layout\PdfImage;
use PdfReader\Layout\PdfLayout;
use PdfReader\Layout\VectorRegionScan;

/**
 * Reads the text, the layout, the images, the vector graphics and the page count of a PDF.
 *
 * Every method takes a time budget: a step gets no more time than is left of it. Without a budget only the step's own
 * limit applies. The search for vector graphics has a budget of its own and never fails: it finds fewer graphics.
 */
interface PdfTextExtractor
{
    /**
     * @throws TextExtractionFailedException
     */
    public function pageCount(string $pdf, ?TimeBudget $budget = null): int;

    /**
     * @return string the raw text, the pages separated by form feeds
     *
     * @throws TextExtractionFailedException
     */
    public function extractText(string $pdf, ?TimeBudget $budget = null): string;

    /**
     * @return PdfLayout the lines of every page with font size, bold and position, and the bookmarks
     *
     * @throws TextExtractionFailedException
     */
    public function extractLayout(string $pdf, ?TimeBudget $budget = null): PdfLayout;

    /**
     * @return list<PdfImage> the images of every page with size, resolution and object id (no image data); empty only
     *                        when the list was read and names no image
     *
     * @throws TextExtractionFailedException when the images cannot be listed; the document then gets no figure hints
     */
    public function extractImages(string $pdf, ?TimeBudget $budget = null): array;

    /**
     * The areas of the pages 1 to $pageCount where the PDF draws vector graphics, page by page until the budget is used
     * up; a page that cannot be read is skipped.
     */
    public function extractVectorRegions(string $pdf, int $pageCount, TimeBudget $budget): VectorRegionScan;
}
