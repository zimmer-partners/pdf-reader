<?php

declare(strict_types=1);

namespace PdfReader;

use InvalidArgumentException;
use PdfReader\Poppler\PopplerLimits;
use PdfReader\Report\ReadingReport;

/**
 * The limits and hooks of a PdfReader.
 */
final readonly class ReaderSettings
{
    /**
     * @param int                           $maxPages                a PDF with more pages is refused (TooManyPagesException); a document
     *                                                               found in the cache is answered before this limit is checked, so readers
     *                                                               with different limits that share a cache directory see each other's documents
     * @param int                           $conversionBudgetSeconds the time all poppler steps of one conversion may take together
     * @param int                           $vectorBudgetSeconds     the time the search for vector graphics may take on top; a
     *                                                               document whose search ran out of time is cached as it is, with fewer graphic hints
     * @param int                           $maxPdfBytes             parsePdfFile refuses a larger file
     * @param (\Closure(string): void)|null $problemReporter         gets one message per problem that cost a detail, never a path
     *                                                               (also the sentences of the reading report); it is called as it
     *                                                               is: an exception it throws ends the conversion
     * @param (\Closure(): float)|null      $clock                   seconds since the epoch, replaceable in tests
     * @param PopplerLimits                 $popplerLimits           the resource limits of the poppler programs; PdfReader builds its
     *                                                               extractor from them when it gets none
     *                                                               The cache key ignores them: a reader with lower limits can cache a
     *                                                               poorer document that a reader with raised limits then gets, so readers
     *                                                               that share a cache directory should share their limits
     * @param (\Closure(ReadingReport): void)|null $readingReporter gets the reading report of every conversion that produced a
     *                                                               document (the path, the pages read from the plain text, the
     *                                                               words of pdftotext missing from the document); never for a
     *                                                               document of the cache. The word check runs only when this or
     *                                                               the problem reporter is set. It is called before the document
     *                                                               is cached; an exception it throws costs not the document, it
     *                                                               goes to the problem reporter ("The reading reporter failed: ...")
     *
     * @throws InvalidArgumentException when a limit is not positive
     */
    public function __construct(
        public int $maxPages = 100,
        public int $conversionBudgetSeconds = 45,
        public int $vectorBudgetSeconds = 30,
        public int $maxPdfBytes = 25 * 1024 * 1024,
        public ?\Closure $problemReporter = null,
        public ?\Closure $clock = null,
        public PopplerLimits $popplerLimits = new PopplerLimits(),
        public ?\Closure $readingReporter = null,
    ) {
        $limits = [
            'maxPages' => $maxPages,
            'conversionBudgetSeconds' => $conversionBudgetSeconds,
            'vectorBudgetSeconds' => $vectorBudgetSeconds,
            'maxPdfBytes' => $maxPdfBytes,
        ];

        foreach ($limits as $parameterName => $limit) {
            if ($limit <= 0) {
                throw new InvalidArgumentException(sprintf('The setting %s must be positive.', $parameterName));
            }
        }
    }
}
