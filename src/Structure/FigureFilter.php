<?php

declare(strict_types=1);

namespace PdfReader\Structure;

use PdfReader\Layout\PageSize;
use PdfReader\Layout\PdfImage;

/**
 * Tells the figures of a PDF from the other images. Where the drawing of a page places the images, a figure is a picture
 * as a reader sees it (PagePictures): the images that touch count once together, and a repeated image is none (its object
 * stands on more than two pages). It is at least an inch wide and high, measured on what can be seen. So logos of the
 * letterhead (repeated), signatures (less than an inch high) and icons do not count, the pieces of a photograph count once,
 * and a figure cut out of a scan counts by its cut.
 *
 * An image that the drawing does not place, or whose page has no drawing, is judged from the list of images, which knows
 * no place: it is printed at least an inch wide and high, is no soft mask (the transparency of another image), its object
 * stands on at most two pages and it is at most four times as long as wide. The bound of four to one holds only there. It
 * keeps strips out, such as one piece of a photograph, and with them a wide diagram; no ratio tells the two apart, only the
 * place does (24.1391.01, page 9).
 *
 * An image that covers at least 90 % of its page in both directions is a figure as long as no running text stands on the
 * page: a title photograph or a scanned plan with at most twelve lines, the bound that also tells the labels of a drawn
 * shape from text (GraphicRegionFilter). Under more lines it is the background of the page or the scan behind its text
 * layer. All lines of the page count, because an image of that size lies under nearly all of them.
 *
 * A scanned PDF with a text layer shows its pages as images. In two cases they are no figures, however few lines they have:
 * on a page that was emptied as a scan page, and in a document that is a scan as a whole, that is one of three or more
 * pages of which almost every one carries exactly one image of its own that fills at least half of the page (so a scan with
 * a margin counts too). Such a page or document shows no figures at all. Any other scanned page, such as that of a document
 * of two pages, follows its lines like every image that covers its page.
 *
 * @internal Helper of the structure stages, not part of the public API.
 */
final class FigureFilter
{
    private const MIN_PRINTED_INCHES = 1.0;
    /** Only for an image without a known place. */
    private const MAX_ASPECT_RATIO = 4.0;
    /** The image of an object on more pages is repeated (a logo, a band at the foot of every page). */
    public const MAX_PAGES_PER_OBJECT = 2;
    private const MIN_FULL_PAGE_COVER = 0.9;
    private const MIN_SCAN_IMAGE_COVER = 0.5;
    private const MIN_SCAN_PAGE_SHARE = 0.9;
    private const MIN_SCAN_PAGES = 3;

    /**
     * @return array<int, int> page (from 1) => number of figures on it, by page
     */
    public function figureCountsByPage(StructureDraft $draft): array
    {
        $images = $this->imagesWithoutSoftMasks($draft->images);

        $pagesByObject = [];
        foreach ($images as $image) {
            $pagesByObject[$image->objectId][$image->page] = true;
        }

        if ($this->isScan($images, $pagesByObject, $draft->pageSizes)) {
            return [];
        }

        $pagePictures = $this->pagePicturesOf($draft);
        $countsByPage = $this->countFiguresOfTheList($draft, $images, $pagesByObject, $pagePictures);

        foreach ($this->countPicturesThatAreFigures($draft, $pagePictures) as $pageIndex => $count) {
            // The list counts the pages from 1, a drawing from 0.
            $countsByPage[$pageIndex + 1] = ($countsByPage[$pageIndex + 1] ?? 0) + $count;
        }

        ksort($countsByPage);

        return $countsByPage;
    }

    private function pagePicturesOf(StructureDraft $draft): PagePictures
    {
        return PagePictures::of($draft->placedImages, $this->imagesWithoutSoftMasks($draft->images));
    }

    /**
     * @param list<PdfImage> $images
     *
     * @return list<PdfImage>
     */
    private function imagesWithoutSoftMasks(array $images): array
    {
        return array_values(array_filter($images, static fn(PdfImage $image): bool => !$image->isSoftMask));
    }

