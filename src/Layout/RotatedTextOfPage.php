<?php

declare(strict_types=1);

namespace PdfReader\Layout;

/**
 * The rotated words of a page, and what its far too narrow fragments are: every fragment is a piece of rotated lines or
 * stands in one of the four lists of those that belong to none. A fragment is named by its index among the narrow ones.
 *
 * @internal Helper of the layout reader, not part of the public API.
 */
final readonly class RotatedTextOfPage
{
    /**
     * @param list<RotatedWord>     $words                   line by line in reading order
     * @param list<int>             $uprightFragmentIndexes  upright characters that the PDF gives no width
     * @param list<int>             $outsideFragmentIndexes  text that starts outside the page
     * @param list<int>             $unplacedFragmentIndexes text on the page that belongs to no word of pdftotext: neither to a rotated line nor to an upright word
     * @param list<int>             $squeezedFragmentIndexes text that stands on an upright word, squeezed into a width far too small for it (the name of a glyph)
     * @param array<int, list<int>> $lineIndexesOfFragments  the `lineIndex` of each rotated line that a fragment is a piece of, by the index of the fragment
     */
    public function __construct(
        public array $words,
        public array $uprightFragmentIndexes,
        public array $outsideFragmentIndexes,
        public array $unplacedFragmentIndexes,
        public array $squeezedFragmentIndexes,
        public array $lineIndexesOfFragments,
    ) {}
}
