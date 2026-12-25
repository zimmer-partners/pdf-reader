<?php

declare(strict_types=1);

namespace PdfReader\Layout;

/**
 * Splits the data of an SVG path into its subpaths of straight segments. A subpath with a curve (a rounded box) is left
 * out, and so is one of more than 1000 points (the outline of a map or a chart, no border); path data with another command
 * than M, L, C, Q or Z gives nothing, because only these commands carry nothing but absolute coordinate pairs. How many
 * subpaths were left out is the return value, for a caller that must know whether it saw the whole path.
 *
 * The data is read token by token and the subpaths are given one at a time, so that a path of 1 MB never stands in memory
 * as hundred thousands of tokens and points.
 *
 * @internal Helper of the drawing reader, not part of the public API.
 */
final class PathSegments
{
    public const COMMAND_OR_NUMBER_PATTERN = '/[A-Za-z]|[-+]?(?:\d+\.?\d*|\.\d+)(?:[eE][-+]?\d+)?/';

    /** A letter that is no command of a path of straight lines and curves (e and E belong to numbers). */
    private const OTHER_COMMAND_PATTERN = '/(?![MLCQZeE])[A-Za-z]/';
    private const MAX_POINTS_PER_SUBPATH = 1000;

    /**
     * @return \Generator<int, array{points: list<array{float, float}>, isClosed: bool}, mixed, int> returns the number
     *         of subpaths left out; a lone move-to is no subpath and does not count
     */
    public static function of(string $pathData): \Generator
    {
        if (preg_match(self::OTHER_COMMAND_PATTERN, $pathData) === 1) {
            return 0;
        }

        $points = [];
        $isClosed = false;
        $isLeftOut = false;
        $leftOutCount = 0;
        $pendingX = null;
        $offset = 0;

        while (preg_match(self::COMMAND_OR_NUMBER_PATTERN, $pathData, $match, PREG_OFFSET_CAPTURE, $offset) === 1) {
            [$token, $position] = $match[0];
            $offset = $position + strlen($token);

            if (ctype_alpha($token)) {
                if ($token === 'M') {
                    if (!$isLeftOut && count($points) >= 2) {
                        yield ['points' => $points, 'isClosed' => $isClosed];
                    }

                    $leftOutCount += $isLeftOut ? 1 : 0;
                    [$points, $isClosed, $isLeftOut] = [[], false, false];
                }

                $isClosed = $isClosed || $token === 'Z';
                $isLeftOut = $isLeftOut || $token === 'C' || $token === 'Q';
                continue;
            }

            if ($pendingX === null) {
                $pendingX = (float) $token;
                continue;
            }

            $isLeftOut = $isLeftOut || count($points) >= self::MAX_POINTS_PER_SUBPATH;

            if (!$isLeftOut) {
                $points[] = [$pendingX, (float) $token];
            }

            $pendingX = null;
        }

        if (!$isLeftOut && count($points) >= 2) {
            yield ['points' => $points, 'isClosed' => $isClosed];
        }

        return $leftOutCount + ($isLeftOut ? 1 : 0);
    }
}
