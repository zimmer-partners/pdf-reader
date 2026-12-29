<?php

declare(strict_types=1);

namespace PdfReader\Layout;

use PdfReader\Exception\TextExtractionFailedException;

/**
 * What SvgDrawingReader knows at one point of its walk over the SVG of a page: the definitions read so far, the groups that
 * are open, what the page has drawn, and which images are still read. It also keeps the limits of work; the class comment
 * of SvgDrawingReader says what they cost the page.
 *
 * @internal Helper of the vector graphics reader, not part of the public API.
 */
final class DrawingWalk
{
    /** In points; 0 until the outermost <svg> is read. */
    public private(set) float $pageWidth = 0.0;
    public private(set) float $pageHeight = 0.0;

    public private(set) bool $isInsideDefinitions = false;

    /** @var list<array{transformed: bool, clip: ?DrawingBox, isCutToARectangle: bool}> for every open <g> of the page */
    public private(set) array $openGroups = [];

    /** @var list<array{id: ?string, transformed: bool, clip: ?DrawingBox, isCutToARectangle: bool}> for every open <g> of the <defs> */
    public private(set) array $openDefinitionGroups = [];

    /** False when the page draws too much to read the images and clipped groups placed directly. */
    public private(set) bool $shouldReadImagesPlacedDirectly = true;

    /** False when the images in groups of the <defs> are not asked for, or are too many; once false, it stays so. */
    public private(set) bool $shouldReadImagesInGroups;

    /** False when the ruled lines are not asked for, or are too many; once false, it stays so. */
    public private(set) bool $shouldReadRuledLines;

    /** False when the painted shapes are not asked for, or are too many; once false, it stays so. */
    public private(set) bool $shouldReadPaintedShapes;

    /** @var ?array<string, true> the ids of all images of the SVG; null until a group of the <defs> uses something */
    private ?array $imageIds = null;

    /** @var array<string, DrawingBox> the box of every clip path, by its id */
    private array $clipBoxes = [];

    /** @var array<string, true> the ids of the clip paths that are one upright rectangle */
    private array $rectangularClipPaths = [];

    /** @var array<string, DrawingBox> the box of every image and of every clipped group of the <defs>, by its id */
    private array $paintedAreas = [];

    /** @var array<string, array{int, int}> width and height in pixels of every image of the <defs>, by its id; a clipped group has none */
    private array $imageSizes = [];

    /** @var array<string, list<array{placedId: string, matrix: array{float, float, float, float, float, float}, clips: list<DrawingBox>}>> the images that every group of the <defs> draws with <use>, by the id of the group, until the page places it */
    private array $usesInGroups = [];
    private int $useInGroupCount = 0;

    /** @var array<string, list<array{box: DrawingBox, sizeInPixels: array{int, int}}>> the images among these uses, for every group the page has placed */
    private array $imagesInGroups = [];
    private int $placedGroupedImageCount = 0;

    /** @var list<DrawingBox> the painted paths and placed areas */
    private array $boxes = [];

    /** @var list<RuledLine> */
    private array $ruledLines = [];

    /** Why the page has no ruled lines; no exception, because its trace would hold this walk and the SVG with it. */
    private ?string $refusalOfTheRuledLines = null;
    private readonly bool $isForTheRuledLinesAlone;

    /** @var array<int, PlacedImage> */
    private array $placedImages = [];

    /** @var list<PaintedShape> */
    private array $paintedShapes = [];

    /** @var list<DrawingBox> */
    private array $lightSlantedLines = [];

    /** Of all paths, before their holes are cut out: that work grows with the square of it. */
    private int $filledRectangleCount = 0;

    /** @var array<int, true> the keys of the placed images that stand in a group of the <defs> */
    private array $placesThroughGroups = [];

