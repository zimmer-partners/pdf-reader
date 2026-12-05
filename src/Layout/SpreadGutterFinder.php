<?php

declare(strict_types=1);

namespace PdfReader\Layout;

/**
 * Finds the gutter between the two pages of a double-page spread: an x in the middle third of the width where almost
 * no row has a fragment across it, and that is wide enough to be a gutter.
 *
 * @internal Helper of the column analysis, not part of the public API.
 */
final class SpreadGutterFinder
{
    private const MIN_GUTTER_WIDTH_IN_PIXELS = 12.0;

    /** Of the rows that have text on both sides of an x, this share must have no fragment across it. */
    private const MIN_SHARE_OF_ROWS_WITHOUT_CROSSING = 0.9;

    private const SCAN_STEP_IN_PIXELS = 1.0;

    /**
     * @param PageFragments $page the page of the spread
     *
     * @return float|null the middle of the widest gutter in the middle third, null when there is none
     */
    public function findCenterOfWidestGutter(PageFragments $page): ?float
    {
        $rows = FragmentRows::of($page->fragments);
        $widestStart = null;
        $widestEnd = null;
        $runStart = null;
        $runEnd = null;

        for ($x = $page->width / 3; $x <= 2 * $page->width / 3; $x += self::SCAN_STEP_IN_PIXELS) {
            if (!$this->isGutterAt($rows, $x)) {
                $runStart = null;
                continue;
            }

            $runStart ??= $x;
            $runEnd = $x;

            if ($widestStart === null || $widestEnd === null || $runEnd - $runStart > $widestEnd - $widestStart) {
                $widestStart = $runStart;
                $widestEnd = $runEnd;
            }
        }

        if ($widestStart === null || $widestEnd === null || $widestEnd - $widestStart < self::MIN_GUTTER_WIDTH_IN_PIXELS) {
            return null;
        }

        return ($widestStart + $widestEnd) / 2;
    }

    /**
     * @param list<non-empty-list<TextFragment>> $rows
     */
    private function isGutterAt(array $rows, float $x): bool
    {
        $rowsOnBothSides = 0;
        $rowsWithoutCrossing = 0;

        foreach ($rows as $row) {
            $hasTextLeft = false;
            $hasTextRight = false;
            $isCrossed = false;

            foreach ($row as $fragment) {
                $hasTextLeft = $hasTextLeft || $fragment->left < $x;
                $hasTextRight = $hasTextRight || $fragment->right > $x;
                $isCrossed = $isCrossed || ($fragment->left < $x && $fragment->right > $x);
            }

            if ($hasTextLeft && $hasTextRight) {
                ++$rowsOnBothSides;
                $rowsWithoutCrossing += $isCrossed ? 0 : 1;
            }
        }

        return $rowsOnBothSides > 0 && $rowsWithoutCrossing >= self::MIN_SHARE_OF_ROWS_WITHOUT_CROSSING * $rowsOnBothSides;
    }
}
