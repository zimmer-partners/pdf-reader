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
     * @param list<int|null>       $expectedNumbers the number the page numbering scheme gives to each half of the page, from left to right (one for a single page, two for a spread), also when the page prints none; null for a half that the page numbering scheme gives no positive number (the inside of a cover); empty for a page outside of every section
     * @param int|null             $sectionIndex    the section of the page, null for a page outside of every section
     * @param list<PageNumberMark> $coveredMarks    numbers of another count that lie under the printed one in the file (drawn before it, on the same pages); never read as the page number, but removed with it
     * @param float|null           $gutterX         the gutter of a double-page spread that the analysis measured (pixels at the zoom of pdftohtml), null for a single page
     */
    public function __construct(
        public array $marks = [],
        public array $expectedNumbers = [],
        public ?int $sectionIndex = null,
        public array $coveredMarks = [],
        public ?float $gutterX = null,
    ) {}

    /**
     * The number the page prints at a horizontal position: the only expected number, or on a double-page spread the one
     * of the half the position lies in (left of the gutter that the analysis measured, or right of it). A half without
     * a number, a spread without a gutter and a page outside of every section have no answer.
     *
     * @param float $x pixels at the zoom of pdftohtml, as the positions of the marks
     */
    public function printedPageAt(float $x): ?int
    {
        if (count($this->expectedNumbers) === 1) {
            return $this->expectedNumbers[0];
        }

        if (count($this->expectedNumbers) !== 2 || $this->gutterX === null) {
            return null;
        }

        return $x < $this->gutterX ? $this->expectedNumbers[0] : $this->expectedNumbers[1];
    }
}
