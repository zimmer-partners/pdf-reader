<?php

declare(strict_types=1);

namespace PdfReader\Cache;

/**
 * What one purge of a cache directory did. Files that vanished while the purge ran (another process deleted them)
 * count in neither number.
 */
final readonly class PurgeReport
{
    public function __construct(
        public int $numberOfRemovedEntries,
        public int $numberOfKeptEntries,
        public int $removedSizeInBytes,
        public int $keptSizeInBytes,
    ) {}
}
