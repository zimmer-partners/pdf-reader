<?php

declare(strict_types=1);

namespace PdfReader\Tests\Unit\Completeness;

use PdfReader\Completeness\NearPageMatching;
use PHPUnit\Framework\TestCase;

/**
 * The guards of `NearPageMatching` (closed forms and the bounds of the flows over the page breaks) only make it faster:
 * on random counts its result equals that of the dynamic programming over every flow (`UnguardedNearPageMatching`).
 */
final class NearPageMatchingGuardsTest extends TestCase
{
    public function testTheGuardedMatchingEqualsTheUnguardedOneOnRandomCounts(): void
    {
        // At most 9 pages, counts up to 14: at most 9 x (2 x 14 + 1)^2 steps, so every case is below the bound of the
        // work and takes the dynamic programming, not the fallback.
        self::assertLessThan(NearPageMatching::MAX_STEPS_OF_A_WORD, 9 * (2 * 14 + 1) ** 2);
        mt_srand(20261221);

        for ($round = 0; $round < 20000; ++$round) {
            [$earlier, $later] = $this->randomCounts($round);

            self::assertSame(
                UnguardedNearPageMatching::match($earlier, $later),
                NearPageMatching::match($earlier, $later),
                sprintf('earlier %s, later %s', json_encode($earlier), json_encode($later)),
            );
        }
    }

    /** @return array{array<int, int>, array<int, int>} */
    private function randomCounts(int $round): array
    {
        $numberOfPages = mt_rand(1, 9);
        $largest = [1, 2, 3, 6, 12][$round % 5];
        $earlier = [];
        $later = [];

        for ($page = 1; $page <= $numberOfPages; ++$page) {
            // Gaps (pages without the word) end the exchange between pages; near counts make ties.
            if (mt_rand(0, 5) === 0) {
                continue;
            }

            $base = mt_rand(0, $largest);
            $earlierCount = max(0, $base + mt_rand(-2, 2));
            $laterCount = max(0, $base + mt_rand(-2, 2));

            if ($earlierCount > 0) {
                $earlier[$page] = $earlierCount;
            }

            if ($laterCount > 0) {
                $later[$page] = $laterCount;
            }
        }

        return [$earlier, $later];
    }

    public function testAWordThatAlternatesBetweenTheStatesOnAThousandPagesIsMatchedFast(): void
    {
        [$earlier, $later] = $this->alternatingCounts(1000, 300);
        $start = hrtime(true);

        $result = NearPageMatching::match($earlier, $later);

        // About 9 s with the dynamic programming over every flow.
        self::assertLessThan(2.0, (hrtime(true) - $start) / 1e9);
        $this->assertEveryWordIsCountedOnce($earlier, $later, $result);
        self::assertSame(array_sum($earlier), $result['found'], 'each page pairs its 300 words with the page after or before it');
    }

    public function testTheFallbackAboveTheBoundFindsWhatTheDynamicProgrammingFindsOnAlternatingCounts(): void
    {
        // 30 pages of about 120: about 401 000 steps, above the bound.
        [$earlier, $later] = $this->alternatingCounts(30, 120);
        $later[7] = 50;
        $earlier[12] = 3;

        self::assertGreaterThan(NearPageMatching::MAX_STEPS_OF_A_WORD, NearPageMatching::stepsOf($earlier, $later));

        $result = NearPageMatching::match($earlier, $later);

        $this->assertEveryWordIsCountedOnce($earlier, $later, $result);
        self::assertSame(UnguardedNearPageMatching::match($earlier, $later)['found'], $result['found']);
    }

    public function testEveryWordIsCountedOnceOnRandomLargeCountsAboveAndBelowTheBound(): void
    {
        mt_srand(20261222);

        for ($round = 0; $round < 20; ++$round) {
            $earlier = [];
            $later = [];

            for ($page = 1; $page <= 60; ++$page) {
                $earlier[$page] = mt_rand(0, 3) === 0 ? 0 : mt_rand(0, 200);
                $later[$page] = mt_rand(0, 3) === 0 ? 0 : mt_rand(0, 200);
            }

            $earlier = array_filter($earlier);
            $later = array_filter($later);
            $result = NearPageMatching::match($earlier, $later);

            $this->assertEveryWordIsCountedOnce($earlier, $later, $result);
            self::assertLessThanOrEqual(UnguardedNearPageMatching::match($earlier, $later)['found'], $result['found']);
        }
    }

    /**
     * Short in the later state on the odd pages, in the earlier one on the even pages.
     *
     * @return array{array<int, int>, array<int, int>}
     */
    private function alternatingCounts(int $numberOfPages, int $count): array
    {
        $earlier = [];
        $later = [];

        for ($page = 1; $page <= $numberOfPages; ++$page) {
            $earlier[$page] = $page % 2 === 1 ? $count : 1;
            $later[$page] = $page % 2 === 1 ? 1 : $count;
        }

        return [$earlier, $later];
    }

    /**
     * @param array<int, int>                                                     $earlier
     * @param array<int, int>                                                     $later
     * @param array{found: int, missing: array<int, int>, open: array<int, int>} $result
     */
    private function assertEveryWordIsCountedOnce(array $earlier, array $later, array $result): void
    {
        self::assertSame(array_sum($earlier), $result['found'] + array_sum($result['missing']));
        self::assertSame(array_sum($later), $result['found'] + array_sum($result['open']));

        foreach ($result['missing'] as $page => $count) {
            self::assertLessThanOrEqual($earlier[$page] ?? 0, $count);
        }

        foreach ($result['open'] as $page => $count) {
            self::assertLessThanOrEqual($later[$page] ?? 0, $count);
        }
    }
}
