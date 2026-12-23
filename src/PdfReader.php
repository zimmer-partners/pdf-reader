<?php

declare(strict_types=1);

namespace PdfReader;

use PdfReader\Cache\CacheKey;
use PdfReader\Cache\ParseCache;
use PdfReader\Document\Document;
use PdfReader\Exception\NoTextException;
use PdfReader\Exception\PdfFileNotReadableException;
use PdfReader\Exception\TextExtractionFailedException;
use PdfReader\Exception\TooManyPagesException;
use PdfReader\Poppler\PdfTextExtractor;
use PdfReader\Poppler\PopplerPdfTextExtractor;
use PdfReader\Poppler\TimeBudget;
use PdfReader\Profile\Profile;
use PdfReader\Render\Renderer;

/**
 * The entry point of the library: turns a PDF into a Document with the stages of a profile and a Document into text
 * with a Renderer.
 *
 * Only a Document is cached, keyed by the bytes of the PDF and the profile. A refused PDF (too many pages, no text) or
 * a failed conversion is not remembered: a project that wants to remember "too long" or "scan" keeps its own note.
 * A document whose drawn rules were not read in time or because a program failed is answered but not cached either: the
 * next call may read them. Rules that no reading gets (a drawing over a limit, a damaged one) do not keep it out. The
 * same holds for the word boxes of a page with rotated text, and for the plain text beside the layout.
 */
final readonly class PdfReader
{
    private PdfConverter $converter;

    private PdfTextExtractor $extractor;

    /**
     * Without an extractor, the poppler extractor is built from `$settings->popplerLimits`; a passed extractor keeps
     * its own limits.
     */
    public function __construct(
        private Profile $profile,
        private ReaderSettings $settings = new ReaderSettings(),
        private ?ParseCache $cache = null,
        ?PdfTextExtractor $extractor = null,
    ) {
        $this->extractor = $extractor ?? PopplerPdfTextExtractor::forLimits($settings->popplerLimits, $profile->conventions);
        $this->converter = new PdfConverter($profile, $this->extractor, $settings);
    }

    /**
     * Looks the PDF up in the cache and, when it is not there, counts its pages. Converting is left to
     * OpenedPdf::parseDocument(), so that a page can be started between the two steps. The time budget of the
     * conversion starts here.
     *
     * A document found in the cache is answered before the page limit is checked: readers with different limits that
     * share a cache directory see each other's documents.
     *
     * @throws TooManyPagesException         when the PDF has more pages than the settings allow
     * @throws TextExtractionFailedException when the pages cannot be counted
     */
    public function openPdf(string $pdf): OpenedPdf
    {
        $key = $this->cache === null ? null : CacheKey::forPdfAndProfile($pdf, $this->profile);
        $cachedDocument = $key === null ? null : $this->cache->findDocument($key);

        if ($cachedDocument !== null) {
            return new OpenedPdf(null, $cachedDocument, null);
        }

        $budget = TimeBudget::startingNow($this->settings->conversionBudgetSeconds, $this->settings->clock);
        $pageCount = $this->extractor->pageCount($pdf, $budget);

        if ($pageCount > $this->settings->maxPages) {
            throw new TooManyPagesException($pageCount, $this->settings->maxPages);
        }

        return new OpenedPdf($pageCount, null, $this->buildConversion($pdf, $pageCount, $budget, $key));
    }

    /**
     * @throws TooManyPagesException
     * @throws NoTextException
     * @throws TextExtractionFailedException
     */
    public function parsePdf(string $pdf): Document
    {
        return $this->openPdf($pdf)->parseDocument();
    }

    /**
     * @throws PdfFileNotReadableException when the file is missing, cannot be read or is larger than the settings allow
     * @throws TooManyPagesException
     * @throws NoTextException
     * @throws TextExtractionFailedException
     */
    public function parsePdfFile(string $pdfFilePath): Document
    {
        $sizeInBytes = is_file($pdfFilePath) ? filesize($pdfFilePath) : false;

        if ($sizeInBytes === false) {
            throw new PdfFileNotReadableException('The PDF file cannot be read.');
        }

        if ($sizeInBytes > $this->settings->maxPdfBytes) {
            throw $this->createFileTooLargeException();
        }

        // One byte more than allowed: a file that grew after the size check is still refused, and never read in full.
        // The warning is suppressed on purpose: a false result is turned into PdfFileNotReadableException right below.
        $pdf = @file_get_contents($pdfFilePath, false, null, 0, $this->settings->maxPdfBytes + 1);

        if ($pdf === false) {
            throw new PdfFileNotReadableException('The PDF file cannot be read.');
        }

        if (strlen($pdf) > $this->settings->maxPdfBytes) {
            throw $this->createFileTooLargeException();
        }

        return $this->parsePdf($pdf);
    }

    public function renderDocument(Document $document, Renderer $renderer): string
    {
        return $renderer->renderDocument($document);
    }

    private function createFileTooLargeException(): PdfFileNotReadableException
    {
        return new PdfFileNotReadableException(sprintf('The PDF file is larger than the limit of %d bytes.', $this->settings->maxPdfBytes));
    }

    /**
     * @return \Closure(): Document converts the PDF and, when there is a cache, stores a complete document under the key
     */
    private function buildConversion(string $pdf, int $pageCount, TimeBudget $budget, ?CacheKey $key): \Closure
    {
        return function () use ($pdf, $pageCount, $budget, $key): Document {
            $isComplete = true;
            $document = $this->converter->convert($pdf, $pageCount, $budget, static function () use (&$isComplete): void {
                $isComplete = false;
            });

            if ($key !== null && $isComplete) {
                $this->cache?->storeDocument($key, $document);
            }

            return $document;
        };
    }
}
