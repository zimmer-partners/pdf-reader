<?php

declare(strict_types=1);

namespace PdfReader\Structure;

use PdfReader\Completeness\ScanPages;
use PdfReader\Layout\PdfLayout;

/**
 * The two steps that give the scan pages of a layout the plain text of pdftotext: take their content out of the layout
 * before it is structured, and put their reflowed text into the structured document. PlainTextOfScanPages is the only
 * reading; the interface lets a test make either step fail inside PdfConverter.
 *
 * @internal Part of the conversion, not part of the public API.
 */
interface ScanPageReading
{
    /**
     * The layout without the content of its scan pages, and the scan pages.
     *
     * @param string $plainText the text of pdftotext, the pages separated by form feeds
     *
     * @return array{PdfLayout, ScanPages}
     */
    public function withoutTheScanPages(PdfLayout $layout, string $plainText): array;

    /**
     * The structured document with the plain text of its scan pages, and its list of removed text followed by the
     * entries of the reflow of the scan pages (page numbers, running lines).
     */
    public function withTheScanPages(DocumentWithRemovedTexts $document, ScanPages $scanPages): DocumentWithRemovedTexts;
}