    public function __construct(
        private readonly string $svg,
        private readonly int $pageIndex,
        private readonly int $maxDrawnPathsPerPage,
        bool $shouldReadRuledLines,
        private readonly bool $shouldReadPlacedImages,
        bool $shouldReadPaintedShapes,
    ) {
        $this->isForTheRuledLinesAlone = !$shouldReadPlacedImages && !$shouldReadPaintedShapes;
        $this->shouldReadRuledLines = $shouldReadRuledLines;
        $this->shouldReadImagesInGroups = $shouldReadPlacedImages;
        $this->shouldReadPaintedShapes = $shouldReadPaintedShapes;
    }

    /**
     * Only the outermost <svg> is the page; a nested one must not change its size.
     */
    public function setPageSizeUnlessKnown(float $width, float $height): void
    {
        if ($this->pageWidth === 0.0) {
            $this->pageWidth = $width;
            $this->pageHeight = $height;
        }
    }

    public function enterDefinitions(): void
    {
        $this->isInsideDefinitions = true;
    }

    public function leaveDefinitions(): void
    {
        $this->isInsideDefinitions = false;
    }

    /**
     * @param array{transformed: bool, clip: ?DrawingBox, isCutToARectangle: bool} $group
     */
    public function openGroupOfThePage(array $group): void
    {
        $this->openGroups[] = $group;
    }

    /**
     * @param array{id: ?string, transformed: bool, clip: ?DrawingBox, isCutToARectangle: bool} $group
     */
    public function openGroupOfTheDefinitions(array $group): void
    {
        $this->openDefinitionGroups[] = $group;
    }

    public function closeInnermostGroup(): void
    {
        if ($this->isInsideDefinitions) {
            array_pop($this->openDefinitionGroups);
        } else {
            array_pop($this->openGroups);
        }
    }

    public function defineClipPath(string $id, DrawingBox $box, bool $isRectangle): void
    {
        $this->clipBoxes[$id] = $box;

        if ($isRectangle) {
            $this->rectangularClipPaths[$id] = true;
        }
    }

    public function isClipPathARectangle(string $clipId): bool
    {
        return isset($this->rectangularClipPaths[$clipId]);
    }

    public function clipBoxFor(string $clipId): ?DrawingBox
    {
        return $this->clipBoxes[$clipId] ?? null;
    }

    /**
     * @param array{int, int} $sizeInPixels
     */
    public function defineImage(string $id, DrawingBox $box, array $sizeInPixels): void
    {
        $this->paintedAreas[$id] = $box;
        $this->imageSizes[$id] = $sizeInPixels;
    }

    public function defineClippedGroup(string $id, DrawingBox $box): void
    {
        $this->paintedAreas[$id] = $box;
    }

    /**
     * The box of an image or a clipped group of the <defs>; null for every other id.
     */
    public function paintedAreaFor(string $id): ?DrawingBox
    {
        return $this->paintedAreas[$id] ?? null;
    }

    /**
     * @return ?array{int, int} width and height; null for an id that is no image
     */
    public function imageSizeInPixelsFor(string $id): ?array
    {
        return $this->imageSizes[$id] ?? null;
    }

    /**
     * Whether the id is that of an image anywhere in the SVG, also of one that is defined later.
     */
    public function isIdOfAnImage(string $id): bool
    {
        $this->imageIds ??= $this->findIdsOfAllImages();

        return isset($this->imageIds[$id]);
    }

    /**
     * Keeps one use of an image for every group around it; too many of them, and no image in a group is read any more.
     *
     * @param array<string, array{placedId: string, matrix: array{float, float, float, float, float, float}, clips: list<DrawingBox>}> $useByGroup by the id of the group
     */
    public function addUseInGroups(array $useByGroup): void
    {
        foreach ($useByGroup as $groupId => $use) {
            $this->usesInGroups[$groupId][] = $use;
        }

        $this->useInGroupCount += count($useByGroup);
        $this->shouldReadImagesInGroups = $this->shouldReadImagesInGroups && $this->useInGroupCount <= $this->maxDrawnPathsPerPage;
    }

