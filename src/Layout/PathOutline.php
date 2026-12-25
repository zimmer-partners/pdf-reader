<?php

declare(strict_types=1);

namespace PdfReader\Layout;

/**
 * Measures how much of its own box the outline of an SVG path fills: a rectangle fills it completely, a triangle half of
 * it. That tells a plain area, on which a text may stand, from a shape that draws something.
 *
 * The measure is an estimate: a curve counts as the straight lines through its control points, and of several subpaths
 * only the largest counts, because neither overlaps nor holes are worked out.
 *
 * @internal Helper of the drawing reader, not part of the public API.
 */
final class PathOutline
{
    /**
     * The area of the largest subpath, every subpath taken as closed, divided by the area of the box around all points
     * of the path data. 0 for a box without area and for path data with another command than M, L, C, Q or Z. More than 1
     * is possible for an outline traced more than once; the caller only asks whether the share reaches its bound.
     */
    public static function shareOfBoxFilled(string $pathData): float
    {
        $left = $top = INF;
        $right = $bottom = -INF;
        $startX = $startY = $previousX = $previousY = 0.0;
        $doubledArea = $largestDoubledArea = 0.0;

        foreach (self::pointsOf($pathData) as [$x, $y, $startsSubpath]) {
            [$left, $right] = [min($left, $x), max($right, $x)];
            [$top, $bottom] = [min($top, $y), max($bottom, $y)];

            if ($startsSubpath) {
                $largestDoubledArea = max($largestDoubledArea, abs($doubledArea));
                [$startX, $startY, $doubledArea] = [$x, $y, 0.0];
            } else {
                // Measured from the start of the subpath, so the line that closes it adds nothing to the sum.
                $doubledArea += ($previousX - $startX) * ($y - $startY) - ($x - $startX) * ($previousY - $startY);
            }

            [$previousX, $previousY] = [$x, $y];
        }

        if ($right <= $left || $bottom <= $top) {
            return 0.0;
        }

        return max($largestDoubledArea, abs($doubledArea)) / 2 / (($right - $left) * ($bottom - $top));
    }

    /**
     * The points one at a time, so that a path of 1 MB never stands in memory as a list of them.
     *
     * @return \Generator<int, array{float, float, bool}> x, y and whether a subpath starts there
     */
    private static function pointsOf(string $pathData): \Generator
    {
        if (preg_match(PathSegments::OTHER_COMMAND_PATTERN, $pathData) === 1) {
            return;
        }

        $startsSubpath = false;
        $pendingX = null;
        $offset = 0;

        while (preg_match(PathSegments::COMMAND_OR_NUMBER_PATTERN, $pathData, $match, PREG_OFFSET_CAPTURE, $offset) === 1) {
            [$token, $position] = $match[0];
            $offset = $position + strlen($token);

            if (ctype_alpha($token)) {
                $startsSubpath = $startsSubpath || $token === 'M';
            } elseif ($pendingX === null) {
                $pendingX = (float) $token;
            } else {
                yield [$pendingX, (float) $token, $startsSubpath];
                [$pendingX, $startsSubpath] = [null, false];
            }
        }
    }
}
