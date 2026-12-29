<?php

declare(strict_types=1);

namespace PdfReader\Layout;

/**
 * The vector graphics found in a PDF and how far the search got: pages are scanned in order until the time budget is
 * used up, and a page whose drawing cannot be read is skipped. An incomplete scan only means fewer regions,
 * placed images and drawn grids: a page that was not scanned or failed has none.
 */
final readonly class VectorRegionScan
{
    /**
     * @param list<VectorRegion> $regions
     * @param int                $scannedPageCount pages tried from the first one on, the failed ones included
     * @param list<int>          $failedPages      pages (from 1) whose drawing could not be read
     * @param ?string            $firstFailure     why the first failed page failed
     * @param list<PlacedImage>  $placedImages     the images that the scanned pages place, in page order
     * @param list<DrawnGrid>    $drawnGrids       the grids that the scanned pages draw, in page order
     *
     * @internal the parameters and the properties $placedImages and $drawnGrids expose an @internal type: they are not
     *           covered by semantic versioning
     */
    public function __construct(
        public array $regions,
        public int $pageCount,
        public int $scannedPageCount,
        public array $failedPages = [],
        public ?string $firstFailure = null,
        public array $placedImages = [],
        public array $drawnGrids = [],
    ) {}

    /**
     * @param list<VectorRegion> $regions
     * @param list<PlacedImage>  $placedImages @internal not covered by semantic versioning
     * @param list<DrawnGrid>    $drawnGrids   @internal not covered by semantic versioning
     */
    public static function complete(array $regions, int $pageCount, array $placedImages = [], array $drawnGrids = []): self
    {
        return new self($regions, $pageCount, $pageCount, placedImages: $placedImages, drawnGrids: $drawnGrids);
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
