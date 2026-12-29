<?php

declare(strict_types=1);

namespace PdfReader\Layout;

use PdfReader\Exception\TextExtractionFailedException;

/**
 * Finds the vector graphics of one PDF page in the SVG that `pdftocairo -svg` writes for it.
 *
 * The glyphs of the text are paths inside <defs> that the page only references with <use>; the reader skips <defs>
 * (keeping only the boxes of its clip paths) and reads the <path> elements of the page itself. The box of a path comes
 * from the coordinates of its `d` data (pdftocairo writes absolute M, L, C and Z commands; control points count, so a
 * curve's box may be a little too large), widened by half the stroke width when the path is stroked, mapped through the
 * path's own `transform="matrix(…)"`, cut down to the clip paths of its groups (a map cut to a frame) and to the page.
 * Clip paths are collected at any depth inside <defs>. A clip-path attribute on the path itself and a clip path that is
 * clipped itself are ignored; the box of a path can then only come out too large, never too small.
 * A path with another command or another kind of transform, or inside a group with a transform (pdftocairo writes
 * neither), is skipped. The paint comes from the attributes or from the style attribute (older cairo versions); a path
 * without a fill counts as filled black (the SVG default; pdftocairo always writes one).
 *
 * Not drawn: paints that are white or a very light tint (cell shadings, backgrounds of text boxes) or nearly
 * transparent (under 25 % opacity). Ignored as no part of a graphic: paths that cover at least 90 % of the page in both
 * directions (frames, backgrounds) and thin filled rules (the smaller side of the box under 2.5 pt: table borders,
 * separators, underlines). The borders of the cells of a table row may be one filled path of several thin rectangles;
 * such a path draws ruled lines and is no shape as large as the row. A thin line drawn with a stroke (a connector of an
 * organigram, an axis) links the shapes it touches but counts as none and does not widen the box of the group; it is a
 * connector only when it is at most 150 pt (or a quarter of the page side) long and touches at least two shapes, so a
 * column rule or a hairline over half the page joins nothing. The rest is joined into groups of paths whose boxes
 * overlap or lie at most 6 pt apart; a group of at least four shapes that is at least one inch wide and high is a
 * graphic.
 *
 * A background shape is a shape a text may stand on: a placed image, or a path with a visible fill whose outline fills
 * at least 95 % of its own box (a panel, the tint of a table cell; also the bar of a chart). A path under a slanted
 * matrix is none: the upright box around it is larger than the shape, and text beside it would seem to stand on it. An
 * image placed with <use> under such a matrix still counts, with its upright box. A graphic of nothing but background
 * shapes carries their boxes, as far as they can be seen; a connector between them does not end this. A graphic of
 * nothing but images is raster-only and carries none.
 *
 * A mark is a background shape that is no image and is under an inch in both directions, measured by what can be seen
 * of it: the swatches of a legend, the spots on a plan. It is taken to be too small to carry a line of text of its own,
 * as a rule. So a graphic of nothing but images and marks is read like the image alone, when at least one of its images
 * is an inch wide and high and would be a graphic by itself: it is raster-only, carries no background boxes and needs no
 * four shapes. Else a few swatches would turn a plan into the background of its text, and its labels would stay in the
 * text. The count of its shapes includes the marks. A filled shape of an inch or more in one direction (a panel with a
 * title) is no mark, and a small image among small filled shapes (a pictogram in a table of tinted cells, a portrait in
 * an organigram) does not make an image of them.
 *
 * A connector bridges when the shapes it touches did not all belong to one group before the connectors were applied. A
 * graphic with at least one bridging connector is marked as joined by connectors (the filled boxes of an organigram) and
 * keeps its background boxes. The mark is for the reading of the text only: a rule of a table with tinted bands may
 * bridge too, so the ruled grids do not ask it. An image with marks that is joined by connectors as well is read as an
 * image: it holds no background boxes, so the mark of the connectors has no effect on it.
 *
 * The work stays bounded on pathological input: no network and no external DTD (LIBXML_NONET, no LIBXML_DTDLOAD); an
 * SVG with a DOCTYPE or entity references is refused, because pdftocairo writes none and own entity definitions would
 * allow expansion attacks; libxml refuses nesting deeper than 256 elements; path data over 1 MB (by default) is
 * refused; and a page with more than 5000 painted paths (by default) is refused instead of grouped (the grouping
 * compares overlapping boxes pairwise; the busiest page of the corpus had 2348 shapes). Too many images never cost the
 * page its drawing, only the images, and always all of a kind, so that no part of a picture is taken for the whole:
 * - When the painted paths and the images and clipped groups placed directly are more than that together, the page is read
 *   without the latter: its graphics hold the paths alone, and no image placed directly is given.
 * - When the groups of the <defs> hold more uses of images than that (a use counts for every group around it), or the page
 *   places more images than that through them (a large group placed many times gives its images times its places, out of a
 *   small SVG), no image inside a group is given. The images placed directly and the graphics stay.
 * FigureFilter judges an image that is not given from the list of images, as on a page without a drawing.
 * A page with more painted shapes than that (see readDrawnShapes()), more filled rectangles or a path of more pieces is
 * taken to have none.
 *
 * Besides the graphics, readRuledLines() gives the ruled lines of the page (table borders, separators), which the
 * graphics leave out, together with the graphics of the page. It gives no images and does not look for those in groups.
 *
 * readDrawing() gives the images the page places together with its graphics: every <use> of an <image> of the <defs>,
 * whatever its size, with the part of it that can be seen. An image that a group of the <defs> uses is given as well,
 * wherever the page places that group: the soft shadows of a slide are drawn like this. The images of a group are looked up
 * once, at its first place on the page; an image defined after that place is not given at any of them. Such an image is cut
 * to the clip paths of its groups there and of the page. It changes nothing about the graphics, for which a clipped group
 * stays one image. Not given
 * are the clipped group itself (it has no size in pixels), an image in a group with a transform or under a transform that is
 * no matrix, an image of a group whose <use> carries a filter (its own or the one that places the group), a soft mask, which
 * is only used inside a <mask>, and the images of a group that only another group of the <defs> places.
 *
 * It gives the drawn grids of the page as well (DrawnGridFinder), out of its painted shapes (see readDrawnShapes()).
 *
 * readPage() gives what both give, out of one pass over the SVG.
 *
 * SVG units are points; the regions are given in pdftohtml pixels (zoom 1.5) like the lines of the layout, with the
 * height of the page, so that PdfLayout can check that both share one scale.
 *
 * @internal Used by PopplerPdfTextExtractor, not part of the public API.
 */
final class SvgDrawingReader
{
    public const PIXELS_PER_POINT = 1.5;
    private const MIN_SIDE_POINTS = 2.5;
    private const MAX_PAGE_COVER = 0.9;
    private const MIN_OPACITY = 0.25;
    private const MIN_BACKGROUND_CHANNEL = 0.9;
    /** Drawn things at most this far apart belong together: the shapes of a graphic, the pieces of an image. */
    public const JOIN_DISTANCE_POINTS = 6.0;
    private const MAX_CONNECTOR_LENGTH_POINTS = 150.0;
    private const MAX_CONNECTOR_PAGE_SHARE = 0.25;
    private const MIN_GRAPHIC_SIDE_POINTS = 72.0;
    private const MIN_GRAPHIC_PATHS = 4;
    /**
     * Chosen in step 9Cb on the recorded drawings of the four corpora (poppler 26.10): 6849 filled shapes fill their box
     * fully, 158 fill 95 to 100 % and 1768 fill 85 to 95 % (near-rectangles of maps and charts), so the bound lies where
     * few shapes are. A rectangle with rounded corners stays above it, an ellipse comes to about 90 %.
     */
    private const MIN_SHARE_OF_ITS_BOX_A_BACKGROUND_FILLS = 0.95;
    private const DEFAULT_MAX_DRAWN_PATHS_PER_PAGE = 5000;
    private const DEFAULT_MAX_PATH_DATA_BYTES = 1_000_000;
    /** A filled shape or a stroke this thin or thinner is a ruled line (table borders, separators, underlines). */
    private const MAX_RULE_THICKNESS_POINTS = self::MIN_SIDE_POINTS;
    /** Shorter pieces are no ruled line: the little squares where two borders meet. */
    private const MIN_RULE_LENGTH_POINTS = 3.0;
    /** A segment of a stroked path is horizontal or vertical when its ends differ by less than this across it. */
    private const MAX_SLANT_OF_A_RULE_POINTS = 1.0;
    private const PAINT_PROPERTIES = ['fill', 'stroke', 'fill-opacity', 'stroke-opacity', 'stroke-width', 'fill-rule'];
    private const MATRIX_PATTERN = '/^\s*matrix\(\s*([^,\s]+)[,\s]+([^,\s]+)[,\s]+([^,\s]+)[,\s]+([^,\s]+)[,\s]+([^,\s]+)[,\s]+([^,\s)]+)\s*\)\s*$/';

