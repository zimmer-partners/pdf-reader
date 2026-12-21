<?php

declare(strict_types=1);

namespace PdfReader\Completeness;

/**
 * The most words of one kind that a best matching of `NearPageMatching` can carry over a page break, forward (earlier
 * words of the page before the break matched after it) and backward (the other way round).
 *
 * Forward: when the earlier page p gives a word to the later page p+1, its own later page holds none left over (else
 * matching it there would cost a neighbour less), so it holds only the words of the earlier page p and those carried in
 * from page p-1. So the flow forward is at most the earlier count of p less its later count plus the flow forward into
 * p: the shortage of the later state, summed from page to page and never below 0. Backward the same with the states
 * swapped. A page that is not the neighbour of the page before starts again at 0.
 *
 * Without these bounds a word that stands hundreds of times on each of hundreds of pages (the "0" of a table document)
 * made the dynamic programming try every flow up to its count over every break.
 *
 * Uses no other class of the library: the corpus tool loads it against old git states.
 *
 * @internal Used by NearPageMatching.
 */
final readonly class FlowBounds
{
    public function __construct(
        public int $forward = 0,
        public int $backward = 0,
    ) {}

    /** The bounds of the break after a page with these counts, given those of the break before it. */
    public function after(int $earlierCount, int $laterCount, bool $followsItsNeighbour): self
    {
        $forwardBefore = $followsItsNeighbour ? $this->forward : 0;
        $backwardBefore = $followsItsNeighbour ? $this->backward : 0;

        return new self(max(0, $earlierCount - $laterCount + $forwardBefore), max(0, $laterCount - $earlierCount + $backwardBefore));
    }
}
