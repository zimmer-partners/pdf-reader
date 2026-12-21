<?php

declare(strict_types=1);

namespace PdfReader\Completeness;

/**
 * Matches the occurrences of one word in an earlier state (by page) with those of a later state (by page) where a word
 * of page n may only be matched on the later pages n-1, n and n+1: steps 1 and 2 of `PageWordMatching`.
 *
 * The matching matches as many words as the neighbouring pages allow and, among those matchings, as few as possible on a
 * neighbour (so a word of the own page comes first, and a shortage stays on the page where it arises). A word of page n
 * may so be matched with the later page n-1 while the earlier page n-1 takes the one of page n-2, and so on: a run of
 * paragraphs over page breaks puts the words of every page into the block of the page before it (measured on the general
 * corpus: page 96 of a Swiss message needed the "préposé" that stood four pages back, every page between held its own
 * one in the block before). A word glued to its neighbour on one page (that the later state misses there) is not moved
 * to another page this way unless a word stands open at the end of such a run; otherwise its shortage stays on its page,
 * where step 4 of `PageWordMatching` joins it with the glued word.
 *
 * Taking greedily, page by page, does not give this matching: a page that takes its own page first takes the word that a
 * paragraph starting on it holds for the next page, and a page that takes the page before first moves every shortage to
 * the last page of the document.
 *
 * The matching is found by dynamic programming over the pages: between two neighbouring pages the words go one way only
 * (an earlier word of n matched on n+1 and one of n+1 matched on n would be better matched on their own pages), so the
 * state at each page break is one signed number, the words of the earlier page before the break matched after it
 * (positive) or the other way round (negative). A match is worth more than all neighbour matches of the word can cost,
 * so the count comes first; ties go to the smaller flow over the page break. Two guards keep the result and save the
 * work: where one state is nowhere short of the other, every page matches on its own page alone; and the flows over a
 * break are bounded by `FlowBounds` (a word "0" 300 times on each of 400 pages took 20 s without them, 0.2 s with them).
 * A differential test against the matching without guards pins that they change nothing.
 *
 * The bounds leave one case open: a word short in the result on one page and in pdftotext on the next, page after page,
 * keeps a bound open over every break, so the work grows with the square of its count on each page. Above
 * MAX_STEPS_OF_A_WORD the word is matched by a fallback in one pass over the pages: each page matches on itself first,
 * and what is left goes over the break to the next page only as far as that page holds a surplus of the other state.
 * It counts every word once as the dynamic programming does (`found + missing` is the earlier count, `found + open` the
 * later one) and may find fewer on the neighbouring pages, never more; below the bound the result is exact.
 *
 * Uses no other class of the library: the corpus tool loads it against old git states.
 *
 * @internal Used by PageWordMatching.
 */
