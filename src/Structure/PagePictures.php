<?php

declare(strict_types=1);

namespace PdfReader\Structure;

use PdfReader\Layout\PdfImage;
use PdfReader\Layout\PlacedImage;
use PdfReader\Layout\SvgDrawingReader;

/**
 * The pictures of every page: the images that its drawing places, joined when they touch, directly or through a chain of
 * them. So a photograph that the PDF holds cut into pieces is one picture. Two images touch when their boxes overlap or
 * lie at most as far apart as the shapes that the drawing reader joins.
 *
 * A repeated image (a logo, the band at the foot of every slide) is no picture and leaves before the joining, else it
 * would tie the pictures beside it together. An image is repeated when the list of images holds entries of its size in
 * pixels for its page and the object of every one of them stands on more pages than a figure may; the size is all that
 * the drawing and the list have in common.
 *
 * @internal Helper of the structure stages, not part of the public API.
 */
final readonly class PagePictures
{
    private const TOUCH_DISTANCE_IN_PIXELS = SvgDrawingReader::JOIN_DISTANCE_POINTS * SvgDrawingReader::PIXELS_PER_POINT;

    /**
     * @param array<int, list<Picture>>        $picturesByPageIndex
     * @param array<int, array<string, true>>  $placedSizesByPageIndex the sizes in pixels, named by sizeKey()
     */
    private function __construct(
        private array $picturesByPageIndex,
        private array $placedSizesByPageIndex,
    ) {}

    /**
     * @param list<PlacedImage> $placedImages
     * @param list<PdfImage>    $images       without soft masks
     */
    public static function of(array $placedImages, array $images): self
    {
        $isRepeatedByPageIndexAndSize = self::isRepeatedByPageIndexAndSize($images);
        $placedSizesByPageIndex = [];
        $imagesByPageIndex = [];

        foreach ($placedImages as $placedImage) {
            $size = self::sizeKey($placedImage->widthPixels, $placedImage->heightPixels);
            $placedSizesByPageIndex[$placedImage->pageIndex][$size] = true;

            if (!($isRepeatedByPageIndexAndSize[$placedImage->pageIndex][$size] ?? false)) {
                $imagesByPageIndex[$placedImage->pageIndex][] = $placedImage;
            }
        }

        return new self(
            array_map(static fn(array $imagesOfThePage): array => self::joinImagesThatTouch($imagesOfThePage), $imagesByPageIndex),
            $placedSizesByPageIndex,
        );
    }

    /**
     * @return list<Picture> from top to bottom, then from left to right
     */
    public function onPage(int $pageIndex): array
    {
        return $this->picturesByPageIndex[$pageIndex] ?? [];
    }

    /**
     * Whether the drawing of the page places an image of this size in pixels, a repeated one too.
     */
    public function placesTheSize(int $pageIndex, int $widthPixels, int $heightPixels): bool
    {
        return isset($this->placedSizesByPageIndex[$pageIndex][self::sizeKey($widthPixels, $heightPixels)]);
    }

    /**
     * @param list<PdfImage> $images without soft masks
     *
     * @return array<int, array<string, bool>> page index => size => whether every object of that size is repeated
     */
    private static function isRepeatedByPageIndexAndSize(array $images): array
    {
        $pagesByObject = [];
        foreach ($images as $image) {
            $pagesByObject[$image->objectId][$image->page] = true;
        }

        $isRepeated = [];
        foreach ($images as $image) {
            $pageIndex = $image->page - 1;
            $size = self::sizeKey($image->widthPixels, $image->heightPixels);
            $isRepeated[$pageIndex][$size] = ($isRepeated[$pageIndex][$size] ?? true)
                && count($pagesByObject[$image->objectId]) > FigureFilter::MAX_PAGES_PER_OBJECT;
        }

        return $isRepeated;
    }

    private static function sizeKey(int $widthPixels, int $heightPixels): string
    {
        return $widthPixels . 'x' . $heightPixels;
    }

    /**
     * Goes through the images from top to bottom. A group that ends too far above an image is finished, because every
     * later image starts even lower; so a page with thousands of images compares only those near each other in height.
     *
     * @param non-empty-list<PlacedImage> $images of one page
     *
     * @return list<Picture> from top to bottom, then from left to right
     */
    private static function joinImagesThatTouch(array $images): array
    {
        usort($images, static fn(PlacedImage $one, PlacedImage $other): int => $one->top <=> $other->top);

        $finishedGroups = [];
        $openGroups = [];
        foreach ($images as $image) {
            $joinedGroup = [$image];

            foreach ($openGroups as $key => $group) {
                if (array_any($group, static fn(PlacedImage $member): bool => $member->isNear($image, self::TOUCH_DISTANCE_IN_PIXELS))) {
                    array_push($joinedGroup, ...$group);
                    unset($openGroups[$key]);
                } elseif (array_all($group, static fn(PlacedImage $member): bool => $member->bottom < $image->top - self::TOUCH_DISTANCE_IN_PIXELS)) {
                    $finishedGroups[] = $group;
                    unset($openGroups[$key]);
                }
            }

            $openGroups[] = $joinedGroup;
        }

        $pictures = array_map(self::pictureAround(...), [...$finishedGroups, ...array_values($openGroups)]);
        usort($pictures, static fn(Picture $one, Picture $other): int => [$one->top, $one->left] <=> [$other->top, $other->left]);

        return $pictures;
    }

    /**
     * @param non-empty-list<PlacedImage> $images of one page
     */
    private static function pictureAround(array $images): Picture
    {
        return new Picture(
            $images[0]->pageIndex,
            min(array_column($images, 'top')),
            min(array_column($images, 'left')),
            max(array_column($images, 'bottom')),
            max(array_column($images, 'right')),
            $images[0]->sheetWidth,
            $images[0]->sheetHeight,
        );
    }
}
