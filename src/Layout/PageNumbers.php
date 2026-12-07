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
     * @param list<PageNumberMark> $coveredMarks    numbers of another count that lie under the printed one in the file (drawn before it, on the same pages); never read as the page number, but removed with it
     */
    public function __construct(
        public array $marks = [],
        public array $expectedNumbers = [],
        public ?int $sectionIndex = null,
        public array $coveredMarks = [],
    ) {}

    /**
     * The number the page prints at a horizontal position: the only expected number, or on a double-page spread the one
     * of the half the position lies in. The halves are told apart by the two marks (the middle between them); without
     * two marks a spread has no answer, and neither has a page outside of every section.
     *
     * @param float $x pixels at the zoom of pdftohtml, as the positions of the marks
     */
    public function printedPageAt(float $x): ?int
    {
        if (count($this->expectedNumbers) === 1) {
            return $this->expectedNumbers[0];
        }

        if (count($this->expectedNumbers) !== 2 || count($this->marks) !== 2) {
            return null;
        }

        return $x < ($this->marks[0]->right + $this->marks[1]->left) / 2 ? $this->expectedNumbers[0] : $this->expectedNumbers[1];
    }
}
