<?php

declare(strict_types=1);

namespace PdfReader\Structure;

use PdfReader\Layout\LayoutRun;

/**
 * The left and the right edge of the body text of a page: the outermost edges of its long runs that share their left edge
 * with another long run (the lines of the body text start at one edge; the title or the caption of a chart stands alone and
 * would move the edge beyond a gloss beside the text). A page with fewer than eight long runs (a page that is mostly a table,
 * a chapter end) or none that share a left edge has no edges of its own. If it has at least three, it takes the
 * edges of the nearest page that has edges of its own and whose outer edges agree with those of its long runs (within four
 * pixels): the pages of a bound report are set alike, the left and the right pages are mirrored, so the page of the same parity
 * at a distance of two or four pages is tried first (both sides of a distance), then the pages next to it. A page of another kind
 * at the nearest distance (a table page) is passed over. A page whose few long runs agree with none is another kind of page (a
 * list of persons in four columns) and has none.
 *
 * @internal Helper of the structure stages, not part of the public API.
 */
final readonly class BodyEdges
{
    private const MIN_CHARACTERS_OF_A_LONG_RUN = 45;
    private const MIN_LONG_RUNS_OF_A_PAGE = 8;
    private const MIN_LONG_RUNS_TO_BORROW_EDGES = 3;
    private const SHARED_LEFT_EDGE_TOLERANCE_PIXELS = 3.0;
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

            if ($extents[$pageIndex]['count'] >= self::MIN_LONG_RUNS_OF_A_PAGE && $extents[$pageIndex]['left'] !== INF) {
                $own[$pageIndex] = new self($extents[$pageIndex]['left'], $extents[$pageIndex]['right']);
            }
        }

        $all = $own;
        foreach ($extents as $pageIndex => $extent) {
            $borrowed = isset($own[$pageIndex]) || $extent['count'] < self::MIN_LONG_RUNS_TO_BORROW_EDGES ? null : self::findOfNearestPageThatAgrees($own, $pageIndex, $extent['left'], $extent['right']);

            if ($borrowed !== null) {
                $all[$pageIndex] = $borrowed;
            }
        }

        return $all;
    }

    /**
     * @param list<FlowItem> $items
     * @param list<int>      $positions
     *
     * @return array{count: int, left: float, right: float} the number of long runs and the outermost edges of those that share
     *                                                    their left edge with another one (INF and -INF where none does)
     */
    private static function measure(array $items, array $positions): array
    {
        $longRuns = [];

        foreach ($positions as $position) {
            foreach ($items[$position]->line->runs ?? [] as $run) {
                if (mb_strlen(trim($run->text)) >= self::MIN_CHARACTERS_OF_A_LONG_RUN) {
                    $longRuns[] = $run;
                }
            }
        }

        $left = INF;
        $right = -INF;

        foreach ($longRuns as $index => $run) {
            if (self::sharesItsLeftEdge($longRuns, $index)) {
                $left = min($left, $run->left);
                $right = max($right, $run->right);
            }
        }

        return ['count' => count($longRuns), 'left' => $left, 'right' => $right];
    }

    /**
     * @param list<LayoutRun> $runs
     */
    private static function sharesItsLeftEdge(array $runs, int $index): bool
    {
        foreach ($runs as $other => $run) {
            if ($other !== $index && abs($run->left - $runs[$index]->left) <= self::SHARED_LEFT_EDGE_TOLERANCE_PIXELS) {
                return true;
            }
        }

        return false;
    }

    /**
     * The edges of the nearest page that has edges of its own and agrees with the few long runs of this page: a page on one
     * side of the same distance can be a page of another kind (a table page), so the page on the other side is looked at, too.
     *
     * @param array<int, self> $own the pages that have edges of their own
     */
    private static function findOfNearestPageThatAgrees(array $own, int $pageIndex, float $left, float $right): ?self
    {
        foreach (self::DISTANCES_TO_BORROW_FROM as $distance) {
            foreach ([$own[$pageIndex - $distance] ?? null, $own[$pageIndex + $distance] ?? null] as $found) {
                if ($found !== null && abs($found->left - $left) <= self::BORROWED_EDGE_TOLERANCE_PIXELS && abs($found->right - $right) <= self::BORROWED_EDGE_TOLERANCE_PIXELS) {
                    return $found;
                }
            }
        }

        return null;
    }
}