final readonly class NearPageMatching
{
    private const COST_OF_A_NEIGHBOUR = 1;

    /**
     * The most steps (pairs of flows into and out of a page, summed over the pages) the dynamic programming may take for
     * one word; above it the word is matched by the fallback (`flowsTakingOnlyTheSurplusOfTheNextPage`). Measured on the
     * four corpora (2026-12-21, every word of every comparison of the reading check): at most 99 009 steps (general
     * corpus; library 22 737, bs-docs 2 367, private 83), about 10 ms; twice that. A word that alternates between the
     * states from page to page (short in the result on one page, in pdftotext on the next) with 300 words on each of
     * 1000 pages would take about 90 million steps, about 9 s.
     */
    public const MAX_STEPS_OF_A_WORD = 200_000;

    /**
     * @param array<int, int> $earlier       page => count of the word in the earlier state
     * @param array<int, int> $later         page => count of the word in the later state
     * @param int             $worthOfAMatch more than all neighbour matches of the word together can cost
     */
    private function __construct(
        private array $earlier,
        private array $later,
        private int $worthOfAMatch,
    ) {}

    /**
     * @param array<int, int> $earlier page => count of the word in the earlier state (pages from 1)
     * @param array<int, int> $later   page => count of the word in the later state (pages from 1)
     *
     * @return array{found: int, missing: array<int, int>, open: array<int, int>} how many were matched, and what is left
     *                                                                           of each state by page (counts above 0)
     */
    public static function match(array $earlier, array $later): array
    {
        $pages = array_keys($earlier + $later);
        sort($pages);

        if (self::isOneStateNowhereShort($pages, $earlier, $later)) {
            // Every page matches on its own page alone: no flow over a page break can match more.
            return self::resultOf($pages, array_fill(0, count($pages), 0), $earlier, $later);
        }

        // The count of matches decides first.
        $matching = new self($earlier, $later, (array_sum($earlier) + 1) * self::COST_OF_A_NEIGHBOUR);
        $flows = $matching->stepsOfTheBestFlows($pages) > self::MAX_STEPS_OF_A_WORD
            ? $matching->flowsTakingOnlyTheSurplusOfTheNextPage($pages)
            : $matching->bestFlowsOverThePageBreaks($pages);

        return self::resultOf($pages, $flows, $earlier, $later);
    }

    /**
     * How many steps the dynamic programming would take for the word (as `match()` counts them against
     * MAX_STEPS_OF_A_WORD; 0 where one state is nowhere short of the other).
     *
     * @param array<int, int> $earlier page => count of the word in the earlier state (pages from 1)
     * @param array<int, int> $later   page => count of the word in the later state (pages from 1)
     */
    public static function stepsOf(array $earlier, array $later): int
    {
        $pages = array_keys($earlier + $later);
        sort($pages);

        if (self::isOneStateNowhereShort($pages, $earlier, $later)) {
            return 0;
        }

        return (new self($earlier, $later, 0))->stepsOfTheBestFlows($pages);
    }

    /**
     * How many pairs of flows (into a page, out of it) the dynamic programming tries: the product of the numbers of
     * possible flows over the breaks before and after each page.
     *
     * @param list<int> $pages
     */
    private function stepsOfTheBestFlows(array $pages): int
    {
        $steps = 0;
        $flowsIn = 1;
        $bounds = new FlowBounds();

        foreach ($pages as $index => $page) {
            $bounds = $bounds->after($this->earlier[$page] ?? 0, $this->later[$page] ?? 0, ($pages[$index - 1] ?? null) === $page - 1);
            [$forward, $backward] = $this->largestFlows($page, $pages[$index + 1] ?? null, $bounds);
            $flowsOut = 1 + $forward + $backward;
            $steps += $flowsIn * $flowsOut;
            $flowsIn = $flowsOut;
        }

        return $steps;
    }

    /**
     * The fallback when the best flows would cost more than MAX_STEPS_OF_A_WORD: page by page, the words of a page are
     * matched on the page itself first (after what the break before it took); what is left goes over the break after it
     * only as far as the next page holds more of the other state than of its own (its surplus), so the next page's own
     * matches are never cut. Every word is counted once as with the best flows (found on its page or a neighbour, or
     * missing and open); it may find fewer words on neighbours than the best flows, never more.
     *
     * @param list<int> $pages
     *
     * @return list<int> the flow over the break after each page
     */
    private function flowsTakingOnlyTheSurplusOfTheNextPage(array $pages): array
    {
        $flows = [];
        $in = 0;

        foreach ($pages as $index => $page) {
            $next = $pages[$index + 1] ?? null;
            $earlierLeft = ($this->earlier[$page] ?? 0) - max(0, -$in);
            $laterLeft = ($this->later[$page] ?? 0) - max(0, $in);
            $onTheOwnPage = min($earlierLeft, $laterLeft);
            $out = 0;

            if ($next === $page + 1) {
                $nextEarlier = $this->earlier[$next] ?? 0;
                $nextLater = $this->later[$next] ?? 0;
                $forward = min($earlierLeft - $onTheOwnPage, max(0, $nextLater - $nextEarlier));
                $backward = min($laterLeft - $onTheOwnPage, max(0, $nextEarlier - $nextLater));
                $out = $forward > 0 ? $forward : -$backward;
            }

            $flows[] = $out;
            $in = $out;
        }

        return $flows;
    }

    /**
     * Whether on every page the earlier state holds the word at most as often as the later one, or on every page at
     * least as often.
     *
     * @param list<int>       $pages
     * @param array<int, int> $earlier
     * @param array<int, int> $later
     */
    private static function isOneStateNowhereShort(array $pages, array $earlier, array $later): bool
    {
        $earlierShort = false;
        $laterShort = false;

        foreach ($pages as $page) {
            $earlierShort = $earlierShort || ($earlier[$page] ?? 0) < ($later[$page] ?? 0);
            $laterShort = $laterShort || ($later[$page] ?? 0) < ($earlier[$page] ?? 0);
        }

        return !$earlierShort || !$laterShort;
    }

    /**
     * @param list<int> $pages
     *
     * @return list<int> the flow over the break after each page (0 after a page whose next page is not its neighbour)
     */
    private function bestFlowsOverThePageBreaks(array $pages): array
    {
        $values = [0 => 0];
        $choices = [];
        $bounds = new FlowBounds();

        foreach ($pages as $index => $page) {
            $bounds = $bounds->after($this->earlier[$page] ?? 0, $this->later[$page] ?? 0, ($pages[$index - 1] ?? null) === $page - 1);
            $outgoing = $this->possibleFlows($page, $pages[$index + 1] ?? null, $bounds);
            $nextValues = [];

            foreach ($outgoing as $out) {
                foreach ($values as $in => $value) {
                    $gain = $this->gainOfThePage($page, $in, $out);

                    if ($gain !== null && (!isset($nextValues[$out]) || $value + $gain > $nextValues[$out])) {
                        $nextValues[$out] = $value + $gain;
                        $choices[$index][$out] = $in;
                    }
                }
            }

            $values = $nextValues;
        }

        return self::backtrack($choices, count($pages));
    }

    /**
     * The flows over the break after the page, the smallest first: no more than the two pages hold and no more than
     * the bounds of the break allow.
     *
     * @return list<int>
     */
    private function possibleFlows(int $page, ?int $next, FlowBounds $bounds): array
    {
        [$forward, $backward] = $this->largestFlows($page, $next, $bounds);
        $flows = [0];

        for ($flow = 1; $flow <= max($forward, $backward); ++$flow) {
            if ($flow <= $forward) {
                $flows[] = $flow;
            }

            if ($flow <= $backward) {
                $flows[] = -$flow;
            }
        }

        return $flows;
    }

    /**
     * The largest flow forward and backward over the break after the page: no more than the two pages hold and no more
     * than the bounds of the break allow; none after a page whose next page is not its neighbour.
     *
     * @return array{int, int}
     */
    private function largestFlows(int $page, ?int $next, FlowBounds $bounds): array
    {
        if ($next !== $page + 1) {
            return [0, 0];
        }

        return [
            min($this->earlier[$page] ?? 0, $this->later[$next] ?? 0, $bounds->forward),
            min($this->later[$page] ?? 0, $this->earlier[$next] ?? 0, $bounds->backward),
        ];
    }

    /**
     * The worth of a page given the flows over the breaks before and after it, null when they ask for more words than
     * the page has. A flow is counted at the break after its page.
     */
    private function gainOfThePage(int $page, int $in, int $out): ?int
    {
        $earlierCount = $this->earlier[$page] ?? 0;
        $laterCount = $this->later[$page] ?? 0;
        $earlierUsed = max(0, $out) + max(0, -$in);
        $laterUsed = max(0, $in) + max(0, -$out);

        if ($earlierUsed > $earlierCount || $laterUsed > $laterCount) {
            return null;
        }

        $onTheOwnPage = min($earlierCount - $earlierUsed, $laterCount - $laterUsed);

        return $this->worthOfAMatch * $onTheOwnPage + ($this->worthOfAMatch - self::COST_OF_A_NEIGHBOUR) * abs($out);
    }
    /**
     * @param array<int, array<int, int>> $choices index of a page => flow after it => the flow before it that led there
     *
     * @return list<int>
     */
    private static function backtrack(array $choices, int $numberOfPages): array
    {
        $flowsFromTheEnd = [];
        $out = 0;

        for ($index = $numberOfPages - 1; $index >= 0; --$index) {
            $flowsFromTheEnd[] = $out;
            $out = $choices[$index][$out];
        }

        return array_reverse($flowsFromTheEnd);
    }

    /**
     * @param list<int>       $pages
     * @param list<int>       $flows
     * @param array<int, int> $earlier
     * @param array<int, int> $later
     *
     * @return array{found: int, missing: array<int, int>, open: array<int, int>}
     */
    private static function resultOf(array $pages, array $flows, array $earlier, array $later): array
    {
        $found = 0;
        $missing = [];
        $open = [];

        foreach ($pages as $index => $page) {
            $in = $index > 0 ? $flows[$index - 1] : 0;
            $out = $flows[$index];
            $earlierLeft = ($earlier[$page] ?? 0) - max(0, $out) - max(0, -$in);
            $laterLeft = ($later[$page] ?? 0) - max(0, $in) - max(0, -$out);
            $onTheOwnPage = min($earlierLeft, $laterLeft);
            $found += $onTheOwnPage + abs($out);

            if ($earlierLeft > $onTheOwnPage) {
                $missing[$page] = $earlierLeft - $onTheOwnPage;
            }

            if ($laterLeft > $onTheOwnPage) {
                $open[$page] = $laterLeft - $onTheOwnPage;
            }
        }

        return ['found' => $found, 'missing' => $missing, 'open' => $open];
    }
}
