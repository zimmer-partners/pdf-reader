<?php

declare(strict_types=1);

namespace PdfReader\Layout;

/**
 * The page numbering scheme of a document: its sections and, for every page, the numbers it prints.
 *
 * @internal Result of the page number analysis, not part of the public API.
 */
final readonly class PageNumberingScheme
{
    /**
     * @param list<PageNumberSection> $sections
     * @param list<PageNumbers>       $pages    one entry per page of the document, in the order of the pages
     */
    public function __construct(
        public array $sections,
        public array $pages,
    ) {}

    /**
     * @param int $pageIndex counted from 0
     */
    public function numbersOfPage(int $pageIndex): PageNumbers
    {
        return $this->pages[$pageIndex] ?? new PageNumbers();
    }
}
