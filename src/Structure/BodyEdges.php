<?php

declare(strict_types=1);

namespace PdfReader\Structure;

/**
 * The left and the right edge of the body text of a page: the outermost edges of its long runs. A page with fewer than
 * eight long runs (a page that is mostly a table, a chapter end) has no edges of its own. If it has at least three, and
 * their outer edges agree with the edges of the nearest page of the same parity within four pages (else of one of the
 * pages next to it), it takes those: the pages of a bound report are set alike, the left and the right pages are
 * mirrored. A page whose few long runs do not agree is another kind of page (a list of persons in four columns) and
 * has none.
 *
 * @internal Helper of the structure stages, not part of the public API.
 */
final readonly class BodyEdges
{
    private const MIN_CHARACTERS_OF_A_LONG_RUN = 45;
    private const MIN_LONG_RUNS_OF_A_PAGE = 8;
    private const MIN_LONG_RUNS_TO_BORROW_EDGES = 3;
    private const BORROWED_EDGE_TOLERANCE_PIXELS = 4.0;
    /** The distances to the pages whose edges are taken, nearest first: the same parity before the other. */
    private const DISTANCES_TO_BORROW_FROM = [2, 4, 1, 3];

    public function __construct(public float $left, public float $right) {}

    /**
     * @param list<FlowItem>          $items
     * @param array<int, list<int>>   $positionsByPage page index => positions of the line items of the page
     *
     * @return array<int, self> page index => its edges; a page that has none of its own and finds none beside it is left out
     */
    public static function ofPages(array $items, array $positionsByPage): array
    {
        $own = [];
        $extents = [];
        foreach ($positionsByPage as $pageIndex => $positions) {
            $extents[$pageIndex] = self::measure($items, $positions);

            if ($extents[$pageIndex]['count'] >= self::MIN_LONG_RUNS_OF_A_PAGE) {
                $own[$pageIndex] = new self($extents[$pageIndex]['left'], $extents[$pageIndex]['right']);
            }
        }

        $all = $own;
        foreach ($extents as $pageIndex => $extent) {
            $borrowed = isset($own[$pageIndex]) || $extent['count'] < self::MIN_LONG_RUNS_TO_BORROW_EDGES ? null : self::findOfNearestPage($own, $pageIndex);

            if ($borrowed !== null && abs($borrowed->left - $extent['left']) <= self::BORROWED_EDGE_TOLERANCE_PIXELS && abs($borrowed->right - $extent['right']) <= self::BORROWED_EDGE_TOLERANCE_PIXELS) {
                $all[$pageIndex] = $borrowed;
            }
        }

        return $all;
    }

    /**
     * @param list<FlowItem> $items
     * @param list<int>      $positions
     *
     * @return array{count: int, left: float, right: float} the number of long runs and their outermost edges
     */
    private static function measure(array $items, array $positions): array
    {
        $left = INF;
        $right = -INF;
        $count = 0;

        foreach ($positions as $position) {
            foreach ($items[$position]->line->runs ?? [] as $run) {
                if (mb_strlen(trim($run->text)) >= self::MIN_CHARACTERS_OF_A_LONG_RUN) {
                    ++$count;
                    $left = min($left, $run->left);
                    $right = max($right, $run->right);
                }
            }
        }

        return ['count' => $count, 'left' => $left, 'right' => $right];
    }

    /**
     * @param array<int, self> $own the pages that have edges of their own
     */
    private static function findOfNearestPage(array $own, int $pageIndex): ?self
    {
        foreach (self::DISTANCES_TO_BORROW_FROM as $distance) {
            $found = $own[$pageIndex - $distance] ?? $own[$pageIndex + $distance] ?? null;

            if ($found !== null) {
                return $found;
            }
        }

        return null;
    }
}