    /**
     * @return ?list<array{placedId: string, matrix: array{float, float, float, float, float, float}, clips: list<DrawingBox>}> null
     *         for a group without images, and for one whose images are known already
     */
    public function unsearchedUsesOfGroup(string $groupId): ?array
    {
        return $this->usesInGroups[$groupId] ?? null;
    }

    /**
     * Once per group: every later place takes the boxes that were found at the first.
     *
     * @param list<array{box: DrawingBox, sizeInPixels: array{int, int}}> $images
     */
    public function keepImagesOfGroup(string $groupId, array $images): void
    {
        $this->imagesInGroups[$groupId] = $images;
        unset($this->usesInGroups[$groupId]);
    }

    /**
     * @return list<array{box: DrawingBox, sizeInPixels: array{int, int}}> in the units of the group
     */
    public function imagesOfGroup(string $groupId): array
    {
        return $this->imagesInGroups[$groupId] ?? [];
    }

    /**
     * Counts the images of a group at one of its places; too many of them, and no image in a group is read any more.
     */
    public function countImagesPlacedThroughGroup(int $imageCount): void
    {
        $this->placedGroupedImageCount += $imageCount;
        $this->shouldReadImagesInGroups = $this->shouldReadImagesInGroups && $this->placedGroupedImageCount <= $this->maxDrawnPathsPerPage;
    }

    public function addBox(DrawingBox $box): void
    {
        $this->boxes[] = $box;
    }

    /**
     * @param array{int, int} $sizeInPixels
     */
    public function addImagePlacedDirectly(DrawingBox $visibleBox, array $sizeInPixels): void
    {
        if ($this->shouldReadPlacedImages) {
            $this->placedImages[] = $this->buildPlacedImage($visibleBox, $sizeInPixels);
        }

        $this->addPaintedImage($visibleBox);
    }

    /**
     * @param array{int, int} $sizeInPixels
     */
    public function addImagePlacedThroughGroup(DrawingBox $visibleBox, array $sizeInPixels): void
    {
        $this->placedImages[] = $this->buildPlacedImage($visibleBox, $sizeInPixels);
        $this->placesThroughGroups[array_key_last($this->placedImages)] = true;
        $this->addPaintedImage($visibleBox);
    }

    /**
     * Too many lines, and the page has none at all. A walk that reads the images and the shapes as well goes on for them;
     * one for the lines alone ends here.
     *
     * @param list<RuledLine> $lines
     *
     * @throws TextExtractionFailedException when the page has too many of them and nothing else is asked for
     */
    public function addRuledLines(array $lines): void
    {
        array_push($this->ruledLines, ...$lines);

        if (count($this->ruledLines) <= $this->maxDrawnPathsPerPage) {
            return;
        }

        $refusal = 'The SVG of the page has more than ' . $this->maxDrawnPathsPerPage . ' ruled lines';

        if ($this->isForTheRuledLinesAlone) {
            throw new TextExtractionFailedException($refusal);
        }

        $this->refusalOfTheRuledLines = $refusal;
        $this->shouldReadRuledLines = false;
        $this->ruledLines = [];
    }

    /**
     * Too many shapes, and the page has none at all: a part of them would show borders that a later one covers.
     *
     * @param list<PaintedShape> $shapes
     */
    public function addPaintedShapes(array $shapes): void
    {
        array_push($this->paintedShapes, ...$shapes);

        if (count($this->paintedShapes) > $this->maxDrawnPathsPerPage) {
            $this->refusePaintedShapes();
        }
    }

    /**
     * Those over the limit are left out: so many are a map or a pattern, and nothing asks for each of them.
     *
     * @param list<DrawingBox> $lines
     */
    public function addLightSlantedLines(array $lines): void
    {
        array_push($this->lightSlantedLines, ...array_slice($lines, 0, max(0, $this->maxDrawnPathsPerPage - count($this->lightSlantedLines))));
    }

