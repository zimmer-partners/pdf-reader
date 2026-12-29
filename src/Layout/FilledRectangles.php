<?php

declare(strict_types=1);

namespace PdfReader\Layout;

/**
 * What the rectangles of one filled path paint together. A rectangle inside another one may be a hole in it: a hollow
 * frame is often one path of two rectangles. The fill rule of SVG decides it from the rectangles around it and their
 * direction. Rectangles that only overlap are both taken as painted.
 *
 * @internal Helper of the vector graphics reader, not part of the public API.
 */
final class FilledRectangles
{
    /**
     * @param list<array{box: DrawingBox, direction: int}> $rectangles direction 1 or -1: which way round the path runs
     * @param int                                          $maxCount   of the rectangles, and of their pieces
     *
     * @return ?list<DrawingBox> the painted rectangles, those with a hole in pieces around it, the larger ones first; null
     *                           when they or their pieces are too many
     */
    public static function withoutHoles(array $rectangles, bool $isEvenOdd, int $maxCount): ?array
    {
        if (count($rectangles) > $maxCount) {
            return null;
        }

        $areaOf = static fn(array $rectangle): float => $rectangle['box']->width() * $rectangle['box']->height();
        usort($rectangles, static fn(array $a, array $b): int => $areaOf($b) <=> $areaOf($a));
        $pieces = [];

        foreach ($rectangles as $index => ['box' => $box, 'direction' => $direction]) {
            $winding = $direction;

            for ($larger = 0; $larger < $index; ++$larger) {
                if (self::isInside($box, $rectangles[$larger]['box'])) {
                    $winding += $isEvenOdd ? 1 : $rectangles[$larger]['direction'];
                }
            }

            if ($isEvenOdd ? $winding % 2 !== 0 : $winding !== 0) {
                $pieces[] = $box;
            } else {
                $pieces = array_merge(...array_map(static fn(DrawingBox $piece): array => self::piecesAround($box, $piece), $pieces));
            }

            if (count($pieces) > $maxCount) {
                return null;
            }
        }

        return $pieces;
    }

    private static function isInside(DrawingBox $box, DrawingBox $other): bool
    {
        return $box->left >= $other->left && $box->top >= $other->top && $box->right <= $other->right && $box->bottom <= $other->bottom;
    }

    /**
     * @return list<DrawingBox> what the hole leaves of the box: above, below, on the left and on the right of the hole
     */
    private static function piecesAround(DrawingBox $hole, DrawingBox $box): array
    {
        $cut = $box->intersectedWith($hole);

        if ($cut === null) {
            return [$box];
        }

        $pieces = [
            new DrawingBox($box->left, $box->top, $box->right, $cut->top),
            new DrawingBox($box->left, $cut->bottom, $box->right, $box->bottom),
            new DrawingBox($box->left, $cut->top, $cut->left, $cut->bottom),
            new DrawingBox($cut->right, $cut->top, $box->right, $cut->bottom),
        ];

        return array_values(array_filter($pieces, static fn(DrawingBox $piece): bool => $piece->width() > 0.0 && $piece->height() > 0.0));
    }
}
