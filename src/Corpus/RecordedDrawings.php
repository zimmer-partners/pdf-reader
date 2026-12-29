<?php

declare(strict_types=1);

namespace PdfReader\Corpus;

use PdfReader\Exception\TextExtractionFailedException;
use PdfReader\Layout\PdfLayout;
use PdfReader\Layout\SvgDrawingReader;

/**
 * Adds what the recorded drawings of one document (`page-<page>.svg`) show to its layout: the vector regions and, when
 * the loaded git state knows them, the places of the images and the drawn grids. The worker of the corpus comparison and
 * the tools load this file against old git states, so it names no class that an old state lacks and asks the layout
 * whether it knows the placed images and the drawn grids. That is enough: the drawing reader got readDrawing() before the
 * layout got withPlacedImages(), and what readDrawing() gives got its grids together with withDrawnGrids(), so no state
 * has the second without the first.
 *
 * @internal Part of the corpus tool, not part of the public API (use CorpusCommand, PdfSource and its loaders).
 */
final readonly class RecordedDrawings
{
    public function __construct(private CorpusStore $store, private string $id) {}

    /**
     * All or nothing: a drawing that cannot be read costs the findings of the whole document.
     *
     * @param PdfLayout $layout of the loaded git state
     *
     * @return PdfLayout the layout with the findings
     *
     * @throws TextExtractionFailedException when a drawing cannot be read
     */
    public function addTo(object $layout): object
    {
        $reader = new SvgDrawingReader();
        $knowsPlacedImages = self::hasMethodInTheLoadedState($layout, 'withPlacedImages');
        $knowsDrawnGrids = self::hasMethodInTheLoadedState($layout, 'withDrawnGrids');
        $regions = [];
        $placedImages = [];
        $drawnGrids = [];

        foreach ($this->store->svgPages($this->id) as $page => $file) {
            $svg = (string) file_get_contents($file);

            if (!$knowsPlacedImages) {
                array_push($regions, ...$reader->read($svg, $page - 1));

                continue;
            }

            $drawing = $reader->readDrawing($svg, $page - 1);
            array_push($regions, ...$drawing->regions);
            array_push($placedImages, ...$drawing->placedImages);

            if ($knowsDrawnGrids) {
                array_push($drawnGrids, ...$drawing->grids);
            }
        }

        $layout = $layout->withVectorRegions($regions);

        if ($knowsPlacedImages) {
            $layout = $layout->withPlacedImages($placedImages);
        }

        return $knowsDrawnGrids ? $layout->withDrawnGrids($drawnGrids) : $layout;
    }

    /**
     * Whether the class has the method in the loaded git state, which may be older than this checkout. A method of its
     * own because PHPStan knows only the classes of this checkout and calls the question on a PdfLayout always true.
     */
    private static function hasMethodInTheLoadedState(object $objectOfTheState, string $method): bool
    {
        return method_exists($objectOfTheState, $method);
    }
}
