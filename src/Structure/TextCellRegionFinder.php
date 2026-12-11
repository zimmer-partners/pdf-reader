<?php

declare(strict_types=1);

namespace PdfReader\Structure;

use PdfReader\Document\TableCell;
use PdfReader\Layout\LayoutLine;
use PdfReader\Layout\Region;
use PdfReader\Layout\RegionKind;

/**
 * Decides which regions of text cells that the measured column analysis found (a synopsis: two or three columns of
 * paragraphs that start on the same rows) become tables: one table per region, so never over a page break. TextCellRows
 * cuts the lines of the region into rows and cells; a region it refuses is no table. TextCellTableDetector builds the
 * blocks, HeadingDetector leaves the lines of the accepted regions alone, so both agree on the regions.
 *
 * The line right above the region is its title row when its runs start at the edges of the columns of the region (the
 * titles of the columns "Geltendes Recht", "Version Ratschlag", "Antrag" lie above a band whose left column is empty on
 * the page: the title then names that column, too). The first row of the table is its header row when every cell is
 * short (at most 80 characters, one line), has no sentence end and is bold.
 *
 * Without regions (the splitter reading) the draft stays as it is. Runs after FootnoteExtractor and PageNumberRemover
 * (page notes and numbers are gone, markers in cells are numbered) and before TableDetector, which only sees the lines
 * of the regions that are no text cells. A table keeps the box of its lines (FlowItem::bounds()).
 *
 * @internal Helper of the structure stages, not part of the public API.
 */
final class TextCellRegionFinder
{
    private const MAX_TITLE_DISTANCE_IN_LINE_PITCHES = 3.0;
    /** The top of a line may lie this far above the top of its region (rows are joined within a few pixels). */
    private const REGION_TOLERANCE_IN_PIXELS = 1.0;

    public function __construct(private readonly TextCellRows $rows) {}

    /**
     * @return list<array{first: int, last: int, lines: non-empty-list<LayoutLine>, cells: non-empty-list<non-empty-list<TableCell>>}> the
     *         tables of the draft by their first and last position among the items (the title line above a band included)
     */
    public function find(StructureDraft $draft): array
    {
        if ($draft->columnRegions === []) {
            return [];
        }

        $items = $draft->items;
        $pitches = LinePitches::of($draft);
        $positionsByPage = $this->collectLinePositionsByPage($items);
        $tables = [];

        foreach ($draft->columnRegions as $pageIndex => $regions) {
            foreach ($regions as $region) {
                if ($region->kind !== RegionKind::TextCells || $region->half !== null) {
                    continue;
                }

                $positions = $this->findPositionsInRegion($items, $positionsByPage[$pageIndex] ?? [], $region);
                $table = $positions === [] ? null : $this->readTable($items, $positions, $region, $pitches);

                if ($table !== null) {
                    $tables[] = $table;
                }
            }
        }

        return $tables;
    }

    /**
     * @param list<FlowItem> $items
     *
     * @return array<int, list<int>> page index => positions of the line items of the page
     */
    private function collectLinePositionsByPage(array $items): array
    {
        $positions = [];

        foreach ($items as $position => $item) {
            if ($item->line !== null) {
                $positions[$item->pageIndex][] = $position;
            }
        }

        return $positions;
    }

    /**
     * @param list<FlowItem> $items
     * @param list<int>      $linePositionsOfPage
     *
     * @return list<int> the positions of the lines inside the region, one after the other in the flow; none when a block lies between them
     */
    private function findPositionsInRegion(array $items, array $linePositionsOfPage, Region $region): array
    {
        $positions = [];

        foreach ($linePositionsOfPage as $position) {
            $line = $items[$position]->line;
            \assert($line !== null);

            if ($line->top >= $region->top - self::REGION_TOLERANCE_IN_PIXELS && $line->top <= $region->bottom) {
                $positions[] = $position;
            }
        }

        if ($positions === [] || $positions[array_key_last($positions)] - $positions[0] + 1 !== count($positions)) {
            return [];
        }

        return $positions;
    }

    /**
     * @param list<FlowItem>      $items
     * @param non-empty-list<int> $positions
     *
     * @return array{first: int, last: int, lines: non-empty-list<LayoutLine>, cells: non-empty-list<non-empty-list<TableCell>>}|null
     */
    private function readTable(array $items, array $positions, Region $region, LinePitches $pitches): ?array
    {
        $firstPosition = $positions[0];
        $columnLefts = array_map(static fn(array $column): float => $column['left'], $region->columns);

        if ($columnLefts === []) {
            return null;
        }

        $title = $this->findTitleAbove($items, $firstPosition, $region, $pitches);
        $titleLefts = $title === null ? null : $this->rows->columnsNamedByTitle($title, $columnLefts);

        if ($titleLefts !== null) {
            --$firstPosition;
            $columnLefts = $titleLefts;
        }

        $lastPosition = $positions[array_key_last($positions)];
        $lines = array_map(static fn(int $position): LayoutLine => $items[$position]->line ?? throw new \LogicException('A line item has a line.'), range($firstPosition, $lastPosition));
        $cells = $this->rows->cut($lines, $columnLefts);

        return $cells === null ? null : ['first' => $firstPosition, 'last' => $lastPosition, 'lines' => $lines, 'cells' => $cells];
    }

    /**
     * @param list<FlowItem> $items
     */
    private function findTitleAbove(array $items, int $firstPosition, Region $region, LinePitches $pitches): ?LayoutLine
    {
        $above = $items[$firstPosition - 1] ?? null;
        $first = $items[$firstPosition];

        if ($above?->line === null || $above->pageIndex !== $first->pageIndex || $above->line->top >= $region->top - self::REGION_TOLERANCE_IN_PIXELS) {
            return null;
        }

        $distance = $region->top - $above->line->top;

        return $distance <= self::MAX_TITLE_DISTANCE_IN_LINE_PITCHES * $pitches->pitchFor($above) ? $above->line : null;
    }
}
