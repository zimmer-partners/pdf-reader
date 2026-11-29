<?php

declare(strict_types=1);

namespace PdfReader\Layout;

/**
 * The vector graphics found in a PDF and how far the search got: pages are scanned in order until the time budget is
 * used up, and a page whose drawing cannot be read is skipped. An incomplete scan only means fewer regions.
 */
final readonly class VectorRegionScan
{
    /**
     * @param list<VectorRegion> $regions
     * @param int                $scannedPageCount pages tried from the first one on, the failed ones included
     * @param list<int>          $failedPages      pages (from 1) whose drawing could not be read
     * @param ?string            $firstFailure     why the first failed page failed
     */
    public function __construct(
        public array $regions,
        public int $pageCount,
        public int $scannedPageCount,
        public array $failedPages = [],
        public ?string $firstFailure = null,
    ) {
    }

    /**
     * @param list<VectorRegion> $regions
     */
    public static function complete(array $regions, int $pageCount): self
    {
        return new self($regions, $pageCount, $pageCount);
    }

    public function isComplete(): bool
    {
        return $this->scannedPageCount >= $this->pageCount && $this->failedPages === [];
    }

    /**
     * What the scan missed, for the log; empty for a complete scan.
     */
    public function shortfall(): string
    {
        $parts = [];
        $unscannedPageCount = $this->pageCount - $this->scannedPageCount;

        if ($unscannedPageCount > 0) {
            $parts[] = sprintf('%d of %d pages not scanned within the time budget', $unscannedPageCount, $this->pageCount);
        }

        if ($this->failedPages !== []) {
            $parts[] = sprintf(
                '%s %s failed (%s)',
                count($this->failedPages) === 1 ? 'page' : 'pages',
                implode(', ', $this->failedPages),
                $this->firstFailure ?? 'no reason given',
            );
        }

        return implode('; ', $parts);
    }
}