    /**
     * @return array<int, int> page index (from 0) => number of figures among the pictures of the page
     */
    private function countPicturesThatAreFigures(StructureDraft $draft, PagePictures $pagePictures): array
    {
        $pageIndexes = array_unique(array_column($draft->placedImages, 'pageIndex'));
        $counts = [];

        foreach (array_diff($pageIndexes, $draft->emptiedPageIndexes) as $pageIndex) {
            $counts[$pageIndex] = count(array_filter(
                $pagePictures->onPage($pageIndex),
                fn(Picture $picture): bool => $this->isFigure($draft, $picture),
            ));
        }

        return array_filter($counts);
    }

    private function isFigure(StructureDraft $draft, Picture $picture): bool
    {
        return $picture->widthInches() >= self::MIN_PRINTED_INCHES
            && $picture->heightInches() >= self::MIN_PRINTED_INCHES
            && !$this->isBackgroundOfItsPage($draft, $picture);
    }

    private function isBackgroundOfItsPage(StructureDraft $draft, Picture $picture): bool
    {
        return $picture->coversItsSheet(self::MIN_FULL_PAGE_COVER) && $this->hasRunningText($draft, $picture->pageIndex);
    }

    /**
     * Whether more lines stand on the page than the labels of a drawn shape may have.
     */
    private function hasRunningText(StructureDraft $draft, int $pageIndex): bool
    {
        return ($draft->lineCountsByPage[$pageIndex] ?? 0) > GraphicRegionFilter::MAX_LINES_PER_SHAPE;
    }

    /**
     * Counts the figures among the images that no drawing places, every object once per page.
     *
     * @param list<PdfImage>               $images        without soft masks
     * @param array<int, array<int, true>> $pagesByObject object id => pages it appears on
     *
     * @return array<int, int> page (from 1) => number of figures
     */
    private function countFiguresOfTheList(StructureDraft $draft, array $images, array $pagesByObject, PagePictures $pagePictures): array
    {
        $objectsByPage = [];

        foreach ($images as $image) {
            if (!in_array($image->page - 1, $draft->emptiedPageIndexes, true)
                && !$pagePictures->placesTheSize($image->page - 1, $image->widthPixels, $image->heightPixels)
                && $image->printedWidthInches() >= self::MIN_PRINTED_INCHES
                && $image->printedHeightInches() >= self::MIN_PRINTED_INCHES
                && !$this->isEntryTheBackgroundOfItsPage($draft, $image)
                && count($pagesByObject[$image->objectId]) <= self::MAX_PAGES_PER_OBJECT
                && $image->aspectRatio() <= self::MAX_ASPECT_RATIO) {
                $objectsByPage[$image->page][$image->objectId] = true;
            }
        }

        return array_map('count', $objectsByPage);
    }

    private function isEntryTheBackgroundOfItsPage(StructureDraft $draft, PdfImage $image): bool
    {
        $pageIndex = $image->page - 1;

        return $this->covers($image, $draft->pageSizes[$pageIndex] ?? null, self::MIN_FULL_PAGE_COVER)
            && $this->hasRunningText($draft, $pageIndex);
    }

    /**
     * Whether almost every page carries exactly one image of its own (an object on no other page) that fills at least
     * half of the page. An image whose resolution is unknown, such as one pixel stretched over the page, has no size to
     * compare with a known page and is left out. On a page of unknown size nothing can be compared; there every image
     * counts as large.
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
            $pageSize = $pageSizes[$image->page - 1] ?? null;
            $isPageSizeKnown = $pageSize !== null && $pageSize->isKnown();

            if (count($pagesByObject[$image->objectId]) === 1 && (!$isPageSizeKnown || $this->hasKnownPrintedSize($image))) {
                $ownObjectsByPage[$image->page][$image->objectId] = true;
                if (!$isPageSizeKnown || $this->covers($image, $pageSize, self::MIN_SCAN_IMAGE_COVER)) {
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

    private function hasKnownPrintedSize(PdfImage $image): bool
    {
        return $image->printedWidthInches() > 0.0 && $image->printedHeightInches() > 0.0;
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
