<?php

declare(strict_types=1);

namespace PdfReader\Layout;

/**
 * A run of pages that count their numbers on in one way: the printed number is the slot of the page plus one plus the
 * offset (a double-page spread has two slots). A restart of the count is the start of the next section.
 *
 * @internal Helper of the page number analysis, not part of the public API.
 */
final readonly class PageNumberSection
{
    /**
     * @param int                  $firstPageIndex the first page with a page number of the section (from 0)
     * @param int                  $lastPageIndex  the last one; pages in between without a number belong to the section
     * @param int                  $offset         printed number minus slot minus one
     * @param int|null             $pageCount      the count behind the numbers ("3/72") when they have one
     * @param PageNumberZone       $zone           where the numbers stand
     * @param PageNumberSide|null  $sideOfEvenSlots the side the numbers of even slots stand on, null when none stands there
     * @param PageNumberSide|null  $sideOfOddSlots  the same for odd slots; another side than the even ones means that the
     *                                              numbers alternate (left and right pages of a book)
     * @param int                  $numberedPageCount how many pages carry a number
     */
    public function __construct(
        public int $firstPageIndex,
        public int $lastPageIndex,
        public int $offset,
        public ?int $pageCount,
        public PageNumberZone $zone,
        public ?PageNumberSide $sideOfEvenSlots,
        public ?PageNumberSide $sideOfOddSlots,
        public int $numberedPageCount,
    ) {}

    public function isAlternating(): bool
    {
        return $this->sideOfEvenSlots !== null && $this->sideOfOddSlots !== null && $this->sideOfEvenSlots !== $this->sideOfOddSlots;
    }
}
