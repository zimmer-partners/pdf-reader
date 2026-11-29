<?php

declare(strict_types=1);

namespace PdfReader;

/**
 * The limits and hooks of a PdfReader.
 */
final readonly class ReaderSettings
{
    /**
     * @param int                           $maxPages                a PDF with more pages is refused (TooManyPagesException)
     * @param int                           $conversionBudgetSeconds the time all poppler steps of one conversion may take together
     * @param int                           $vectorBudgetSeconds     the time the search for vector graphics may take on top; a
     *                                                               document whose search ran out of time is cached as it is, with fewer graphic hints
     * @param int                           $maxPdfBytes             parsePdfFile refuses a larger file
     * @param (\Closure(string): void)|null $problemReporter         gets one message per problem that cost a detail, never a path
     * @param (\Closure(): float)|null      $clock                   seconds since the epoch, replaceable in tests
     */
    public function __construct(
        public int $maxPages = 100,
        public int $conversionBudgetSeconds = 45,
        public int $vectorBudgetSeconds = 30,
        public int $maxPdfBytes = 25_000_000,
        public ?\Closure $problemReporter = null,
        public ?\Closure $clock = null,
    ) {}
}
