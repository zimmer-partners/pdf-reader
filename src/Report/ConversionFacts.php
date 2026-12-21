<?php

declare(strict_types=1);

namespace PdfReader\Report;

use PdfReader\Structure\DocumentWithRemovedTexts;

/**
 * What a conversion knows at its end for the reading report: the path, why the plain text was taken, the plain text
 * of pdftotext, the pages that got it, and the document with its list of removed text.
 *
 * @internal Collected by PdfConverter, not part of the public API.
 */
final readonly class ConversionFacts
{
    /**
     * @param string|null $plainText      the text of pdftotext; null when it could not be read
     * @param list<int>   $plainTextPages the scan pages that got the plain text (layout path); empty on the plain path,
     *                                    where every page did
     */
    private function __construct(
        public ReadingPath $path,
        public ?FallbackCause $fallbackCause,
        public ?string $plainText,
        public array $plainTextPages,
        public DocumentWithRemovedTexts $document,
    ) {}

    /**
     * @param list<int> $scanPages the scan pages that got the plain text
     */
    public static function ofTheLayout(DocumentWithRemovedTexts $document, ?string $plainText, array $scanPages): self
    {
        return new self(ReadingPath::Layout, null, $plainText, $scanPages, $document);
    }

    public static function ofThePlainText(DocumentWithRemovedTexts $document, string $plainText, FallbackCause $cause): self
    {
        return new self(ReadingPath::PlainText, $cause, $plainText, [], $document);
    }

    /**
     * The report of these facts with the outcome of the word check.
     *
     * @param int $pageCount the pages of the PDF
     */
    public function reportWith(WordCheckOutcome $outcome, int $pageCount): ReadingReport
    {
        $plainTextPages = $this->path === ReadingPath::PlainText ? range(1, max(1, $pageCount)) : $this->plainTextPages;

        return new ReadingReport($this->path, $this->fallbackCause, max(1, $pageCount), $plainTextPages, $outcome->wordCheck, $outcome->uncheckedCause);
    }

    /**
     * The report of a check whose report could not be built: no word check and on the layout path no plain text pages
     * (they may be the fault, a scan page beyond the page count). Cannot throw: the path and the fallback cause agree by
     * the factories of these facts, the page count is at least 1 and the plain path names every page.
     *
     * @param int $pageCount the pages of the PDF
     */
    public function reportOfAFailedCheck(int $pageCount): ReadingReport
    {
        $pageCount = max(1, $pageCount);
        $plainTextPages = $this->path === ReadingPath::PlainText ? range(1, $pageCount) : [];

        return new ReadingReport($this->path, $this->fallbackCause, $pageCount, $plainTextPages, null, UncheckedCause::CheckFailed);
    }
}
