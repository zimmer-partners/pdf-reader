<?php

declare(strict_types=1);

namespace PdfReader\Layout;

/**
 * A fragment that carries a page number: the number it prints and where it stands. The position is the one of the
 * fragment (pixels at the zoom of pdftohtml), so that the stages can find the line the fragment went into.
 *
 * @internal Helper of the page number analysis, not part of the public API.
 */
final readonly class PageNumberMark
{
    /**
     * @param int      $number        the printed page number
     * @param int|null $pageCount     the count behind the number ("3/72"), null when the text has none
     * @param bool     $isLabelled    the text has the page word ("Seite 3"), so it cannot be anything else
     * @param int      $slot          counts the pages of the document from 0, a double-page spread as two
     * @param int      $fragmentIndex the index in the fragments of the page
     */
    public function __construct(
        public int $number,
        public ?int $pageCount,
        public bool $isLabelled,
        public PageNumberZone $zone,
        public PageNumberSide $side,
        public int $slot,
        public int $fragmentIndex,
        public float $top,
        public float $left,
        public float $right,
        public float $height,
    ) {}

    /** The printed number minus the number of the slot: constant within a section. */
    public function offset(): int
    {
        return $this->number - $this->slot - 1;
    }
}
