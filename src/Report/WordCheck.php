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
     *
     * @throws \InvalidArgumentException when a count is negative, the words are not found + removedRightly + lost(), the
     *                                   pages are not ascending or their losses do not add up to the totals
     */
    public function __construct(
        public int $words,
        public int $found,
        public int $removedRightly,
        public array $lostWithReason,
        public int $lostWithoutReason,
        public array $pagesWithLoss,
    ) {
        if (min([$words, $found, $removedRightly, $lostWithoutReason, ...$lostWithReason]) < 0) {
            throw new \InvalidArgumentException('The words of a word check are not negative.');
        }

        if ($words !== $found + $removedRightly + $this->lost()) {
            throw new \InvalidArgumentException('The words of a word check are those found, removed rightly and lost.');
        }

        if (!self::areAscendingPages($pagesWithLoss)) {
            throw new \InvalidArgumentException('The pages with loss of a word check are ascending, each once.');
        }

        if (!$this->isTheSumOfItsPages()) {
            throw new \InvalidArgumentException('The lost words of a word check are the sums of those of its pages.');
        }
    }

    /** The words of the plain text missing from the document, with or without a reason. */
    public function lost(): int
    {
        return $this->lostWithoutReason + array_sum($this->lostWithReason);
    }

    /** @param list<PageLoss> $pages */
    private static function areAscendingPages(array $pages): bool
    {
        $previous = 0;

        foreach ($pages as $page) {
            if ($page->pdfPage <= $previous) {
                return false;
            }

            $previous = $page->pdfPage;
        }

        return true;
    }

    private function isTheSumOfItsPages(): bool
    {
        $withoutReason = 0;
        $withReason = [];

        foreach ($this->pagesWithLoss as $page) {
            $withoutReason += $page->lostWithoutReason;

            foreach ($page->lostWithReason as $reason => $count) {
                $withReason[$reason] = ($withReason[$reason] ?? 0) + $count;
            }
        }

        $totals = array_filter($this->lostWithReason);
        $withReason = array_filter($withReason);
        ksort($totals);
        ksort($withReason);

        return $withoutReason === $this->lostWithoutReason && $withReason === $totals;
    }
}
