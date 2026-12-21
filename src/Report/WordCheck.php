<?php

declare(strict_types=1);

namespace PdfReader\Report;

/**
 * The words of the plain text of pdftotext, counted against the document page by page: how many the document holds in
 * some form, how many were removed rightly (page numbers, running headers and footers, a second copy of a text) and how
 * many it lost, with a known reason or without.
 *
 * A project may show its readers the share of lost words (lost() / words) and the pages that lost words. A loss with a
 * reason is a known limit of the reading (rotated text, the labels of a graphic); a loss without a reason may be a fault
 * of the library worth reporting.
 *
 * words = found + removedRightly + lost().
 */
final readonly class WordCheck
{
    /**
     * @param int                $words             the words of the plain text
     * @param int                $found             the words the document holds, also where it joins two of them into one
     *                                              word or splits one into two
     * @param int                $removedRightly    the words of text removed rightly (it does not belong to the reading text)
     * @param array<string, int> $lostWithReason    reason => words, only reasons above 0; the reasons are the values of the
     *                                              list of removed text: rotated, unreadably-small, text-of-a-graphic,
     *                                              footnote-marker-of-a-heading (see the README)
     * @param int                $lostWithoutReason the words lost with no entry in the list of removed text
     * @param list<PageLoss>     $pagesWithLoss     every page with a lost word, by page
     */
    public function __construct(
        public int $words,
        public int $found,
        public int $removedRightly,
        public array $lostWithReason,
        public int $lostWithoutReason,
        public array $pagesWithLoss,
    ) {}

    /** The words of the plain text missing from the document, with or without a reason. */
    public function lost(): int
    {
        return $this->lostWithoutReason + array_sum($this->lostWithReason);
    }
}
