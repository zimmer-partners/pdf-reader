<?php

declare(strict_types=1);

namespace PdfReader\Structure;

use PdfReader\Layout\PageSize;
use PdfReader\Layout\PdfImage;
use PdfReader\Layout\VectorRegion;

/**
 * Tells the figures of a PDF from the other images. Where the drawing of a page places the images, a figure is a picture
 * as a reader sees it (PagePictures): the images that touch count once together, and a repeated image is none (its object
 * stands on more than two pages). It is at least an inch wide and high, measured on what can be seen. So logos of the
 * letterhead (repeated), signatures (less than an inch high) and icons do not count, the pieces of a photograph count once,
 * and a figure cut out of a scan counts by its cut.
 *
 * A picture and a drawn graphic that touch are one figure (FigureParts), so a map with a drawn legend counts once and has
 * one hint: a figure hint stands for everything that a pixel image is part of, a graphic hint only for what is drawn
 * throughout. A picture of any size does that, also one under an inch (the pattern in a chart), because the graphic is
 * large enough. A repeated image and the background of the page do not, else one background would turn every chart on it
 * into a figure.
 * VectorFigureStage asks graphicsInFigures() which graphics lose their graphic hint and hands them on in the draft;
 * figureCountsByPage() counts them. Both take the pictures from the same place, so no graphic loses its hint uncounted.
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
        $imagesAndPictures = $this->imagesAndPicturesUnlessScan($draft);

        if ($imagesAndPictures === null) {
            return [];
        }

        [$images, $pagesByObject, $pagePictures] = $imagesAndPictures;
        $countsByPage = $this->countFiguresOfTheList($draft, $images, $pagesByObject, $pagePictures);

        foreach ($this->picturesByPageIndex($draft, $pagePictures) as $pageIndex => $pictures) {
            // The list counts the pages from 1, a drawing from 0.
            $countsByPage[$pageIndex + 1] = ($countsByPage[$pageIndex + 1] ?? 0) + $this->countFiguresWithPictures($pageIndex, $pictures, $draft->graphicsInFigures);
        }

        $countsByPage = array_filter($countsByPage);
        ksort($countsByPage);

        return $countsByPage;
    }

    /**
     * The graphics that are one figure with a picture of their page, because it touches them. They get no graphic hint;
     * figureCountsByPage() counts them once the draft holds them.
     *
     * @param list<VectorRegion> $graphics graphics that would get a graphic hint, in the positions of the page
     *
     * @return list<VectorRegion> in the order given
     */
    public function graphicsInFigures(StructureDraft $draft, array $graphics): array
    {
        $imagesAndPictures = $this->imagesAndPicturesUnlessScan($draft);

        if ($imagesAndPictures === null) {
            return [];
        }

        [, , $pagePictures] = $imagesAndPictures;
        $picturesByPageIndex = $this->picturesByPageIndex($draft, $pagePictures);

        return array_values(array_filter(
            $graphics,
            fn(VectorRegion $graphic): bool => $this->isTouchedByAPicture($graphic, $picturesByPageIndex[$graphic->pageIndex] ?? []),
        ));
    }

    /**
     * What both questions start from, so that they cannot see different pictures.
     *
     * @return array{list<PdfImage>, array<int, array<int, true>>, PagePictures}|null the images without soft masks, the
     *         pages each object appears on (by its id) and the pictures of the pages; null in a document that is a scan
     */
    private function imagesAndPicturesUnlessScan(StructureDraft $draft): ?array
    {
        $images = array_values(array_filter($draft->images, static fn(PdfImage $image): bool => !$image->isSoftMask));
        $pagesByObject = $this->pagesByObject($images);

        if ($this->isScan($images, $pagesByObject, $draft->pageSizes)) {
            return null;
        }

        return [$images, $pagesByObject, PagePictures::of($draft->placedImages, $images)];
    }

    /**
     * @param list<Picture> $picturesOfItsPage
     */
    private function isTouchedByAPicture(VectorRegion $graphic, array $picturesOfItsPage): bool
    {
        return array_any($picturesOfItsPage, static fn(Picture $picture): bool => FigureParts::touch($picture, $graphic));
    }

    /**
     * @param list<PdfImage> $images
     *
     * @return array<int, array<int, true>> object id => pages it appears on
     */
    private function pagesByObject(array $images): array
    {
        $pagesByObject = [];
        foreach ($images as $image) {
            $pagesByObject[$image->objectId][$image->page] = true;
        }

        return $pagesByObject;
    }

    /**
     * The pictures that may be a figure or a part of one, in the positions of the page as it is read: turned with it, like
     * the graphics. The background of a page is none, and an emptied page has none.
     *
     * @return array<int, list<Picture>> by page index
     */
    private function picturesByPageIndex(StructureDraft $draft, PagePictures $pagePictures): array
    {
        $pageIndexes = array_unique(array_column($draft->placedImages, 'pageIndex'));
        $picturesByPageIndex = [];

        foreach (array_diff($pageIndexes, $draft->emptiedPageIndexes) as $pageIndex) {
            $turn = $draft->pageTurns[$pageIndex] ?? null;

            foreach ($pagePictures->onPage($pageIndex) as $picture) {
                if (!$this->isBackgroundOfItsPage($draft, $picture)) {
                    $picturesByPageIndex[$pageIndex][] = $turn === null ? $picture : $picture->turnedWith($turn);
                }
            }
        }

        return $picturesByPageIndex;
    }

    /**
     * Counts the figures of a page that hold a picture: every picture of an inch that touches no graphic, and every group
     * of pictures and graphics that touch.
     *
     * @param list<Picture>      $pictures          of the page
     * @param list<VectorRegion> $graphicsInFigures of all pages
     */
    private function countFiguresWithPictures(int $pageIndex, array $pictures, array $graphicsInFigures): int
    {
        $graphics = array_values(array_filter(
            $graphicsInFigures,
            fn(VectorRegion $graphic): bool => $graphic->pageIndex === $pageIndex && $this->isTouchedByAPicture($graphic, $pictures),
        ));
        $count = FigureParts::countFigures($graphics, $pictures);

        foreach ($pictures as $picture) {
            $touchesAGraphic = array_any($graphics, static fn(VectorRegion $graphic): bool => FigureParts::touch($picture, $graphic));

            if (!$touchesAGraphic && $this->hasTheSizeOfAFigure($picture)) {
                ++$count;
            }
        }

        return $count;
    }

    private function hasTheSizeOfAFigure(Picture $picture): bool
    {
        return $picture->widthInches() >= self::MIN_PRINTED_INCHES && $picture->heightInches() >= self::MIN_PRINTED_INCHES;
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
