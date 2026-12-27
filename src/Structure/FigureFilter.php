<?php

declare(strict_types=1);

namespace PdfReader\Structure;

use PdfReader\Layout\PageSize;
use PdfReader\Layout\PdfImage;
use PdfReader\Layout\PlacedImage;
use PdfReader\Layout\SvgDrawingReader;

/**
 * Tells the figures of a PDF from the other images. A figure is printed at least one inch wide and high, is no soft mask
 * (the transparency of another image), its object appears on at most two pages, and it is at most four times as long as
 * it is wide or stands alone on its page. So logos of the letterhead (repeated, flat), signatures (less than an inch
 * high), icons and thin strips do not count.
 *
 * The bound of four to one keeps strips out: one piece of a photograph that the PDF holds cut into pieces, the shadow
 * under a title panel. A diagram may be as wide as they are (24.1391.01, page 9), and no ratio tells them apart, but the
 * drawing of the page does: a piece touches the other pieces, and a soft shadow is not placed there as an image of its
 * size. So a wider image counts when the drawing places it and no other image there touches it. That lets in every wide
 * image that stands alone, also a banner, if it is an inch high and on at most two pages. Without a known place the
 * bound holds.
 *
 * A scanned PDF with a text layer shows its pages as images; they are no figures. When the page sizes are known, an
 * image that covers at least 90 % of its page in both directions, turned by a quarter or not, is a scanned page (a
 * figure that fills a page with a margin covers less in one direction at least). And when almost every page of a
 * document of three or more pages carries exactly one image of its own that fills at least half of the page, the whole
 * document is a scan (scanned with a margin) and shows no figures at all.
 *
 * @internal Helper of the structure stages, not part of the public API.
 */
final class FigureFilter
{
    private const MIN_PRINTED_INCHES = 1.0;
    /** A longer image is a figure only when it stands alone. */
    private const MAX_ASPECT_RATIO = 4.0;
    private const MAX_PAGES_PER_OBJECT = 2;
    private const MIN_SCANNED_PAGE_COVER = 0.9;
    private const MIN_SCAN_IMAGE_COVER = 0.5;
    private const MIN_SCAN_PAGE_SHARE = 0.9;
    private const MIN_SCAN_PAGES = 3;
    /** Images at most this far apart touch each other. */
    private const TOUCH_DISTANCE_IN_PIXELS = SvgDrawingReader::JOIN_DISTANCE_POINTS * SvgDrawingReader::PIXELS_PER_POINT;

    /**
     * @param list<PdfImage>    $images
     * @param list<PageSize>    $pageSizes    by page index (page 1 at 0); empty when unknown
     * @param list<PlacedImage> $placedImages the images as the drawings of the pages place them; empty when unknown
     *
     * @return array<int, int> page (from 1) => number of figures on it, by page
     */
    public function figureCountsByPage(array $images, array $pageSizes = [], array $placedImages = []): array
    {
        $images = array_values(array_filter($images, static fn(PdfImage $image): bool => !$image->isSoftMask));

        $pagesByObject = [];
        foreach ($images as $image) {
            $pagesByObject[$image->objectId][$image->page] = true;
        }

        if ($this->isScan($images, $pagesByObject, $pageSizes)) {
            return [];
        }

        $placedImagesByPageIndex = [];
        foreach ($placedImages as $placedImage) {
            $placedImagesByPageIndex[$placedImage->pageIndex][] = $placedImage;
        }

        $objectsByPage = [];
        foreach ($images as $image) {
            if ($this->hasTheSizeOfAFigure($image, $pageSizes[$image->page - 1] ?? null)
                && count($pagesByObject[$image->objectId]) <= self::MAX_PAGES_PER_OBJECT
                && ($image->aspectRatio() <= self::MAX_ASPECT_RATIO || $this->standsAlone($image, $placedImagesByPageIndex[$image->page - 1] ?? []))) {
                $objectsByPage[$image->page][$image->objectId] = true;
            }
        }

        ksort($objectsByPage);

        return array_map('count', $objectsByPage);
    }

