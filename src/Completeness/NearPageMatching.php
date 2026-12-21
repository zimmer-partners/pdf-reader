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
 * so the count comes first; ties go to the smaller flow over the page break.
 *
 * Uses no other class of the library: the corpus tool loads it against old git states.
 *
 * @internal Used by PageWordMatching.
 */
final class NearPageMatching
{
    private const COST_OF_A_NEIGHBOUR = 1;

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
        // More than all neighbour matches together can cost: the count of matches decides first.
        $worthOfAMatch = (array_sum($earlier) + 1) * self::COST_OF_A_NEIGHBOUR;
        $flows = self::bestFlowsOverThePageBreaks($pages, $earlier, $later, $worthOfAMatch);

        return self::resultOf($pages, $flows, $earlier, $later);
    }

    /**
     * @param list<int>       $pages
     * @param array<int, int> $earlier
     * @param array<int, int> $later
     *
     * @return list<int> the flow over the break after each page (0 after a page whose next page is not its neighbour)
     */
    private static function bestFlowsOverThePageBreaks(array $pages, array $earlier, array $later, int $worthOfAMatch): array
    {
        $values = [0 => 0];
        $choices = [];

        foreach ($pages as $index => $page) {
            $next = $pages[$index + 1] ?? null;
            $outgoing = self::possibleFlows($page, $next, $earlier, $later);
            $nextValues = [];

            foreach ($outgoing as $out) {
                foreach ($values as $in => $value) {
                    $gain = self::gainOfThePage([$earlier[$page] ?? 0, $later[$page] ?? 0], $in, $out, $worthOfAMatch);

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
     * The flows over the break after the page, the smallest first.
     *
     * @param array<int, int> $earlier
     * @param array<int, int> $later
     *
     * @return list<int>
     */
    private static function possibleFlows(int $page, ?int $next, array $earlier, array $later): array
    {
        if ($next !== $page + 1) {
            return [0];
        }

        $forward = min($earlier[$page] ?? 0, $later[$next] ?? 0);
        $backward = min($later[$page] ?? 0, $earlier[$next] ?? 0);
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
     * The worth of a page given the flows over the breaks before and after it, null when they ask for more words than
     * the page has. A flow is counted at the break after its page.
     */
    /** @param array{int, int} $counts the count of the word on the page in the earlier and in the later state */
    private static function gainOfThePage(array $counts, int $in, int $out, int $worthOfAMatch): ?int
    {
        [$earlierCount, $laterCount] = $counts;
        $earlierUsed = max(0, $out) + max(0, -$in);
        $laterUsed = max(0, $in) + max(0, -$out);

        if ($earlierUsed > $earlierCount || $laterUsed > $laterCount) {
            return null;
        }

        $onTheOwnPage = min($earlierCount - $earlierUsed, $laterCount - $laterUsed);

        return $worthOfAMatch * $onTheOwnPage + ($worthOfAMatch - self::COST_OF_A_NEIGHBOUR) * abs($out);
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
