<?php

declare(strict_types=1);

namespace PdfReader\Structure;

/**
 * A run of lines that looks like one list item: the line with the marker and its continuation lines. ListDetector
 * decides afterwards whether it really is one.
 *
 * @internal Helper of the structure stages, not part of the public API.
 */
final readonly class ListItemCandidate
{
    /**
     * @param int $firstPosition position of the marker line in the items of the draft
     * @param int $lastPosition  position of the last continuation line (the marker line when there is none)
     */
    public function __construct(
        public ListMarker $marker,
        public string $text,
        public float $markerLeft,
        public int $firstPosition,
        public int $lastPosition,
        public int $pageIndex,
    ) {}

    /**
     * Two candidates belong to one list when the second starts right after the first.
     */
    public function isFollowedDirectlyBy(self $next): bool
    {
        return $next->firstPosition === $this->lastPosition + 1;
    }
}
