<?php

declare(strict_types=1);

namespace PdfReader\Layout;

/**
 * The rotated words of a page, and the fragments without a width that belong to none of their lines: every fragment
 * stands in one of the three lists or lies in the line of a rotated word.
 *
 * @internal Helper of the layout reader, not part of the public API.
 */
final readonly class RotatedTextOfPage
{
    /**
     * @param list<RotatedWord> $words                    line by line in reading order
     * @param list<int>         $uprightFragmentIndexes  upright characters that the PDF gives no width
     * @param list<int>         $outsideFragmentIndexes  text that starts outside the page
     * @param list<int>         $unplacedFragmentIndexes text on the page for which pdftotext has no word
     */
    public function __construct(
        public array $words,
        public array $uprightFragmentIndexes,
        public array $outsideFragmentIndexes,
        public array $unplacedFragmentIndexes,
    ) {}
}