    public function __construct(
        private readonly int $maxDrawnPathsPerPage = self::DEFAULT_MAX_DRAWN_PATHS_PER_PAGE,
        private readonly int $maxPathDataBytes = self::DEFAULT_MAX_PATH_DATA_BYTES,
        private readonly DrawnGridFinder $gridFinder = new DrawnGridFinder(),
    ) {}

    /**
     * @return list<VectorRegion> the graphics of the page, from top to bottom
     *
     * @throws TextExtractionFailedException when the SVG cannot be read
     */
    public function read(string $svg, int $pageIndex): array
    {
        return $this->readDrawing($svg, $pageIndex)->regions;
    }

    /**
     * The graphics of the page and the images it places. A second, short pass over the SVG looks up the ids of the images
     * when the definitions hold a `<use>`.
     *
     * @throws TextExtractionFailedException when the SVG cannot be read
     */
    public function readDrawing(string $svg, int $pageIndex): PageDrawing
    {
        $shapes = $this->readDrawnShapes($svg, $pageIndex);

        return $this->buildPageDrawing($shapes, $this->findGraphics($shapes), $pageIndex);
    }

    /**
     * What readRuledLines() and readDrawing() give, out of one pass over the SVG. Too many ruled lines cost only the rules:
     * the exception that readRuledLines() would throw stands in their place.
     *
     * @return array{rules: PageRules|TextExtractionFailedException, drawing: PageDrawing}
     *
     * @throws TextExtractionFailedException when the SVG cannot be read
     */
    public function readPage(string $svg, int $pageIndex): array
    {
        $shapes = $this->drawnShapes($svg, $pageIndex, withRuledLines: true, withPlacedImages: true, withPaintedShapes: true);
        $graphics = $this->findGraphics($shapes);

        return [
            'rules' => $shapes->refusalOfTheRuledLines === null
                ? $this->buildPageRules($shapes, $graphics)
                : new TextExtractionFailedException($shapes->refusalOfTheRuledLines),
            'drawing' => $this->buildPageDrawing($shapes, $graphics, $pageIndex),
        ];
    }

    /**
     * @param list<DrawingBox> $graphics
     */
    private function buildPageDrawing(DrawnShapes $shapes, array $graphics, int $pageIndex): PageDrawing
    {
        return new PageDrawing($this->buildRegions($graphics, $pageIndex, $shapes->pageHeight), $shapes->placedImages, $this->gridFinder->find($shapes, $pageIndex));
    }

    /**
     * @param list<DrawingBox> $graphics
     */
    private function buildPageRules(DrawnShapes $shapes, array $graphics): PageRules
    {
        return new PageRules($shapes->pageHeight * self::PIXELS_PER_POINT, $shapes->ruledLines, $this->buildRegions($graphics, 0, $shapes->pageHeight));
    }

    /**
     * What readDrawing() looks at, before anything is found in it. Its painted shapes are the lines, the filled rectangles
     * and the images of the page in the order of painting, those in white and light colours too: a line is thin as a ruled
     * line and may be a stroke or a fill; a fill that is no line counts when it is as good as an upright rectangle. What a
     * rectangle inside another one of the same path leaves out is no fill (FilledRectangles). A <rect> counts here too (see
     * paintRectangle()), though the graphics and the ruled lines do not know it. A paint that is nearly transparent and one
     * that is no plain colour (a pattern) paint nothing here.
     *
     * @throws TextExtractionFailedException when the SVG cannot be read
     */
    public function readDrawnShapes(string $svg, int $pageIndex): DrawnShapes
    {
        return $this->drawnShapes($svg, $pageIndex, withPlacedImages: true, withPaintedShapes: true);
    }

    /**
     * @return list<DrawingBox> from top to bottom, in points
     */
    private function findGraphics(DrawnShapes $shapes): array
    {
        $graphics = array_filter(
            $this->groups(...$this->shapesAndConnectors($shapes->boxes, $shapes->pageWidth, $shapes->pageHeight)),
            static fn(DrawingBox $group): bool => $group->pathCount >= ($group->isReadAsAnImage() ? 1 : self::MIN_GRAPHIC_PATHS)
                && self::isAtLeastAnInchInBothDirections($group),
        );
        usort($graphics, static fn(DrawingBox $a, DrawingBox $b): int => [$a->top, $a->left] <=> [$b->top, $b->left]);

        return $graphics;
    }

    /**
     * @param list<DrawingBox> $graphics
     *
     * @return list<VectorRegion> in the same order
     */
    private function buildRegions(array $graphics, int $pageIndex, float $pageHeight): array
    {
        return array_map(fn(DrawingBox $group): VectorRegion => new VectorRegion(
            $pageIndex,
            $group->top * self::PIXELS_PER_POINT,
            $group->left * self::PIXELS_PER_POINT,
            $group->bottom * self::PIXELS_PER_POINT,
            $group->right * self::PIXELS_PER_POINT,
            $group->pathCount,
            $pageHeight * self::PIXELS_PER_POINT,
            $group->isReadAsAnImage(),
            $this->backgroundBoxesOf($group),
            $group->isJoinedByConnector,
        ), $graphics);
    }

    /**
     * @return list<array{top: float, left: float, bottom: float, right: float}> in pdftohtml pixels; empty for a group
     *         with a shape that is no background, and for one that is read as an image, which has a rule of its own
     */
    private function backgroundBoxesOf(DrawingBox $group): array
    {
        if ($group->isReadAsAnImage()) {
            return [];
        }

        return array_map(static fn(DrawingBox $background): array => [
            'top' => $background->top * self::PIXELS_PER_POINT,
            'left' => $background->left * self::PIXELS_PER_POINT,
            'bottom' => $background->bottom * self::PIXELS_PER_POINT,
            'right' => $background->right * self::PIXELS_PER_POINT,
        ], $group->backgrounds ?? []);
    }

    /**
     * The horizontal and vertical ruled lines of the page and its graphics (given for page 0). Rules are thin filled
     * shapes and stroked segments that can be seen
     * (not white, not a very light tint, inside the clip paths), each at most 2.5 pt thick and at least 3 pt long. The
     * same limits of work as for the graphics apply, and at most that many lines per page.
     *
     * @throws TextExtractionFailedException when the SVG cannot be read or has too many lines
     */
    public function readRuledLines(string $svg): PageRules
    {
        $shapes = $this->drawnShapes($svg, 0, withRuledLines: true);

        return $this->buildPageRules($shapes, $this->findGraphics($shapes));
    }