    private function hasTheSizeOfAFigure(PdfImage $image, ?PageSize $pageSize): bool
    {
        return $image->printedWidthInches() >= self::MIN_PRINTED_INCHES
            && $image->printedHeightInches() >= self::MIN_PRINTED_INCHES
            && !$this->covers($image, $pageSize, self::MIN_SCANNED_PAGE_COVER);
    }

    /**
     * Whether the drawing of the page places the image and no other image touches it. The size in pixels tells which
     * placed image it is; when several have that size, each of them must stand alone. An image drawn over itself is
     * placed twice with equal values, so the positions in the list tell the others from the one asked.
     *
     * @param list<PlacedImage> $placedImagesOfThePage
     */
    private function standsAlone(PdfImage $image, array $placedImagesOfThePage): bool
    {
        $ofTheSameSize = array_filter(
            $placedImagesOfThePage,
            static fn(PlacedImage $placed): bool => $placed->widthPixels === $image->widthPixels && $placed->heightPixels === $image->heightPixels,
        );

        foreach ($ofTheSameSize as $position => $place) {
            foreach ($placedImagesOfThePage as $otherPosition => $other) {
                if ($otherPosition !== $position && $place->isNear($other, self::TOUCH_DISTANCE_IN_PIXELS)) {
                    return false;
                }
            }
        }

        return $ofTheSameSize !== [];
    }

    /**
     * Whether almost every page carries exactly one image of its own (an object on no other page) that fills at least
     * half of the page.
     *
     * @param list<PdfImage>                $images        without soft masks
     * @param array<int, array<int, true>>  $pagesByObject object id => pages it appears on
     * @param list<PageSize>                $pageSizes
     */
    private function isScan(array $images, array $pagesByObject, array $pageSizes): bool
    {
        $pageCount = $pageSizes !== [] ? count($pageSizes) : max([0, ...array_map(static fn(PdfImage $image): int => $image->page, $images)]);

        if ($pageCount < self::MIN_SCAN_PAGES) {
            return false;
        }

        $ownObjectsByPage = [];
        $largeOwnObjectsByPage = [];
        foreach ($images as $image) {
            if (count($pagesByObject[$image->objectId]) === 1) {
                $ownObjectsByPage[$image->page][$image->objectId] = true;
                $pageSize = $pageSizes[$image->page - 1] ?? null;
                if ($pageSize === null || !$pageSize->isKnown() || $this->covers($image, $pageSize, self::MIN_SCAN_IMAGE_COVER)) {
                    $largeOwnObjectsByPage[$image->page][$image->objectId] = true;
                }
            }
        }

        $scannedPages = 0;
        foreach ($ownObjectsByPage as $page => $objects) {
            if (count($objects) === 1 && isset($largeOwnObjectsByPage[$page])) {
                ++$scannedPages;
            }
        }

        return $scannedPages >= self::MIN_SCAN_PAGE_SHARE * $pageCount;
    }

    /**
     * Whether the image covers at least the given share of its page in both directions; false when the page size is not
     * known. The image may be turned by a quarter: a page stored as landscape with a rotation of 90 or 270 degrees is shown
     * as portrait, and poppler 20.11 reports the resolution of its scan along the shown page, poppler 26.10 along the
     * stored one (26.5165.01). Both ways of reading must give the same answer, so the sides may be taken either way round.
     */
    private function covers(PdfImage $image, ?PageSize $pageSize, float $share): bool
    {
        if ($pageSize === null || !$pageSize->isKnown()) {
            return false;
        }

        $width = $image->printedWidthInches();
        $height = $image->printedHeightInches();

        return ($width >= $share * $pageSize->widthInches && $height >= $share * $pageSize->heightInches)
            || ($width >= $share * $pageSize->heightInches && $height >= $share * $pageSize->widthInches);
    }
}
