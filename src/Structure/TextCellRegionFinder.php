<?php

declare(strict_types=1);

namespace PdfReader\Structure;

use PdfReader\Document\TableCell;
use PdfReader\Layout\LayoutLine;
use PdfReader\Layout\TextCellMeasures;
use PdfReader\Layout\Region;
use PdfReader\Layout\RegionKind;

/**
 * Decides which regions of text cells that the column analysis found (a synopsis: two or three columns of
 * paragraphs that start on the same rows) become tables: one table per region (the regions of the halves of a double-page
 * spread are skipped), so never over a page break; only the rest of a cell that the page break cut goes back into the
 * last row of the table above (TextCellContinuation). TextCellRows cuts the lines of the region into rows and cells; a
 * region it refuses is no table. TextCellTableDetector builds the blocks, HeadingDetector leaves the lines of the
 * accepted regions alone, so both agree on the regions.
 *
 * The region is extended over the lines above and below it that go on its first and last paragraph (the column
 * analysis cuts at rows and can begin and end inside a paragraph). The bold line right above the region is its title
 * row when its runs start at the edges of the columns of the region (the titles of the columns "Geltendes Recht",
 * "Version Ratschlag", "Antrag" lie above a band whose left column is empty on the page: the title then names that
 * column, too). Without regions (a draft built by hand) there is no table.
 *
 * A region that a drawn grid holds is read as the grid draws it: no lines above or below it, no title line, and its rows
 * end at the drawn rules.
 *
 * @internal Helper of the structure stages, not part of the public API.
 */
final class TextCellRegionFinder
{
    private const MAX_TITLE_DISTANCE_IN_LINE_PITCHES = 3.0;

    private readonly TextCellContinuation $continuation;

    public function __construct(private readonly TextCellRows $rows, LineJoiner $lineJoiner = new LineJoiner())
    {
        $this->continuation = new TextCellContinuation($lineJoiner);
    }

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
        /** @var array<int, true> $taken positions that a table has */
        $taken = [];

        foreach ($draft->columnRegions as $pageIndex => $regions) {
            foreach ($regions as $region) {
                if ($region->kind !== RegionKind::TextCells || $region->half !== null) {
                    continue;
                }

                $positions = $this->findPositionsInRegion($items, $positionsByPage[$pageIndex] ?? [], $region);
                $above = $tables === [] ? null : $tables[count($tables) - 1];

                $followsTheTableAbove = $positions !== [] && $above !== null && $above['last'] === $positions[0] - 1;

                if ($region->isOnlyContinuation && !$followsTheTableAbove) {
                    continue;
                }

                if ($region->continuesGridAbove && $followsTheTableAbove) {
                    $joined = $this->joinContinuation($items, $positions, $region, $above);

                    if ($joined !== null) {
                        $tables[count($tables) - 1] = $joined['table'];
                        $taken += array_fill_keys(range($joined['table']['first'], $joined['table']['last']), true);
                        $positions = $joined['rest'];
                    }
                }

                $table = $positions === [] ? null : $this->readTable($items, $positions, $region, $pitches, $taken);

                if ($table !== null) {
                    $tables[] = $table;
                    $taken += array_fill_keys(range($table['first'], $table['last']), true);
                }
            }
        }

