<?php

declare(strict_types=1);

namespace PdfReader\Layout;

/**
 * What the analysis knows about the page numbers of one page.
 *
 * @internal Helper of the page number analysis, not part of the public API.
 */
final readonly class PageNumbers
{
    /**
     * @param list<PageNumberMark> $marks           the fragments that carry the page number (two for a double-page spread, from left to right), none for a page without a number
     * @param list<int>            $expectedNumbers the numbers the scheme gives to the page (one per half of a spread, only positive ones), also when the page prints none; empty for a page outside of every section
     * @param int|null             $sectionIndex    the section of the page, null for a page outside of every section
     */
    public function __construct(
        public array $marks = [],
        public array $expectedNumbers = [],
        public ?int $sectionIndex = null,
    ) {}
}
