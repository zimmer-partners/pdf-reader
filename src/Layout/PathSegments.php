<?php

declare(strict_types=1);

namespace PdfReader\Layout;

/**
 * Splits the data of an SVG path into its subpaths of straight segments. A subpath with a curve (a rounded box) is left
 * out; path data with another command than M, L, C, Q or Z gives nothing, because only these commands carry nothing but
 * absolute coordinate pairs.
 *
 * @internal Helper of the drawing reader, not part of the public API.
 */
final class PathSegments
{
    public const COMMAND_OR_NUMBER_PATTERN = '/[A-Za-z]|[-+]?(?:\d+\.?\d*|\.\d+)(?:[eE][-+]?\d+)?/';

    /**
     * @return list<array{points: list<array{float, float}>, isClosed: bool}>
     */
    public static function of(string $pathData): array
    {
        preg_match_all(self::COMMAND_OR_NUMBER_PATTERN, $pathData, $matches);

        $subpaths = [];
        $points = [];
        $isClosed = false;
        $isCurved = false;
        $pendingX = null;

        foreach ($matches[0] as $token) {
            if (ctype_alpha($token)) {
                if (!in_array($token, ['M', 'L', 'C', 'Q', 'Z'], true)) {
                    return [];
                }

                if ($token === 'M') {
                    self::appendSubpath($subpaths, $points, $isClosed, $isCurved);
                    [$points, $isClosed, $isCurved] = [[], false, false];
                }

                $isClosed = $isClosed || $token === 'Z';
                $isCurved = $isCurved || $token === 'C' || $token === 'Q';
                continue;
            }

            if ($pendingX === null) {
                $pendingX = (float) $token;
                continue;
            }

            $points[] = [$pendingX, (float) $token];
            $pendingX = null;
        }

        self::appendSubpath($subpaths, $points, $isClosed, $isCurved);

        return $subpaths;
    }

    /**
     * @param list<array{points: list<array{float, float}>, isClosed: bool}> $subpaths
     * @param list<array{float, float}>                                      $points
     */
    private static function appendSubpath(array &$subpaths, array $points, bool $isClosed, bool $isCurved): void
    {
        if (!$isCurved && count($points) >= 2) {
            $subpaths[] = ['points' => $points, 'isClosed' => $isClosed];
        }
    }
}
