<?php

declare(strict_types=1);

namespace PdfReader\Tests\Unit\Completeness;

/**
 * `NearPageMatching` as it was before its guards (commit 984b3c1): the dynamic programming over every flow that the
 * counts of two neighbouring pages allow. Kept only as the reference of the differential test of the guards.
 */
final class UnguardedNearPageMatching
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
