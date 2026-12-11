<?php

declare(strict_types=1);

namespace PdfReader\Structure;

use PdfReader\Document\TableCell;
use PdfReader\Document\TableRow;
use PdfReader\Document\TextBlock;
use PdfReader\Layout\LayoutLine;
use PdfReader\Layout\Region;
use PdfReader\Layout\RegionKind;

/**
 * Reads the regions of text cells that the measured column analysis found (a synopsis: two or three columns of
 * paragraphs that start on the same rows) as tables: one table per region, so never over a page break. TextCellRows
 * cuts the lines of the region into rows and cells; a region it refuses stays as it is, its lines go on to the
 * following stages.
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
final class TextCellTableDetector implements StructureStage
{
    private const MAX_HEADER_CELL_LENGTH = 80;
    private const MAX_TITLE_DISTANCE_IN_LINE_PITCHES = 3.0;
    /** The top of a line may lie this far above the top of its region (rows are joined within a few pixels). */
    private const REGION_TOLERANCE_IN_PIXELS = 1.0;

    public function __construct(private readonly TextCellRows $rows) {}

    public function apply(StructureDraft $draft): StructureDraft
    {
        if ($draft->columnRegions === []) {
            return $draft;
        }

        $items = $draft->items;
        $pitches = LinePitches::of($draft);
        $positionsByPage = $this->collectLinePositionsByPage($items);
        /** @var array<int, array{int, FlowItem}> $tablesByFirstPosition first position => last position and the table */
        $tablesByFirstPosition = [];

        foreach ($draft->columnRegions as $pageIndex => $regions) {
            foreach ($regions as $region) {
                if ($region->kind !== RegionKind::TextCells || $region->half !== null) {
                    continue;
                }

                $positions = $this->findPositionsInRegion($items, $positionsByPage[$pageIndex] ?? [], $region);
                $table = $positions === [] ? null : $this->readTable($items, $positions, $region, $pitches);

                if ($table !== null) {
                    $tablesByFirstPosition[$table[0]] = [$table[1], $table[2]];
                }
            }
        }

        return $tablesByFirstPosition === [] ? $draft : $draft->withItems($this->replaceByTables($items, $tablesByFirstPosition));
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
     * @param list<FlowItem>     $items
     * @param non-empty-list<int> $positions
     *
     * @return array{int, int, FlowItem}|null the first and the last position the table replaces and the table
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

        $lines = array_map(static fn(int $position): LayoutLine => $items[$position]->line ?? throw new \LogicException('A line item has a line.'), range($firstPosition, $positions[array_key_last($positions)]));
        $cells = $this->rows->cut($lines, $columnLefts);

        if ($cells === null) {
            return null;
        }

        $first = $items[$firstPosition];
        $table = FlowItem::ofBlock(TextBlock::table($this->buildRows($cells)), $first->pageIndex, $first->pageHeight, FlowBounds::around($lines), $first->printedPage);

        return [$firstPosition, $positions[array_key_last($positions)], $table];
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

    /**
     * @param non-empty-list<non-empty-list<TableCell>> $cells
     *
     * @return non-empty-list<TableRow>
     */
    private function buildRows(array $cells): array
    {
        $isHeader = $this->isHeaderRow($cells[0]);
        $rows = [];

        foreach ($cells as $index => $rowCells) {
            $rows[] = new TableRow($rowCells, $isHeader && $index === 0);
        }

        return $rows;
    }

    /**
     * @param non-empty-list<TableCell> $cells
     */
    private function isHeaderRow(array $cells): bool
    {
        $filled = array_filter($cells, static fn(TableCell $cell): bool => !$cell->isEmpty());

        foreach ($filled as $cell) {
            if (!$cell->bold || mb_strlen($cell->text) > self::MAX_HEADER_CELL_LENGTH || str_contains($cell->text, "\n") || SentenceEnd::isAt($cell->text)) {
                return false;
            }
        }

        return $filled !== [];
    }

    /**
     * @param list<FlowItem>                        $items
     * @param array<int, array{int, FlowItem}> $tablesByFirstPosition
     *
     * @return list<FlowItem>
     */
    private function replaceByTables(array $items, array $tablesByFirstPosition): array
    {
        $kept = [];
        $skipUntil = -1;

        foreach ($items as $position => $item) {
            if ($position <= $skipUntil) {
                continue;
            }

            if (isset($tablesByFirstPosition[$position])) {
                [$skipUntil, $table] = $tablesByFirstPosition[$position];
                $kept[] = $table;
                continue;
            }

            $kept[] = $item;
        }

        return $kept;
    }
}