    private function drawnShapes(string $svg, int $pageIndex, bool $withRuledLines = false, bool $withPlacedImages = false, bool $withPaintedShapes = false): DrawnShapes
    {
        if (trim($svg) === '') {
            throw new TextExtractionFailedException('The SVG of the page is empty');
        }

        $previousErrorMode = libxml_use_internal_errors(true);
        $reader = \XMLReader::XML($svg, null, LIBXML_NONET);

        try {
            if (!$reader instanceof \XMLReader) {
                throw new TextExtractionFailedException('The SVG of the page is empty');
            }

            $walk = new DrawingWalk($svg, $pageIndex, $this->maxDrawnPathsPerPage, $withRuledLines, $withPlacedImages, $withPaintedShapes);
            $this->walkOverPage($reader, $walk);

            if (libxml_get_errors() !== []) {
                throw new TextExtractionFailedException('The SVG of the page is damaged');
            }

            if ($walk->pageWidth <= 0.0 || $walk->pageHeight <= 0.0) {
                throw new TextExtractionFailedException('The SVG of the page has no size');
            }

            return $walk->buildDrawnShapes();
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previousErrorMode);
            if ($reader instanceof \XMLReader) {
                $reader->close();
            }
        }
    }

    /**
     * The one pass over the SVG: hands every element to the definitions or to the drawing of the page.
     */
    private function walkOverPage(\XMLReader $reader, DrawingWalk $walk): void
    {
        $moved = $reader->read();

        while ($moved) {
            $nodeType = $reader->nodeType;

            if ($nodeType === \XMLReader::DOC_TYPE || $nodeType === \XMLReader::ENTITY_REF) {
                // Own entity definitions would allow expansion attacks; pdftocairo writes none.
                throw new TextExtractionFailedException('The SVG of the page has a DOCTYPE or entities of its own');
            }

            if ($nodeType === \XMLReader::ELEMENT && $walk->isInsideDefinitions) {
                $this->readDefinition($reader, $walk);
                // Glyphs, images, patterns and masks are only painted where the page references them. Clip paths and images
                // may sit in groups of the definitions, so these are entered.
                $moved = $this->isGroupWithContent($reader) ? $reader->read() : $reader->next();
                continue;
            }

            if ($nodeType === \XMLReader::ELEMENT) {
                $this->readElementOfThePage($reader, $walk);
            } elseif ($nodeType === \XMLReader::END_ELEMENT) {
                $this->leaveElement($reader->localName, $walk);
            }

            $moved = $reader->read();
        }
    }

    private function leaveElement(string $name, DrawingWalk $walk): void
    {
        if ($name === 'defs') {
            $walk->leaveDefinitions();
        } elseif ($name === 'g') {
            $walk->closeInnermostGroup();
        }
    }

    private function isGroupWithContent(\XMLReader $reader): bool
    {
        return $reader->localName === 'g' && !$reader->isEmptyElement;
    }

    private function readDefinition(\XMLReader $reader, DrawingWalk $walk): void
    {
        switch ($reader->localName) {
            case 'clipPath':
                $this->defineClipPath($reader, $walk);
                break;
            case 'image':
                $this->defineImage($reader, $walk);
                break;
            case 'use':
                $this->keepUseInGroups($reader, $walk);
                break;
            case 'g':
                $this->defineClippedGroup($reader, $walk);
                if ($this->isGroupWithContent($reader)) {
                    $walk->openGroupOfTheDefinitions(['id' => $reader->getAttribute('id')] + $this->openGroupOf($reader, $walk));
                }
                break;
        }
    }

    private function defineClipPath(\XMLReader $reader, DrawingWalk $walk): void
    {
        // Read first, because the reader stands on the end of the clip path afterwards.
        $id = (string) $reader->getAttribute('id');
        $clip = $this->clipOf($reader, $walk->shouldReadPaintedShapes);

        if ($clip !== null) {
            $walk->defineClipPath($id, $clip['box'], $clip['isRectangle']);
        }
    }

    private function defineImage(\XMLReader $reader, DrawingWalk $walk): void
    {
        $id = $reader->getAttribute('id');

        if ($id === null) {
            return;
        }

        $width = $reader->getAttribute('width');
        $height = $reader->getAttribute('height');

        $walk->defineImage($id, new DrawingBox(0.0, 0.0, (float) $width, (float) $height, isImage: true), [(int) $width, (int) $height]);
    }

    /**
     * A transparency group (a plan cut to its frame, drawn with 40 % opacity) that the page places with <use>.
     */
    private function defineClippedGroup(\XMLReader $reader, DrawingWalk $walk): void
    {
        $id = $reader->getAttribute('id');
        $clipBox = $walk->clipBoxFor($this->clipIdOf($reader->getAttribute('clip-path')));

        if ($id !== null && $clipBox !== null) {
            $walk->defineClippedGroup($id, new DrawingBox($clipBox->left, $clipBox->top, $clipBox->right, $clipBox->bottom, isImage: true));
        }
    }

    /**
     * Only images are kept: the glyphs of a page would fill the memory, once for every group around them.
     */
    private function keepUseInGroups(\XMLReader $reader, DrawingWalk $walk): void
    {
        if ($walk->shouldReadImagesInGroups && $walk->isIdOfAnImage($this->placedIdOf($reader))) {
            $walk->addUseInGroups($this->useByGroupOf($reader, $walk->openDefinitionGroups));
        }
    }

    private function readElementOfThePage(\XMLReader $reader, DrawingWalk $walk): void
    {
        switch ($reader->localName) {
            case 'svg':
                $walk->setPageSizeUnlessKnown(...$this->pageSize($reader));
                break;
            case 'defs':
                if (!$reader->isEmptyElement) {
                    $walk->enterDefinitions();
                }
                break;
            case 'g':
                if ($this->isGroupWithContent($reader)) {
                    $walk->openGroupOfThePage($this->openGroupOf($reader, $walk));
                }
                break;
            case 'use':
                $placedId = $this->placedIdOf($reader);
                $this->placeArea($reader, $placedId, $walk);
                $this->placeImagesOfGroup($reader, $placedId, $walk);
                break;
            case 'path':
                $this->drawPath($reader, $walk);
                break;
            case 'rect':
                $this->paintRectangle($reader, $walk);
                break;
        }

        $walk->dropImagesPlacedDirectlyIfTooMuchIsDrawn();
        $walk->refuseTooManyPaintedPaths();
    }

    /**
     * Places an image or a clipped group of the <defs>, which is one image for the graphics.
     */
    private function placeArea(\XMLReader $reader, string $placedId, DrawingWalk $walk): void
    {
        $area = $walk->shouldReadImagesPlacedDirectly ? $walk->paintedAreaFor($placedId) : null;
        $box = $this->visibleBoxOfPlacedArea($reader, $area, $walk->openGroups)?->clippedTo($walk->pageWidth, $walk->pageHeight);

        if ($box === null) {
            return;
        }

        $walk->addBox($box);
        $sizeInPixels = $walk->imageSizeInPixelsFor($placedId);

        if ($sizeInPixels !== null) {
            $walk->addImagePlacedDirectly($box, $sizeInPixels);
        }
    }

    /**
     * Places the images inside a group of the <defs>; they change nothing about the graphics.
     */
    private function placeImagesOfGroup(\XMLReader $reader, string $groupId, DrawingWalk $walk): void
    {
        if (!$walk->shouldReadImagesInGroups) {
            return;
        }

        $unsearchedUses = $walk->unsearchedUsesOfGroup($groupId);

        if ($unsearchedUses !== null) {
            $walk->keepImagesOfGroup($groupId, $this->imagesAmong($unsearchedUses, $walk));
        }

        $images = $walk->imagesOfGroup($groupId);
        // Most uses place a glyph; their transform is not even parsed.
        $placingMatrix = $images === [] ? null : $this->matrixOfUseWithoutFilter($reader);

        if ($placingMatrix === null) {
            return;
        }

        $walk->countImagesPlacedThroughGroup(count($images));

        if (!$walk->shouldReadImagesInGroups) {
            return;
        }

        foreach ($this->visibleImagesOfPlacedGroup($images, $placingMatrix, $walk->openGroups) as $image) {
            $box = $image['box']->clippedTo($walk->pageWidth, $walk->pageHeight);

            if ($box !== null) {
                $walk->addImagePlacedThroughGroup($box, $image['sizeInPixels']);
            }
        }
    }

    private function drawPath(\XMLReader $reader, DrawingWalk $walk): void
    {
        $box = $this->visibleBoxOfPath($reader, $walk->openGroups)?->clippedTo($walk->pageWidth, $walk->pageHeight);

        if ($box !== null) {
            $walk->addBox($box);
        }

        if ($walk->shouldReadRuledLines) {
            $walk->addRuledLines($this->ruledLinesOfPath($reader, $walk->openGroups));
        }

        if ($walk->shouldReadPaintedShapes) {
            $walk->addPaintedShapes($this->paintedShapesOfPath($reader, $walk));
            $walk->addLightSlantedLines($this->lightSlantedLinesOfPath($reader, $walk));
        }
    }

    /**
     * The box of the path as far as it can be seen: inside the clip paths of its groups. Null for a path that is not
     * painted, cannot be read or lies in a group with a transform.
     *
     * @param list<array{transformed: bool, clip: ?DrawingBox, isCutToARectangle: bool}> $openGroups
     */
    private function visibleBoxOfPath(\XMLReader $reader, array $openGroups): ?DrawingBox
    {
        return $this->visibleThrough($this->boxOfPath($reader), $openGroups);
    }

    /**
     * The box of an image or of a clipped group that the page places with <use xlink:href="#source-7" transform="matrix(…)">:
     * the box from the <defs>, mapped through the matrix. Null for a <use> that places something else (the glyphs of the
     * text are referenced the same way), for a transform that is no matrix and for a use in a group with a transform.
     * The content is not read: a clipped group may hold the vector shapes of a plan, drawn with transparency, and is as
     * little a part of the text as an image.
     *
     * @param ?DrawingBox                                       $area       the painted area with the id that is placed
     * @param list<array{transformed: bool, clip: ?DrawingBox, isCutToARectangle: bool}> $openGroups
     */
    private function visibleBoxOfPlacedArea(\XMLReader $reader, ?DrawingBox $area, array $openGroups): ?DrawingBox
    {
        // Most uses place a glyph; their transform is not even parsed.
        $matrix = $area === null ? null : $this->matrixOf($reader->getAttribute('transform'));

        if ($area === null || $matrix === null || $area->width() <= 0.0 || $area->height() <= 0.0) {
            return null;
        }

        $box = $this->transformed($area, $matrix);

        $image = new DrawingBox($box->left, $box->top, $box->right, $box->bottom, isImage: true);

        return $this->visibleThrough($image->asBackground(), $openGroups);
    }

    /**
     * @return array{transformed: bool, clip: ?DrawingBox, isCutToARectangle: bool} what the reader has to know of a <g> for the
     *         things inside it; it is not cut to a rectangle by a clip path of another shape and by a mask
     */
    private function openGroupOf(\XMLReader $reader, DrawingWalk $walk): array
    {
        $clipId = $this->clipIdOf($reader->getAttribute('clip-path'));

        return [
            'transformed' => $reader->getAttribute('transform') !== null,
            'clip' => $walk->clipBoxFor($clipId),
            'isCutToARectangle' => $reader->getAttribute('mask') === null
                && ($reader->getAttribute('clip-path') === null || $walk->isClipPathARectangle($clipId)),
        ];
    }

    /**
     * A <use> of an image in the groups of the <defs>, for every open group with an id: the image, its matrix and the clip
     * paths from it up to that group. The box and the size of the image are looked up at the first place of the group on
     * the page (see imagesAmong()), so the order of the definitions before that place does not matter. Empty for a <use>
     * through a filter or under a transform that is no matrix; a group with a transform ends the way outwards.
     *
     * @param list<array{id: ?string, transformed: bool, clip: ?DrawingBox, isCutToARectangle: bool}> $openDefinitionGroups
     *
     * @return array<string, array{placedId: string, matrix: array{float, float, float, float, float, float}, clips: list<DrawingBox>}> by the id of the group
     */
    private function useByGroupOf(\XMLReader $reader, array $openDefinitionGroups): array
    {
        $matrix = $this->matrixOfUseWithoutFilter($reader);

        if ($matrix === null) {
            return [];
        }

        $clips = [];
        $useByGroup = [];

        foreach (array_reverse($openDefinitionGroups) as $group) {
            if ($group['transformed']) {
                break;
            }

            if ($group['clip'] !== null) {
                $clips[] = $group['clip'];
            }

            if ($group['id'] !== null) {
                $useByGroup[$group['id']] = ['placedId' => $this->placedIdOf($reader), 'matrix' => $matrix, 'clips' => $clips];
            }
        }

        return $useByGroup;
    }

    /**
     * The images among the uses of a group, each through its own matrix and cut to the clip paths of the group. An image
     * that is defined after the first place of its group is not among them.
     *
     * @param list<array{placedId: string, matrix: array{float, float, float, float, float, float}, clips: list<DrawingBox>}> $usesOfTheGroup
     *
     * @return list<array{box: DrawingBox, sizeInPixels: array{int, int}}> the boxes in the units of the group
     */
    private function imagesAmong(array $usesOfTheGroup, DrawingWalk $walk): array
    {
        $images = [];

        foreach ($usesOfTheGroup as $use) {
            $area = $walk->paintedAreaFor($use['placedId']);
            $sizeInPixels = $walk->imageSizeInPixelsFor($use['placedId']);

            if ($area === null || $sizeInPixels === null) {
                continue;
            }

            $box = $this->transformed($area, $use['matrix']);

            foreach ($use['clips'] as $clip) {
                $box = $box?->intersectedWith($clip);
            }

            if ($box !== null) {
                $images[] = ['box' => $box, 'sizeInPixels' => $sizeInPixels];
            }
        }

        return $images;
    }

    /**
     * The matrix of a <use>; null for one that carries a filter or has a transform that is no matrix.
     *
     * @return ?array{float, float, float, float, float, float}
     */
    private function matrixOfUseWithoutFilter(\XMLReader $reader): ?array
    {
        return $reader->getAttribute('filter') === null ? $this->matrixOf($reader->getAttribute('transform')) : null;
    }

    /**
     * The images of a group where the page places it with this matrix, cut to the clip paths of the page. Empty in a group
     * with a transform.
     *
     * @param list<array{box: DrawingBox, sizeInPixels: array{int, int}}> $imagesOfTheGroup
     * @param array{float, float, float, float, float, float}             $placingMatrix
     * @param list<array{transformed: bool, clip: ?DrawingBox, isCutToARectangle: bool}>           $openGroups
     *
     * @return list<array{box: DrawingBox, sizeInPixels: array{int, int}}> the boxes on the page, in points
     */
    private function visibleImagesOfPlacedGroup(array $imagesOfTheGroup, array $placingMatrix, array $openGroups): array
    {
        $visibleImages = [];

        foreach ($imagesOfTheGroup as $image) {
            $box = $this->visibleThrough($this->transformed($image['box'], $placingMatrix), $openGroups);

            if ($box !== null) {
                $visibleImages[] = ['box' => $box, 'sizeInPixels' => $image['sizeInPixels']];
            }
        }

        return $visibleImages;
    }

    /**
     * The id in the `xlink:href="#source-7"` of a <use>; an empty string without a reference.
     */
    private function placedIdOf(\XMLReader $reader): string
    {
        return ltrim((string) ($reader->getAttribute('xlink:href') ?? $reader->getAttribute('href')), '#');
    }

    /**
     * The part of the box that lies inside the clip paths of the open groups; null in a group with a transform.
     *
     * @param list<array{transformed: bool, clip: ?DrawingBox, isCutToARectangle: bool}> $openGroups
     */
    private function visibleThrough(?DrawingBox $box, array $openGroups): ?DrawingBox
    {
        foreach ($openGroups as $group) {
            if ($group['transformed']) {
                return null;
            }

            if ($box !== null && $group['clip'] !== null) {
                $box = $box->intersectedWith($group['clip']);
            }
        }

        return $box;
    }

    /**
     * The box of a <clipPath> of the <defs>: pdftocairo writes the clip region as rectangle paths or <rect> elements.
     * Leaves the reader on the end of the clip path.
     *
     * @param bool $shouldTellRectangles only the painted shapes ask it, and it reads the path data a second time
     *
     * @return ?array{box: DrawingBox, isRectangle: bool} whether the region is one upright rectangle and not several or
     *                                                    another shape; false when that is not asked
     */
    private function clipOf(\XMLReader $reader, bool $shouldTellRectangles): ?array
    {
        if ($reader->isEmptyElement) {
            return null;
        }

        $clipBox = null;
        $isRectangle = false;
        $depth = $reader->depth;

        while ($reader->read() && $reader->depth > $depth) {
            if ($reader->nodeType !== \XMLReader::ELEMENT || !in_array($reader->localName, ['path', 'rect'], true)) {
                continue;
            }

            $box = $reader->localName === 'rect' ? $this->boxOfRectangle($reader) : $this->boxOfPathData((string) $reader->getAttribute('d'));
            $matrix = $this->matrixOf($reader->getAttribute('transform'));

            if ($box !== null && $matrix !== null) {
                $box = $this->transformed($box, $matrix);
                $isRectangle = $shouldTellRectangles && $clipBox === null && $this->keepsRectanglesUpright($matrix) && $this->isRectangle($reader);
                $clipBox = $clipBox === null ? $box : $clipBox->joinedWith($box);
            }
        }

        return $clipBox === null ? null : ['box' => $clipBox, 'isRectangle' => $isRectangle];
    }

    /**
     * Whether a <rect> or a <path> draws one rectangle and nothing else.
     */
    private function isRectangle(\XMLReader $reader): bool
    {
        if ($reader->localName === 'rect') {
            return true;
        }

        $subpaths = PathSegments::of((string) $reader->getAttribute('d'), shouldTakeStraightCurvesAsLines: true);
        $rectangleCount = 0;

        foreach ($subpaths as $subpath) {
            if (!$this->isAsGoodAsARectangle($subpath['points'], $this->boxAround($subpath['points']))) {
                return false;
            }

            ++$rectangleCount;
        }

        return $rectangleCount === 1 && $subpaths->getReturn() === 0;
    }

    private function boxOfRectangle(\XMLReader $reader): ?DrawingBox
    {
        $left = (float) $reader->getAttribute('x');
        $top = (float) $reader->getAttribute('y');
        $width = (float) $reader->getAttribute('width');
        $height = (float) $reader->getAttribute('height');

        return $width > 0.0 && $height > 0.0 ? new DrawingBox($left, $top, $left + $width, $top + $height) : null;
    }

    /**
     * The id in `url(#clip-3)`; an empty string without a clip path.
     */
    private function clipIdOf(?string $clipPath): string
    {
        return preg_match('/^\s*url\(\s*#([^)\s]+)\s*\)\s*$/', (string) $clipPath, $match) === 1 ? $match[1] : '';
    }

    /**
     * @return array{float, float} width and height in points, from the viewBox
     */
    private function pageSize(\XMLReader $reader): array
    {
        $viewBox = preg_split('/[\s,]+/', trim((string) $reader->getAttribute('viewBox'))) ?: [];

        return count($viewBox) === 4 ? [(float) $viewBox[2], (float) $viewBox[3]] : [0.0, 0.0];
    }

    /**
     * The box of a painted path; a path painted only with a stroke is marked as such (a connector when it is thin), and
     * so is a background shape.
     * Null for a path that cannot be seen or read, and for one that draws nothing but ruled lines.
     */
    private function boxOfPath(\XMLReader $reader): ?DrawingBox
    {
        $paint = $this->visiblePaintOf($reader);

        if ($paint === null) {
            return null;
        }

        $pathData = (string) $reader->getAttribute('d');
        $box = $this->boxOfPathData($pathData);
        $matrix = $this->matrixOf($reader->getAttribute('transform'));

        if ($box === null || $matrix === null) {
            return null;
        }

        if ($paint['strokeWidth'] === null && $this->drawsOnlyRules($pathData, $matrix)) {
            return null;
        }

        $halfStroke = ($paint['strokeWidth'] ?? 0.0) / 2;
        $box = $this->transformed($box, $matrix)->widenedBy($halfStroke * $this->scaleOf($matrix));

        $shape = new DrawingBox($box->left, $box->top, $box->right, $box->bottom, isStrokedOnly: !$paint['paintsFill']);
        $isBackground = $paint['paintsFill']
            && $this->keepsRectanglesUpright($matrix)
            && PathOutline::shareOfBoxFilled($pathData) >= self::MIN_SHARE_OF_ITS_BOX_A_BACKGROUND_FILLS;

        return $isBackground ? $shape->asBackground() : $shape;
    }

    /**
     * Whether the matrix only scales, flips, moves or turns by a quarter, so that the box of a rectangle is the rectangle.
     *
     * @param array{float, float, float, float, float, float} $matrix
     */
    private function keepsRectanglesUpright(array $matrix): bool
    {
        [$a, $b, $c, $d] = $matrix;

        return ($b === 0.0 && $c === 0.0) || ($a === 0.0 && $d === 0.0);
    }

    /**
     * Whether a filled path is made of several thin rectangles and nothing else, like the borders of the cells of a table
     * row: its box is as large as the row, but nothing is drawn inside it. A path with a part that PathSegments leaves out
     * is not known well enough to say so. A single thin rectangle needs no answer here, its box is thin itself; one beside
     * a stray point keeps its box. A path of nothing but thin rectangles is no shape, and its pieces shorter than the least
     * length of a rule (3 pt, ruledLineOf()) are no ruled lines either: they are left out altogether.
     *
     * @param array{float, float, float, float, float, float} $matrix
     */
    private function drawsOnlyRules(string $pathData, array $matrix): bool
    {
        if (strpbrk($pathData, 'CQ') !== false) {
            // A curve is always left out: the answer is known without splitting the outline of a map or a letter.
            return false;
        }

        $subpaths = PathSegments::of($pathData);
        $subpathCount = 0;

        foreach ($subpaths as $subpath) {
            $box = $this->transformed($this->boxAround($subpath['points']), $matrix);

            if (min($box->width(), $box->height()) >= self::MAX_RULE_THICKNESS_POINTS) {
                return false;
            }

            ++$subpathCount;
        }

        return $subpathCount >= 2 && $subpaths->getReturn() === 0;
    }

    /**
     * What of the paint of a path can be seen: null when neither the fill nor the stroke is drawn (none, white or a
     * very light tint, or nearly transparent).
     *
     * @return ?array{paintsFill: bool, strokeWidth: ?float, showsStroke: bool} whether the fill shows, the width of a
     *         stroke that is not transparent, and whether that stroke shows (no white or very light tint)
     */
    private function visiblePaintOf(\XMLReader $reader): ?array
    {
        $paint = $this->paintOf($reader);
        $fill = $paint['fill'] ?? 'black';
        $stroke = $paint['stroke'] ?? 'none';
        $paintsFill = $fill !== 'none' && $this->isVisible($paint['fill-opacity'] ?? null) && !$this->isBackgroundTint($fill);
        $paintsStroke = $stroke !== 'none' && $this->isVisible($paint['stroke-opacity'] ?? null);

        if (!$paintsFill && (!$paintsStroke || $this->isBackgroundTint($stroke))) {
            return null;
        }

        return [
            'paintsFill' => $paintsFill,
            'strokeWidth' => $paintsStroke ? max(0.0, (float) ($paint['stroke-width'] ?? '1')) : null,
            'showsStroke' => $paintsStroke && !$this->isBackgroundTint($stroke),
        ];
    }

    /**
     * @param array{float, float, float, float, float, float} $matrix
     */
    private function scaleOf(array $matrix): float
    {
        return sqrt(abs($matrix[0] * $matrix[3] - $matrix[1] * $matrix[2]));
    }

    /**
     * The ruled lines a path draws: the segments of a stroked path, or the thin subpaths of a path that is only filled
     * (poppler draws cell borders as filled rectangles less than a point thick).
     *
     * @param list<array{transformed: bool, clip: ?DrawingBox, isCutToARectangle: bool}> $openGroups
     *
     * @return list<RuledLine>
     */
    private function ruledLinesOfPath(\XMLReader $reader, array $openGroups): array
    {
        // Lines in a group with a transform are not seen (visibleThrough), so their path data is not even parsed.
        $isInTransformedGroup = array_any($openGroups, static fn(array $group): bool => $group['transformed']);
        $paint = $isInTransformedGroup ? null : $this->visiblePaintOf($reader);
        $matrix = $this->matrixOf($reader->getAttribute('transform'));

        if ($paint === null || $matrix === null) {
            return [];
        }

        // A white or tinted stroke around a visible fill (the gap between two cells) draws nothing of its own.
        $strokeWidth = $paint['showsStroke'] ? $paint['strokeWidth'] : null;
        $pathData = (string) $reader->getAttribute('d');
        $boxes = $strokeWidth === null
            ? $this->boxesOfSubpaths($pathData, $matrix)
            : $this->boxesOfStraightSegments($pathData, $matrix, $strokeWidth * $this->scaleOf($matrix));
        $lines = [];

        foreach ($boxes as $box) {
            $visible = $this->visibleThrough($box, $openGroups);
            $line = $visible === null ? null : $this->ruledLineOf($visible);

            if ($line !== null) {
                $lines[] = $line;
            }
        }

        return $lines;
    }

    /**
     * A <rect> on the page is a painted shape only: pdftocairo writes one as large as the page for a fill of everything
     * that the clip path of its group leaves (the tinted ground of a page). Where that is no rectangle, or a mask cuts the
     * fill (the letters of a scanned chart), nothing is known of what is seen, and the fill is left out.
     */
    private function paintRectangle(\XMLReader $reader, DrawingWalk $walk): void
    {
        if (!$walk->shouldReadPaintedShapes || !array_all($walk->openGroups, static fn(array $group): bool => $group['isCutToARectangle'])) {
            return;
        }

        $box = $this->boxOfRectangle($reader);
        $matrix = $this->matrixOf($reader->getAttribute('transform'));
        $paint = $this->paintOf($reader);
        $colour = $this->colourOnPaper($paint['fill'] ?? 'black', $paint['fill-opacity'] ?? null);

        if ($box !== null && $matrix !== null && $colour !== null && $this->keepsRectanglesUpright($matrix)) {
            $walk->addPaintedShapes($this->visibleShapes([$this->transformed($box, $matrix)], $colour, $walk));
        }
    }

    /**
     * The lines and the filled rectangles a path paints, in every colour: first those of its fill, then those of its
     * stroke, which lies on it.
     *
     * @return list<PaintedShape>
     */
    private function paintedShapesOfPath(\XMLReader $reader, DrawingWalk $walk): array
    {
        $matrix = $this->matrixOf($reader->getAttribute('transform'));

        if ($matrix === null) {
            return [];
        }

        $paint = $this->paintOf($reader);
        $pathData = (string) $reader->getAttribute('d');
        $fillColour = $this->colourOnPaper($paint['fill'] ?? 'black', $paint['fill-opacity'] ?? null);
        $strokeColour = $this->colourOnPaper($paint['stroke'] ?? 'none', $paint['stroke-opacity'] ?? null);
        $filled = [];
        $stroked = [];

        if ($fillColour !== null) {
            $rectangles = $this->linesAndRectanglesOf($pathData, $matrix);
            $walk->countFilledRectangles(count($rectangles));

            if (!$walk->shouldReadPaintedShapes) {
                return [];
            }

            $filled = FilledRectangles::withoutHoles($rectangles, ($paint['fill-rule'] ?? '') === 'evenodd', $this->maxDrawnPathsPerPage);
        }

        if ($strokeColour !== null) {
            $thickness = max(0.0, (float) ($paint['stroke-width'] ?? '1')) * $this->scaleOf($matrix);
            $stroked = $this->boxesOfStraightSegments($pathData, $matrix, $thickness, shouldTakeStraightCurvesAsLines: true);
        }

        if ($filled === null || count($stroked) > $this->maxDrawnPathsPerPage) {
            $walk->refusePaintedShapes();

            return [];
        }

        return [...$this->visibleShapes($filled, (string) $fillColour, $walk), ...$this->visibleShapes($stroked, (string) $strokeColour, $walk)];
    }

    /**
     * The lines of a stroke in a very light tint, but not in white, that run slanted at least in a part.
     *
     * @return list<DrawingBox> one per subpath, as far as it can be seen
     */
    private function lightSlantedLinesOfPath(\XMLReader $reader, DrawingWalk $walk): array
    {
        $paint = $this->paintOf($reader);
        $stroke = $paint['stroke'] ?? 'none';
        $colour = $this->colourOnPaper($stroke, $paint['stroke-opacity'] ?? null);
        $matrix = $this->matrixOf($reader->getAttribute('transform'));

        if ($colour === null || $colour === PaintedSurface::PAPER || $matrix === null || !$this->isBackgroundTint($stroke)) {
            return [];
        }

        $lines = [];

        foreach (PathSegments::of((string) $reader->getAttribute('d')) as $subpath) {
            $segments = array_map(fn(array $ends): DrawingBox => $this->transformed($this->boxAround([$ends[0], $ends[1]]), $matrix), $this->segmentsOf($subpath));

            if (!array_all($segments, $this->isUprightOrLevel(...))) {
                $lines[] = $this->visibleThrough($this->transformed($this->boxAround($subpath['points']), $matrix), $walk->openGroups)?->clippedTo($walk->pageWidth, $walk->pageHeight);
            }
        }

        return array_values(array_filter($lines));
    }

    /**
     * @param list<DrawingBox> $boxes
     *
     * @return list<PaintedShape> without the boxes that lie outside the clip paths and the page, and those too small to be
     *                            a line
     */
    private function visibleShapes(array $boxes, string $colour, DrawingWalk $walk): array
    {
        $shapes = [];

        foreach ($boxes as $box) {
            $visible = $this->visibleThrough($box, $walk->openGroups)?->clippedTo($walk->pageWidth, $walk->pageHeight);

            if ($visible === null) {
                continue;
            }

            if ($this->isRule($visible)) {
                $shapes[] = new PaintedShape(PaintedShapeKind::Line, $visible, $colour);
            } elseif (min($visible->width(), $visible->height()) > self::MAX_RULE_THICKNESS_POINTS) {
                $shapes[] = new PaintedShape(PaintedShapeKind::Fill, $visible, $colour);
            }
        }

        return $shapes;
    }

    /**
     * The subpaths of a fill that are as thin as a line or as good as a rectangle.
     *
     * @param array{float, float, float, float, float, float} $matrix
     *
     * @return list<array{box: DrawingBox, direction: int}> as in FilledRectangles
     */
    private function linesAndRectanglesOf(string $pathData, array $matrix): array
    {
        $rectangles = [];

        foreach (PathSegments::of($pathData, shouldTakeStraightCurvesAsLines: true) as $subpath) {
            $outline = $this->boxAround($subpath['points']);
            $box = $this->transformed($outline, $matrix);
            $isThin = min($box->width(), $box->height()) <= self::MAX_RULE_THICKNESS_POINTS;

            if ($isThin || ($this->keepsRectanglesUpright($matrix) && $this->isAsGoodAsARectangle($subpath['points'], $outline))) {
                $rectangles[] = ['box' => $box, 'direction' => $this->signedAreaOf($subpath['points']) < 0.0 ? -1 : 1];
            }
        }

        return $rectangles;
    }

    /**
     * @param list<array{float, float}> $points of a subpath
     */
    private function isAsGoodAsARectangle(array $points, DrawingBox $boxOfThePoints): bool
    {
        return abs($this->signedAreaOf($points)) >= self::MIN_SHARE_OF_ITS_BOX_A_BACKGROUND_FILLS * $boxOfThePoints->width() * $boxOfThePoints->height();
    }

    /**
     * @param list<array{float, float}> $points of a subpath
     *
     * @return float below 0 when the subpath runs the other way round
     */
    private function signedAreaOf(array $points): float
    {
        [$previousX, $previousY] = $points[count($points) - 1];
        $doubledArea = 0.0;

        foreach ($points as [$x, $y]) {
            $doubledArea += $previousX * $y - $x * $previousY;
            [$previousX, $previousY] = [$x, $y];
        }

        return $doubledArea / 2;
    }

    /**
     * @param array{float, float, float, float, float, float} $matrix
     *
     * @return list<DrawingBox> at most one more than the limit of painted paths
     */
    private function boxesOfSubpaths(string $pathData, array $matrix): array
    {
        $boxes = [];

        foreach (PathSegments::of($pathData) as $subpath) {
            if (count($boxes) > $this->maxDrawnPathsPerPage) {
                break;
            }

            $boxes[] = $this->transformed($this->boxAround($subpath['points']), $matrix);
        }

        return $boxes;
    }

    /**
     * The horizontal and vertical segments of a stroked path, as thick as the stroke; none when that is too thick for a rule.
     *
     * @param array{float, float, float, float, float, float} $matrix
     *
     * @return list<DrawingBox> no subpath is read any more when they are more than the limit of painted paths
     */
    private function boxesOfStraightSegments(string $pathData, array $matrix, float $thickness, bool $shouldTakeStraightCurvesAsLines = false): array
    {
        // Not ">": a thickness that is no number (NaN, from infinite values in the drawing) is no rule either.
        if (!($thickness <= self::MAX_RULE_THICKNESS_POINTS)) {
            return [];
        }

        $boxes = [];

        foreach (PathSegments::of($pathData, $shouldTakeStraightCurvesAsLines) as $subpath) {
            if (count($boxes) > $this->maxDrawnPathsPerPage) {
                break;
            }

            foreach ($this->segmentsOf($subpath) as [$from, $to]) {
                $segment = $this->transformed($this->boxAround([$from, $to]), $matrix);

                if ($this->isUprightOrLevel($segment)) {
                    $boxes[] = $segment->widenedBy(max($thickness, 0.1) / 2);
                }
            }
        }

        return $boxes;
    }

    private function isUprightOrLevel(DrawingBox $segment): bool
    {
        return $segment->width() < self::MAX_SLANT_OF_A_RULE_POINTS || $segment->height() < self::MAX_SLANT_OF_A_RULE_POINTS;
    }

    /**
     * @param array{points: list<array{float, float}>, isClosed: bool} $subpath
     *
     * @return list<array{array{float, float}, array{float, float}}> the pairs of points that the stroke connects
     */
    private function segmentsOf(array $subpath): array
    {
        $points = $subpath['points'];
        $segments = [];

        for ($index = 1; $index < count($points); ++$index) {
            $segments[] = [$points[$index - 1], $points[$index]];
        }

        if ($subpath['isClosed'] && count($points) > 2) {
            $segments[] = [$points[count($points) - 1], $points[0]];
        }

        return $segments;
    }

    /**
     * @param list<array{float, float}> $points at least two
     */
    private function boxAround(array $points): DrawingBox
    {
        $xs = array_column($points, 0);
        $ys = array_column($points, 1);
        \assert($xs !== [] && $ys !== []);

        return new DrawingBox(min($xs), min($ys), max($xs), max($ys));
    }

    /**
     * The line that a thin box stands for, in pdftohtml pixels; null for a box that is no line (thick, or short).
     */
    private function ruledLineOf(DrawingBox $box): ?RuledLine
    {
        if (!$this->isRule($box)) {
            return null;
        }

        $isHorizontal = $box->width() >= $box->height();
        $scale = self::PIXELS_PER_POINT;

        return $isHorizontal
            ? new RuledLine(true, ($box->top + $box->bottom) / 2 * $scale, $box->left * $scale, $box->right * $scale)
            : new RuledLine(false, ($box->left + $box->right) / 2 * $scale, $box->top * $scale, $box->bottom * $scale);
    }

    private function isRule(DrawingBox $box): bool
    {
        $isHorizontal = $box->width() >= $box->height();
        $length = $isHorizontal ? $box->width() : $box->height();
        $thickness = $isHorizontal ? $box->height() : $box->width();

        return !($thickness > self::MAX_RULE_THICKNESS_POINTS || $length < self::MIN_RULE_LENGTH_POINTS);
    }

    /**
     * The paint of a path: pdftocairo with cairo 1.18 writes presentation attributes (`fill="rgb(…)"`), older cairo
     * versions (the host's poppler 20.11) write the same properties into the style attribute (`style="fill:rgb(…);…"`),
     * which wins over an attribute.
     *
     * @return array<string, string> property name => value, for the properties the reader uses
     */
    private function paintOf(\XMLReader $reader): array
    {
        $paint = [];

        foreach (self::PAINT_PROPERTIES as $name) {
            $value = $reader->getAttribute($name);
            if ($value !== null) {
                $paint[$name] = trim($value);
            }
        }

        foreach (explode(';', (string) $reader->getAttribute('style')) as $declaration) {
            $parts = explode(':', $declaration, 2);
            $name = trim($parts[0]);

            if (count($parts) === 2 && in_array($name, self::PAINT_PROPERTIES, true)) {
                $paint[$name] = trim($parts[1]);
            }
        }

        return $paint;
    }

    /**
     * A paint with an opacity under 25 % is a faint shade (a watermark, a hatching behind photos), no drawing.
     */
    private function isVisible(?string $opacity): bool
    {
        return $opacity === null || (float) $opacity >= self::MIN_OPACITY;
    }

    /**
     * How a paint looks on white paper, as #rrggbb; what a transparent one really lies on is not worked out. Null for no
     * paint, one that is nearly transparent and one that is no plain colour (a pattern).
     */
    private function colourOnPaper(string $paint, ?string $opacity): ?string
    {
        $channels = $this->isVisible($opacity) ? $this->colourChannels($paint) : null;

        if ($channels === null) {
            return null;
        }

        $share = (float) ($opacity ?? '1');

        return '#' . implode('', array_map(
            static fn(float $channel): string => sprintf('%02x', (int) round((1.0 - (1.0 - $channel) * $share) * 255)),
            $channels,
        ));
    }

    /**
     * White or a very light tint (every colour channel at least 90 %): the shading of table cells and the background of
     * text boxes, no drawing. A colour that cannot be read counts as drawn.
     */
    private function isBackgroundTint(string $paint): bool
    {
        $channels = $this->colourChannels($paint);

        return $channels !== null && min($channels) >= self::MIN_BACKGROUND_CHANNEL;
    }

    /**
     * @return ?non-empty-list<float> red, green and blue from 0 to 1; null for a paint that is no plain colour
     */
    private function colourChannels(string $paint): ?array
    {
        $paint = strtolower(trim($paint));

        if ($paint === 'white') {
            return [1.0, 1.0, 1.0];
        }

        if ($paint === 'black') {
            return [0.0, 0.0, 0.0];
        }

        if (preg_match('/^#([0-9a-f]{6})$/', $paint, $match) === 1) {
            return array_map(static fn(string $hex): float => hexdec($hex) / 255, str_split($match[1], 2));
        }

        if (preg_match('/^rgb\(\s*([\d.]+)(%?)\s*,\s*([\d.]+)(%?)\s*,\s*([\d.]+)(%?)\s*\)$/', $paint, $match) === 1) {
            return [
                (float) $match[1] / ($match[2] === '%' ? 100 : 255),
                (float) $match[3] / ($match[4] === '%' ? 100 : 255),
                (float) $match[5] / ($match[6] === '%' ? 100 : 255),
            ];
        }

        return null;
    }

    /**
     * The box of all coordinates of the path data; null for an empty path or another command than M, L, C, Q or Z,
     * because only these commands carry nothing but absolute coordinate pairs. The box is kept while reading, so the
     * memory stays small; path data longer than 1 MB is refused, because the tokens alone would need many times that.
     *
     * @throws TextExtractionFailedException for path data that is too long
     */
    private function boxOfPathData(string $pathData): ?DrawingBox
    {
        if (strlen($pathData) > $this->maxPathDataBytes) {
            throw new TextExtractionFailedException('The SVG of the page has a path with more than ' . $this->maxPathDataBytes . ' bytes of data');
        }

        preg_match_all(PathSegments::COMMAND_OR_NUMBER_PATTERN, $pathData, $matches);

        $left = $top = INF;
        $right = $bottom = -INF;
        $numberCount = 0;

        foreach ($matches[0] as $token) {
            if (ctype_alpha($token)) {
                if (!in_array($token, ['M', 'L', 'C', 'Q', 'Z'], true)) {
                    return null;
                }
                continue;
            }

            $coordinate = (float) $token;
            if ($numberCount % 2 === 0) {
                $left = min($left, $coordinate);
                $right = max($right, $coordinate);
            } else {
                $top = min($top, $coordinate);
                $bottom = max($bottom, $coordinate);
            }
            ++$numberCount;
        }

        if ($numberCount === 0 || $numberCount % 2 !== 0) {
            return null;
        }

        return new DrawingBox($left, $top, $right, $bottom);
    }

    /**
     * @return ?array{float, float, float, float, float, float} the matrix a, b, c, d, e, f; the identity without a
     *                                                         transform, null for a transform that is no matrix
     */
    private function matrixOf(?string $transform): ?array
    {
        if ($transform === null || trim($transform) === '') {
            return [1.0, 0.0, 0.0, 1.0, 0.0, 0.0];
        }

        if (preg_match(self::MATRIX_PATTERN, $transform, $match) !== 1) {
            return null;
        }

        return [(float) $match[1], (float) $match[2], (float) $match[3], (float) $match[4], (float) $match[5], (float) $match[6]];
    }

    /**
     * The box around the four corners of the box mapped through the matrix (x' = a·x + c·y + e, y' = b·x + d·y + f).
     *
     * @param array{float, float, float, float, float, float} $matrix
     */
    private function transformed(DrawingBox $box, array $matrix): DrawingBox
    {
        [$a, $b, $c, $d, $e, $f] = $matrix;
        $xs = [];
        $ys = [];

        foreach ([[$box->left, $box->top], [$box->right, $box->top], [$box->left, $box->bottom], [$box->right, $box->bottom]] as [$x, $y]) {
            $xs[] = $a * $x + $c * $y + $e;
            $ys[] = $b * $x + $d * $y + $f;
        }

        return new DrawingBox(min($xs), min($ys), max($xs), max($ys));
    }

    /**
     * Leaves out frames and backgrounds of the page and thin filled rules (table borders, separators, underlines); a
     * thin line drawn with a stroke is kept as a connector, because it links the boxes of an organigram or the parts of
     * a chart, but it counts as no shape. A stroked line longer than a connector can be (a column rule, a hairline over
     * half the page) is no connector and no shape.
     *
     * @param list<DrawingBox> $boxes
     *
     * @return array{list<DrawingBox>, list<DrawingBox>} the shapes and the connectors
     */
    private function shapesAndConnectors(array $boxes, float $pageWidth, float $pageHeight): array
    {
        $shapes = [];
        $connectors = [];

        foreach ($boxes as $box) {
            if ($box->width() >= self::MAX_PAGE_COVER * $pageWidth && $box->height() >= self::MAX_PAGE_COVER * $pageHeight) {
                continue;
            }

            if (min($box->width(), $box->height()) >= self::MIN_SIDE_POINTS) {
                $shapes[] = $box;
            } elseif ($box->isStrokedOnly && $this->isShortEnoughForAConnector($box, $pageWidth, $pageHeight)) {
                $connectors[] = $box->asConnector();
            }
        }

        return [$shapes, $connectors];
    }

    /**
     * A connector is at most 150 pt or a quarter of the page side along its direction long.
     */
    private function isShortEnoughForAConnector(DrawingBox $line, float $pageWidth, float $pageHeight): bool
    {
        $isHorizontal = $line->width() >= $line->height();
        $length = $isHorizontal ? $line->width() : $line->height();
        $pageSide = $isHorizontal ? $pageWidth : $pageHeight;

        return $length <= max(self::MAX_CONNECTOR_LENGTH_POINTS, self::MAX_CONNECTOR_PAGE_SHARE * $pageSide);
    }

    /**
     * Joins shapes that overlap or lie close together, also through others (a chain of shapes is one group), and the
     * shapes a connector touches. A connector that touches fewer than two shapes is ignored; no connector widens the
     * box of a group. A group that took in a connector between shapes of different groups is marked as joined by it. The
     * shapes are sorted by their left edge, so each is only compared with the shapes that start before its right edge.
     *
     * @param list<DrawingBox> $shapes
     * @param list<DrawingBox> $connectors
     *
     * @return list<DrawingBox>
     */
    private function groups(array $shapes, array $connectors): array
    {
        usort($shapes, static fn(DrawingBox $a, DrawingBox $b): int => $a->left <=> $b->left);

        $groupByNearness = $this->joinShapesByNearness($shapes);
        [$groupOf, $bridgedShapes] = $this->joinGroupsThroughConnectors($shapes, $connectors, $groupByNearness);

        return $this->buildFinishedGroups($shapes, $groupOf, $bridgedShapes);
    }

    /**
     * @param list<DrawingBox> $shapes sorted by their left edge
     *
     * @return array<int, int> the group of every shape, named by the index of one of its shapes
     */
    private function joinShapesByNearness(array $shapes): array
    {
        $groupOf = array_keys($shapes);
        $count = count($shapes);

        foreach ($shapes as $first => $shape) {
            for ($second = $first + 1; $second < $count && $shapes[$second]->left - self::JOIN_DISTANCE_POINTS <= $shape->right; ++$second) {
                if ($shape->isNear($shapes[$second], self::JOIN_DISTANCE_POINTS)) {
                    $groupOf[self::findRoot($groupOf, $second)] = self::findRoot($groupOf, $first);
                }
            }
        }

        return self::resolveRoots($groupOf);
    }

    /**
     * @param list<DrawingBox> $shapes          sorted by their left edge
     * @param list<DrawingBox> $connectors
     * @param array<int, int>  $groupByNearness the group of every shape before the connectors are applied
     *
     * @return array{array<int, int>, list<int>} the group of every shape afterwards, and for every connector that bridges
     *                                           one of the shapes it touches
     */
    private function joinGroupsThroughConnectors(array $shapes, array $connectors, array $groupByNearness): array
    {
        $groupOf = $groupByNearness;
        $bridgedShapes = [];

        foreach ($connectors as $connector) {
            $touched = $this->findTouchedShapes($connector, $shapes);

            if (count($touched) < 2) {
                continue;
            }

            $touchedGroups = array_unique(array_map(static fn(int $index): int => $groupByNearness[$index], $touched));

            if (count($touchedGroups) > 1) {
                $bridgedShapes[] = $touched[0];
            }

            foreach ($touched as $index) {
                $groupOf[self::findRoot($groupOf, $index)] = self::findRoot($groupOf, $touched[0]);
            }
        }

        return [self::resolveRoots($groupOf), $bridgedShapes];
    }

    /**
     * @param list<DrawingBox> $shapes sorted by their left edge, so the search ends at the first that starts behind the
     *                                 connector
     *
     * @return list<int> the indexes of the shapes the connector touches
     */
    private function findTouchedShapes(DrawingBox $connector, array $shapes): array
    {
        $touched = [];

        foreach ($shapes as $index => $shape) {
            if ($shape->left - self::JOIN_DISTANCE_POINTS > $connector->right) {
                break;
            }

            if ($connector->isNear($shape, self::JOIN_DISTANCE_POINTS)) {
                $touched[] = $index;
            }
        }

        return $touched;
    }

    /**
     * @param list<DrawingBox> $shapes
     * @param array<int, int>  $groupOf       the group of every shape
     * @param list<int>        $bridgedShapes one shape of every connector that bridges
     *
     * @return list<DrawingBox>
     */
    private function buildFinishedGroups(array $shapes, array $groupOf, array $bridgedShapes): array
    {
        $groups = [];
        $partsOf = [];

        foreach ($shapes as $index => $shape) {
            $group = $groupOf[$index];
            $groups[$group] = isset($groups[$group]) ? $groups[$group]->joinedWith($shape) : $shape;
            $partsOf[$group][] = $shape;
        }

        // The facts about a whole group come last, because joining two boxes gives one without them.
        foreach ($partsOf as $group => $parts) {
            if ($this->isImageWithMarksOnly($groups[$group], $parts)) {
                $groups[$group] = $groups[$group]->asImageWithMarksOnly();
            }
        }

        foreach ($bridgedShapes as $index) {
            $groups[$groupOf[$index]] = $groups[$groupOf[$index]]->asJoinedByConnector();
        }

        return array_values($groups);
    }

    /**
     * Whether the group holds an image that would be a graphic alone, and nothing beside its images but marks. Each image
     * is measured by itself, because a box around two small logos may span a whole table. A large image without any mark
     * fits too; this changes nothing, because a group of nothing but images is read as an image anyway.
     *
     * @param list<DrawingBox> $parts the shapes of the group
     */
    private function isImageWithMarksOnly(DrawingBox $group, array $parts): bool
    {
        $images = array_filter($parts, static fn(DrawingBox $part): bool => $part->isImage);
        $otherShapes = array_filter($parts, static fn(DrawingBox $part): bool => !$part->isImage);
        $consistsOfBackgrounds = $group->backgrounds !== null;
        $hasLargeImage = array_any($images, self::isAtLeastAnInchInBothDirections(...));
        $hasOnlyMarksBesideImages = array_all($otherShapes, self::isUnderAnInchInBothDirections(...));

        return $consistsOfBackgrounds && $hasLargeImage && $hasOnlyMarksBesideImages;
    }

    private static function isAtLeastAnInchInBothDirections(DrawingBox $shape): bool
    {
        return $shape->width() >= self::MIN_GRAPHIC_SIDE_POINTS && $shape->height() >= self::MIN_GRAPHIC_SIDE_POINTS;
    }

    private static function isUnderAnInchInBothDirections(DrawingBox $shape): bool
    {
        return $shape->width() < self::MIN_GRAPHIC_SIDE_POINTS && $shape->height() < self::MIN_GRAPHIC_SIDE_POINTS;
    }

    /**
     * Follows the links from a shape to the one that names its group, and shortens them on the way.
     *
     * @param array<int, int> $groupOf the shape each shape is linked to; one that is linked to itself names a group
     */
    private static function findRoot(array &$groupOf, int $index): int
    {
        while ($groupOf[$index] !== $index) {
            $groupOf[$index] = $groupOf[$groupOf[$index]];
            $index = $groupOf[$index];
        }

        return $index;
    }

    /**
     * @param array<int, int> $groupOf as in findRoot()
     *
     * @return array<int, int> the same groups with every shape linked to the one that names its group
     */
    private static function resolveRoots(array $groupOf): array
    {
        foreach (array_keys($groupOf) as $index) {
            $groupOf[$index] = self::findRoot($groupOf, $index);
        }

        return $groupOf;
    }
}
