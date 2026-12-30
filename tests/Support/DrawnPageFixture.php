<?php

declare(strict_types=1);

namespace PdfReader\Tests\Support;

use PdfReader\Layout\DrawnGrid;
use PdfReader\Layout\LayoutLine;
use PdfReader\Layout\LayoutPage;
use PdfReader\Layout\PdfLayout;
use PdfReader\Layout\PopplerXmlLayoutReader;
use PdfReader\Layout\SvgDrawingReader;
use PdfReader\Structure\AmountText;
use PdfReader\Structure\ColumnsOfTheText;
use PdfReader\Structure\GraphicRegionFilter;
use PdfReader\Structure\RowsOfTheText;
use PdfReader\Structure\StructureDraft;

/**
 * Real pages of the corpus with their text (tests/fixtures/layout/columns) and their drawing (tests/fixtures/svg), read as
 * PdfConverter reads them: the rules for the readers of the layout, the regions, the placed images and the drawn grids.
 */
final class DrawnPageFixture
{
    /**
     * @param int ...$pages the page numbers in the document, as the name of the layout fixture writes them
     */
    public static function layout(string $document, int ...$pages): PdfLayout
    {
        $xml = self::read(sprintf('layout/columns/%s-p%s.xml', $document, implode('-p', $pages)));
        $drawings = array_map(static fn(int $page): string => self::read(sprintf('svg/%s-page-%d.svg', $document, $page)), array_values($pages));
        $reader = new SvgDrawingReader();
        $regions = [];
        $placedImages = [];
        $grids = [];

        foreach ($drawings as $pageIndex => $svg) {
            $drawing = $reader->readDrawing($svg, $pageIndex);
            array_push($regions, ...$drawing->regions);
            array_push($placedImages, ...$drawing->placedImages);
            array_push($grids, ...$drawing->grids);
        }

        return new PopplerXmlLayoutReader()->read($xml, static fn(): array => array_map($reader->readRuledLines(...), $drawings))
            ->withVectorRegions($regions)
            ->withPlacedImages($placedImages)
            ->withDrawnGrids($grids);
    }

    /**
     * With a line above the text of the first page: a grid with the first line of a document is no table
     * (DrawnGridRefusal::BeginsTheDocument), and a single page is a document that can begin with one.
     */
    public static function layoutAfterALine(string $document, int ...$pages): PdfLayout
    {
        $layout = self::layout($document, ...$pages);
        $first = $layout->pages[0];
        $lines = [LayoutBuilder::lineWithRuns([['Vorwort', 100.0, 160.0]], 10.0), ...$first->lines];

        return new PdfLayout(...[...get_object_vars($layout), 'pages' => [new LayoutPage($first->height, $lines, $first->width), ...array_slice($layout->pages, 1)]]);
    }

    /**
     * The draft before the first stage, with the regions that are judged as graphics.
     */
    public static function draft(string $document, int $page): StructureDraft
    {
        return GraphicRegionFilter::judgeRegionsUnlessAlreadyJudged(StructureDraft::fromLayout(self::layout($document, $page)), new AmountText());
    }

    /**
     * @param int $number the place of the grid on the page, from 0
     */
    public static function grid(string $document, int $page, int $number = 0): DrawnGrid
    {
        return self::layout($document, $page)->drawnGrids[$number] ?? throw new \RuntimeException(sprintf('No grid %d on page %d of %s', $number, $page, $document));
    }

    /**
     * @param int $number the place of the grid on the page, from 0
     *
     * @return array<int, non-empty-array<int, non-empty-list<LayoutLine>>> see RowsOfTheText::collectLinesByDrawnRow()
     */
    public static function linesByDrawnRow(string $document, int $page, int $number): array
    {
        return RowsOfTheText::collectLinesByDrawnRow(self::grid($document, $page, $number), self::layout($document, $page)->pages[0]->lines);
    }

    /**
     * @param int $number the place of the grid on the page, from 0
     *
     * @return array<int, non-empty-list<LayoutLine>> see ColumnsOfTheText::collectLinesOfDrawnColumns(); with the rows of the text
     */
    public static function linesOfDrawnColumn(string $document, int $page, int $number, int $column): array
    {
        $lines = self::layout($document, $page)->pages[0]->lines;

        return ColumnsOfTheText::collectLinesOfDrawnColumns(RowsOfTheText::addTo(self::grid($document, $page, $number), $lines), $lines)[$column] ?? [];
    }

    private static function read(string $path): string
    {
        $content = file_get_contents(__DIR__ . '/../fixtures/' . $path);

        if ($content === false) {
            throw new \RuntimeException('Missing fixture ' . $path);
        }

        return $content;
    }
}