    /**
     * Counts the rectangles that a path fills, its holes included; too many of them, and the page has no painted shapes.
     */
    public function countFilledRectangles(int $rectangleCount): void
    {
        $this->filledRectangleCount += $rectangleCount;

        if ($this->filledRectangleCount > $this->maxDrawnPathsPerPage) {
            $this->refusePaintedShapes();
        }
    }

    public function refusePaintedShapes(): void
    {
        $this->shouldReadPaintedShapes = false;
        $this->paintedShapes = [];
    }

    public function dropImagesPlacedDirectlyIfTooMuchIsDrawn(): void
    {
        if (count($this->boxes) <= $this->maxDrawnPathsPerPage) {
            return;
        }

        $this->shouldReadImagesPlacedDirectly = false;
        $this->boxes = array_values(array_filter($this->boxes, static fn(DrawingBox $box): bool => !$box->isImage));
        $this->placedImages = array_intersect_key($this->placedImages, $this->placesThroughGroups);
    }

    /**
     * Asked after the images were dropped, so that only the painted paths count.
     *
     * @throws TextExtractionFailedException when the painted paths alone are too many
     */
    public function refuseTooManyPaintedPaths(): void
    {
        if (count($this->boxes) > $this->maxDrawnPathsPerPage) {
            throw new TextExtractionFailedException('The SVG of the page has more than ' . $this->maxDrawnPathsPerPage . ' painted paths');
        }
    }

    /**
     * What the page has drawn, asked at the end of the walk.
     */
    public function buildDrawnShapes(): DrawnShapes
    {
        $placedImages = $this->shouldReadImagesInGroups ? $this->placedImages : array_diff_key($this->placedImages, $this->placesThroughGroups);

        return new DrawnShapes($this->pageWidth, $this->pageHeight, $this->boxes, $this->ruledLines, array_values($placedImages), $this->paintedShapes, $this->refusalOfTheRuledLines, $this->lightSlantedLines);
    }

    /**
     * A pass of its own: a group of the <defs> may use an image that is defined after it, and only the images among its
     * uses are worth keeping.
     *
     * @return array<string, true>
     */
    private function findIdsOfAllImages(): array
    {
        $reader = \XMLReader::XML($this->svg, null, LIBXML_NONET);
        $imageIds = [];

        if (!$reader instanceof \XMLReader) {
            return [];
        }

        while ($reader->read()) {
            if ($reader->nodeType === \XMLReader::ELEMENT && $reader->localName === 'image') {
                $imageIds[(string) $reader->getAttribute('id')] = true;
            }
        }

        $reader->close();

        return $imageIds;
    }

    private function addPaintedImage(DrawingBox $visibleBox): void
    {
        if ($this->shouldReadPaintedShapes) {
            $this->addPaintedShapes([new PaintedShape(PaintedShapeKind::Image, $visibleBox, null)]);
        }
    }

    /**
     * @param array{int, int} $sizeInPixels width and height of the image itself
     */
    private function buildPlacedImage(DrawingBox $visibleBox, array $sizeInPixels): PlacedImage
    {
        [$widthPixels, $heightPixels] = $sizeInPixels;

        return new PlacedImage(
            $this->pageIndex,
            $widthPixels,
            $heightPixels,
            $visibleBox->top * SvgDrawingReader::PIXELS_PER_POINT,
            $visibleBox->left * SvgDrawingReader::PIXELS_PER_POINT,
            $visibleBox->bottom * SvgDrawingReader::PIXELS_PER_POINT,
            $visibleBox->right * SvgDrawingReader::PIXELS_PER_POINT,
            $this->pageWidth * SvgDrawingReader::PIXELS_PER_POINT,
            $this->pageHeight * SvgDrawingReader::PIXELS_PER_POINT,
        );
    }
}