        return $tables;
    }

    /**
     * The rest of the last row of the table above that stands at the top of the region: its lines up to the first row rule
     * inside the region, or, where no rule runs inside it (rows stand apart by white lines only), its first row of
     * paragraphs. Where a cell of it goes on, the row takes the text, and the table takes those lines.
     *
     * @param list<FlowItem>                                                                                                            $items
     * @param non-empty-list<int>                                                                                                       $positions of the region
     * @param array{first: int, last: int, lines: non-empty-list<LayoutLine>, cells: non-empty-list<non-empty-list<TableCell>>} $above
     *
     * @return array{table: array{first: int, last: int, lines: non-empty-list<LayoutLine>, cells: non-empty-list<non-empty-list<TableCell>>}, rest: list<int>}|null
     *         the table above with the joined row and the positions of the region below the box; null when no cell goes on
     */
    private function joinContinuation(array $items, array $positions, Region $region, array $above): ?array
    {
        $columnLefts = array_map(static fn(array $column): float => $column['left'], $region->columns);

        if ($columnLefts === []) {
            return null;
        }

        $lines = array_map(static fn(int $position): LayoutLine => $items[$position]->line ?? throw new \LogicException('A line item has a line.'), $positions);
        $lineCount = $this->countLinesAboveTheFirstRuleInside($lines, $region->rowBoundaries)
            ?? $this->rows->countLinesOfTheFirstRow($lines, $columnLefts);
        $box = array_slice($positions, 0, $lineCount);
        $lines = array_slice($lines, 0, $lineCount);
        $cells = $lines === [] ? null : $this->rows->cutLinesIntoRowsOfCells($lines, $columnLefts, [], true);
        $lastRow = $cells === null ? null : $this->continuation->join($above['cells'][count($above['cells']) - 1], $cells);

        if ($lastRow === null) {
            return null;
        }

        $above['cells'][count($above['cells']) - 1] = $lastRow;
        // The box of the table stays that of its own page: the lines of the next page are not part of it.
        $above['last'] = $box[count($box) - 1];

        return ['table' => $above, 'rest' => array_slice($positions, count($box))];
    }

    /**
     * @param list<LayoutLine> $lines         of a region from top to bottom
     * @param list<float>      $rowBoundaries the heights of its drawn row rules, its frame included
     *
     * @return int|null how many lines stand above the first rule that runs between two of the lines; null when none does
     */
    private function countLinesAboveTheFirstRuleInside(array $lines, array $rowBoundaries): ?int
    {
        for ($index = 1; $index < count($lines); ++$index) {
            $above = $lines[$index - 1]->top + $lines[$index - 1]->height / 2;
            $below = $lines[$index]->top + $lines[$index]->height / 2;

            if (array_any($rowBoundaries, static fn(float $height): bool => $height > $above && $height < $below)) {
                return $index;
            }
        }

        return null;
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

            if ($line->top >= $region->top - TextCellMeasures::REGION_TOP_TOLERANCE_IN_PIXELS && $line->top <= $region->bottom) {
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
     * @param array<int, true>    $taken
     *
     * @return array{first: int, last: int, lines: non-empty-list<LayoutLine>, cells: non-empty-list<non-empty-list<TableCell>>}|null
     */
    private function readTable(array $items, array $positions, Region $region, LinePitches $pitches, array $taken): ?array
    {
        $columnLefts = array_map(static fn(array $column): float => $column['left'], $region->columns);

        if ($columnLefts === []) {
            return null;
        }

        [$firstPosition, $lastPosition] = $region->isRuledGrid
            ? [$positions[0], $positions[array_key_last($positions)]]
            : $this->extendOverParagraphs($items, $positions[0], $positions[array_key_last($positions)], $columnLefts, $pitches, $taken);

        $title = !$region->isRuledGrid && $firstPosition === $positions[0] ? $this->findTitleAbove($items, $firstPosition, $region, $pitches) : null;
        $titleLefts = $title === null ? null : $this->rows->columnsNamedByTitle($title, $columnLefts);

        if ($titleLefts !== null) {
            --$firstPosition;
            $columnLefts = $titleLefts;
        }

        $lines = array_map(static fn(int $position): LayoutLine => $items[$position]->line ?? throw new \LogicException('A line item has a line.'), range($firstPosition, $lastPosition));
        $cells = $this->rows->cutLinesIntoRowsOfCells($lines, $columnLefts, $region->rowBoundaries, $region->isRuledGrid);

        return $cells === null ? null : ['first' => $firstPosition, 'last' => $lastPosition, 'lines' => $lines, 'cells' => $cells];
    }

    /**
     * The band of text cells can begin and end inside a paragraph (the column analysis cuts at rows): the lines above its
     * first line and below its last line that go on with the paragraph belong to the table. A line goes on when it lies
     * at a normal line gap, fits the columns, is no bold heading line and the line next to it has no sentence end.
     * Lines that are not taken by this stay as they are.
     *
     * @param list<FlowItem>        $items
     * @param non-empty-list<float> $columnLefts
     * @param array<int, true>      $taken
     *
     * @return array{int, int} the first and the last position of the table
     */
    private function extendOverParagraphs(array $items, int $first, int $last, array $columnLefts, LinePitches $pitches, array $taken): array
    {
        while (isset($items[$first - 1]) && !isset($taken[$first - 1]) && $this->goesOn($items[$first - 1], $items[$first], $columnLefts, $pitches)) {
            --$first;
        }

        while (isset($items[$last + 1]) && !isset($taken[$last + 1]) && $this->goesOn($items[$last], $items[$last + 1], $columnLefts, $pitches)) {
            ++$last;
        }

        return [$first, $last];
    }

    /**
     * @param non-empty-list<float> $columnLefts
     */
    private function goesOn(FlowItem $upper, FlowItem $lower, array $columnLefts, LinePitches $pitches): bool
    {
        if ($upper->line === null || $lower->line === null || $upper->pageIndex !== $lower->pageIndex) {
            return false;
        }

        $gap = $lower->line->top - $upper->line->top;
        $upperRuns = $this->rows->findLastRunOfEachColumn($upper->line, $columnLefts);
        $lowerRuns = $this->rows->findLastRunOfEachColumn($lower->line, $columnLefts);

        if ($gap <= 0.0 || $gap > TextCellMeasures::PARAGRAPH_GAP_FACTOR * $pitches->pitchFor($lower) || $upperRuns === null || $lowerRuns === null
            || $upper->line->bold || $lower->line->bold) {
            return false;
        }

        // Every column that goes on below has a paragraph above it that has not ended.
        foreach (array_keys($lowerRuns) as $column) {
            if (!isset($upperRuns[$column]) || SentenceEnd::isAt($upperRuns[$column]->text)) {
                return false;
            }
        }

        return true;
    }

    /**
     * @param list<FlowItem> $items
     */
    private function findTitleAbove(array $items, int $firstPosition, Region $region, LinePitches $pitches): ?LayoutLine
    {
        $above = $items[$firstPosition - 1] ?? null;
        $first = $items[$firstPosition];

        if ($above?->line === null || $above->pageIndex !== $first->pageIndex || $above->line->top >= $region->top - TextCellMeasures::REGION_TOP_TOLERANCE_IN_PIXELS) {
            return null;
        }

        $distance = $region->top - $above->line->top;

        return $above->line->bold && $distance <= self::MAX_TITLE_DISTANCE_IN_LINE_PITCHES * $pitches->pitchFor($above) ? $above->line : null;
    }
}
