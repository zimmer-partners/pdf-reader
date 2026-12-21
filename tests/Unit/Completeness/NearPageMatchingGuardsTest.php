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
}
