<?php

declare(strict_types=1);

namespace PdfReader\Structure;

use PdfReader\Layout\DrawingBox;
use PdfReader\Layout\VectorRegion;

/**
 * The parts of a figure that is more than one picture: pictures and drawn graphics of a page that touch, directly or
 * through a chain of them, such as a map with its drawn legend. Two parts touch when their boxes overlap or lie at most
 * as far apart as images that are one picture (PagePictures). All positions are those of the page as it is read.
 *
 * Two pictures are never compared here: PagePictures has compared their images, and the boxes around two groups of images
 * may overlap although no image touches another.
 *
 * The boxes are compared as DrawingBox does it for the shapes of a drawing, here in pixels instead of points.
 *
 * @internal Helper of the structure stages, not part of the public API.
 */
final class FigureParts
{
    public static function touch(Picture|VectorRegion $part, VectorRegion $graphic): bool
    {
        return self::boxOf($part)->isNear(self::boxOf($graphic), PagePictures::TOUCH_DISTANCE_IN_PIXELS);
    }

    /**
     * How many figures the graphics are, together with the pictures that touch them. It is enough to keep the graphics of
     * each figure: a picture touches a figure here only through a graphic, so it joins figures but never starts one.
     *
     * @param list<VectorRegion> $graphics of one page
     * @param list<Picture>      $pictures of the same page; one that touches no graphic changes nothing
     */
    public static function countFigures(array $graphics, array $pictures): int
    {
        $figures = [];

        foreach ([...$graphics, ...$pictures] as $part) {
            $touchedFigures = array_filter(
                $figures,
                static fn(array $figure): bool => array_any($figure, static fn(VectorRegion $graphic): bool => self::touch($part, $graphic)),
            );
            $joinedFigure = array_merge($part instanceof VectorRegion ? [$part] : [], ...array_values($touchedFigures));

            if ($joinedFigure !== []) {
                $figures = [...array_diff_key($figures, $touchedFigures), $joinedFigure];
            }
        }

        return count($figures);
    }

    private static function boxOf(Picture|VectorRegion $part): DrawingBox
    {
        return new DrawingBox($part->left, $part->top, $part->right, $part->bottom);
    }
}
