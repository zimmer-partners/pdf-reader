<?php

declare(strict_types=1);

namespace PdfReader\Layout;

use PdfReader\Document\FootnoteMarker;

/**
 * Finds the complete drawn grids of the tables of amounts on a page: their vertical rules separate at least MIN_COLUMNS
 * columns, at least two of them columns of values, each wide enough for an amount (the narrow ones of a time axis make a chart), horizontal rules separate its rows, and
 * after cutting the text at the rules no cell holds two values beside each other. A title that stands alone in its row
 * runs over the borders under its band (they are painted over there).
 * A closed box of one row right below such a grid, drawn with its column rules, is a grid too: the row of totals.
 * Such a grid gives the cells; on any other page the reading stays as it is. The caller does not ask for pages that are
 * double-page spreads.
 *
 * @internal Helper of the layout reader, not part of the public API.
 */
final class AmountGridFinder
{
    /** A label and two columns of values. */
    private const int MIN_COLUMNS = 3;
    /** A grid this wide is a table of amounts without further proof: the appendices of bl-afp leave most columns empty. */
    private const int MIN_COLUMNS_OF_A_WIDE_GRID = 12;
    /** Vertical rules of a grid as wide as that (a column has one rule on each side, shared with its neighbours). */
    private const int MIN_RULES_OF_A_WIDE_GRID = 10;
    /** A narrower table of amounts has at least this many columns of values; a grid of text (a synopsis) has none or one. */
    private const int MIN_COLUMNS_OF_VALUES = 2;
    /** A column holds values when at least this share of the texts in its cells is nothing but values. */
    private const float MIN_SHARE_OF_VALUES_IN_A_COLUMN_OF_VALUES = 0.6;
    private const int MIN_VALUES_IN_A_COLUMN_OF_VALUES = 2;
    /** The same for a row of totals in a box of its own, which has one line (measured on six pages of one private sample). */
    private const int MIN_VALUES_IN_A_COLUMN_OF_A_ROW_OF_TOTALS = 1;
    private const int MIN_ROW_RULES = 2;
    /** The vertical rules of one grid share their top and bottom within this. */
    private const float SAME_END_TOLERANCE_IN_PIXELS = 4.0;
    /** The band of a group title, painted over the borders, is lower than this; so is the blank before a row of totals. */
    private const float MAX_HEIGHT_OF_A_GAP_IN_THE_BORDERS_IN_PIXELS = 60.0;
    /** A row boxed beyond such a gap is of the grid when at least this share of the grid's vertical rules run in it. */
    private const float MIN_SHARE_OF_VERTICAL_RULES_THAT_GO_ON_BEYOND_A_GAP = 0.5;
    /** A rule between rows runs from border to border; an underline or a strike through stays well short of this. */
    private const float MIN_SHARE_OF_A_COLUMN_CROSSED_BY_A_ROW_RULE = 0.8;
    /** A rule that starts further right than this share of the columns underlines a group of columns, no row. */
    private const float MAX_SHARE_OF_COLUMNS_LEFT_OF_A_PARTIAL_RULE = 0.5;
    /** A border of a column runs over at least a row; the strokes of letters drawn as outlines are shorter. */
    private const float MIN_LENGTH_OF_A_COLUMN_RULE_IN_PIXELS = 20.0;
    /** A narrower column holds no amount: the columns of the quarters of a chart of a schedule. */
    private const float MIN_WIDTH_OF_A_COLUMN_IN_PIXELS = 20.0;
    /** The texts of a title are at most this share of their height apart. */
    private const float MAX_SHARE_OF_THE_HEIGHT_BETWEEN_THE_TEXTS_OF_A_TITLE = 0.5;
    /** A raised note number is lower than this share of its line: it is no second value of its cell. */
    private const float MAX_SHARE_OF_THE_LINE_HEIGHT_OF_A_NOTE_NUMBER = 0.85;

    /**
     * @return list<Region> the regions of kind AmountGrid, with the heights of the full rules as row boundaries, from top to
     *                      bottom; no two share a row
     */
    public function findAll(PageFragments $page, PageRules $rules): array
    {
        if (abs($rules->pageHeight - $page->height) > PageRules::MAX_SHARE_OF_HEIGHT_DIFFERENCE_TO_THE_TEXT * $page->height) {
            return [];
        }

        $merged = $this->mergeRules($rules);
        $grids = [];

        while (($stretch = $this->findTallestStretch($merged)) !== null) {
            $found = $this->findGridAround($page, $merged, $rules, $stretch, $grids);
            $merged = $merged->withoutVerticalsBetween(min($stretch[0], $found->top ?? INF), max($stretch[1], $found->bottom ?? -INF));

            if ($found !== null && !array_any($grids, static fn(Region $grid): bool => $found->firstRow < $grid->firstRow + $grid->rowCount && $grid->firstRow < $found->firstRow + $found->rowCount)) {
                $grids[] = $found;
            }
        }

        usort($grids, static fn(Region $a, Region $b): int => $a->firstRow <=> $b->firstRow);

        return $grids;
    }

    /**
     * @param array{float, float} $stretch top and bottom of the vertical rule that the grid grows from
     * @param list<Region>        $grids   those found before
     */
    private function findGridAround(PageFragments $page, MergedRules $merged, PageRules $rules, array $stretch, array $grids): ?Region
    {
        $extent = [$stretch[0], $this->limitToTheLowestRowRule($merged, $stretch)];
        $extended = $this->extendOverGapsInTheBorders($merged, $extent[0], $extent[1]);
        $extended = [$extended[0], $this->limitToTheLowestRowRule($merged, $extended)];

        // Rows beyond a gap that do not fit the cells must not cost the grid itself.
        return $this->findRegionBetween($page, $merged, $rules, $extended, $grids)
            ?? ($extended === $extent ? null : $this->findRegionBetween($page, $merged, $rules, $extent, $grids));
    }

    /**
     * @param array{float, float} $extent top and bottom of the grid
     * @param list<Region>        $grids  those found before
     */
    private function findRegionBetween(PageFragments $page, MergedRules $merged, PageRules $rules, array $extent, array $grids): ?Region
    {
        $region = $this->buildRegion($page, $merged, $rules->graphics, $extent[0], $extent[1]);

        return $region !== null && $this->keepsItsTextInItsCells($page, $region, $rules, $grids) ? $region : null;
    }

    /**
     * @param list<VectorRegion> $graphics
     */
    private function buildRegion(PageFragments $page, MergedRules $merged, array $graphics, float $top, float $bottom): ?Region
    {
        $rows = FragmentRows::of($page->fragments);
        $rowIndexes = array_keys(array_filter($rows, fn(array $row): bool => $this->isBetween($this->findCentreOf($row), $top, $bottom)));

        if ($rowIndexes === []) {
            return null;
        }

        [$firstRow, $lastRow] = [min($rowIndexes), max($rowIndexes)];
        $fragments = array_merge(...array_slice($rows, $firstRow, $lastRow - $firstRow + 1));
        \assert($fragments !== []);
        $edges = $this->findColumnEdges($merged, $top, $bottom, $fragments);
        $columns = $edges === null ? [] : GridGeometry::buildColumns($edges, $this->keepFragmentsBetween($fragments, $edges));

        if ($edges === null || count($columns) < self::MIN_COLUMNS || $this->holdsANarrowColumn($columns, $edges[0]) || GridGeometry::holdsAGraphic($graphics, $edges, $top, $bottom)) {
            return null;
        }

        $rowRules = $this->findRowRules($merged, $columns, $edges[0], $top, $bottom);

        if (count($rowRules) < self::MIN_ROW_RULES) {
            return null;
        }

        $fullRules = array_filter($rowRules, static fn(array $rule): bool => $rule['firstColumn'] === 0);
        $rowsOfTheGrid = array_slice($rows, $firstRow, $lastRow - $firstRow + 1);
        $borders = $this->removeBordersUnderTitles($this->findBorders($merged, $columns), $columns, $rowsOfTheGrid, array_column($fullRules, 'height'));

        return new Region(
            min(array_map(static fn(TextFragment $fragment): float => $fragment->top, $rows[$firstRow])),
            max(array_map(static fn(TextFragment $fragment): float => $fragment->top + $fragment->height, $rows[$lastRow])),
            $columns,
            RegionKind::AmountGrid,
            $firstRow,
            $lastRow - $firstRow + 1,
            rowBoundaries: array_column($fullRules, 'height'),
            isRuledGrid: true,
            amountGrid: new AmountGrid($columns, $rowRules, $borders),
        );
    }

    /**
     * @param non-empty-list<array{left: float, right: float}> $columns
     */
    private function holdsANarrowColumn(array $columns, float $leftEdge): bool
    {
        foreach ($columns as $column) {
            if ($column['right'] - $leftEdge < self::MIN_WIDTH_OF_A_COLUMN_IN_PIXELS) {
                return true;
            }

            $leftEdge = $column['right'];
        }

        return false;
    }

    /**
     * A title that stands alone between two rules of the rows, starts in the first column and holds no value is written
     * over the borders: there they are not drawn for the reader.
     *
     * @param list<list<array{float, float}>>                  $borders
     * @param non-empty-list<array{left: float, right: float}> $columns
     * @param list<non-empty-list<TextFragment>>               $rows       of the grid
     * @param list<float>                                      $fullRules  the heights of the rules across all columns
     *
     * @return list<list<array{float, float}>>
     */
    private function removeBordersUnderTitles(array $borders, array $columns, array $rows, array $fullRules): array
    {
        $bands = [];

        foreach ($rows as $row) {
            $above = array_filter($fullRules, fn(float $height): bool => $height < $this->findCentreOf($row));
            $below = array_filter($fullRules, fn(float $height): bool => $height > $this->findCentreOf($row));

            if ($above !== [] && $below !== []) {
                $bands[(string) max($above)][] = ['row' => $row, 'bottom' => min($below)];
            }
        }

        foreach ($bands as $top => $lines) {
            if (count($lines) !== 1 || !$this->isTitle($lines[0]['row'], $columns[0]['right'])) {
                continue;
            }

            $right = max(array_map(static fn(TextFragment $fragment): float => GridGeometry::findRightEndOfText($fragment), $lines[0]['row']));

            foreach ($borders as $column => $stretches) {
                if ($columns[$column]['right'] < $right) {
                    $borders[$column] = $this->cutOutOfStretches($stretches, (float) $top, $lines[0]['bottom']);
                }
            }
        }

        return $borders;
    }

    /**
     * @param non-empty-list<TextFragment> $row from left to right
     */
    private function isTitle(array $row, float $rightOfTheFirstColumn): bool
    {
        for ($index = 1; $index < count($row); ++$index) {
            if ($row[$index]->left - $row[$index - 1]->right > self::MAX_SHARE_OF_THE_HEIGHT_BETWEEN_THE_TEXTS_OF_A_TITLE * $row[$index]->height) {
                return false;
            }
        }

        return $row[0]->left < $rightOfTheFirstColumn
            && !array_any($row, static fn(TextFragment $fragment): bool => array_any(explode(' ', $fragment->text), AmountPages::isValue(...)));
    }

    /**
     * @param list<array{float, float}> $stretches
     *
     * @return list<array{float, float}> the stretches without the part from $top to $bottom
     */
    private function cutOutOfStretches(array $stretches, float $top, float $bottom): array
    {
        $rest = [];

        foreach ($stretches as [$from, $to]) {
            if ($from < $top) {
                $rest[] = [$from, min($to, $top)];
            }

            if ($to > $bottom) {
                $rest[] = [max($from, $bottom), $to];
            }
        }

        return $rest;
    }

    /**
     * A tall rule can run far beyond the rows of the table (a frame of the page): the grid ends at its lowest row rule.
     *
     * @param array{float, float} $stretch
     */
    private function limitToTheLowestRowRule(MergedRules $rules, array $stretch): float
    {
        $heights = [];

        foreach ($rules->horizontals as $horizontal) {
            if ($this->isAtTheHeightOfTheGrid($horizontal['position'], $stretch[0], $stretch[1])) {
                $heights[] = $horizontal['position'];
            }
        }

        return $heights === [] ? $stretch[1] : min($stretch[1], max($heights) + GridGeometry::RULE_TOLERANCE_IN_PIXELS);
    }

    /**
     * Whether at least MIN_ROW_RULES horizontal rules end at or cross this vertical rule within its stretch: a rule that
     * no row rule meets (the frame of a page) is no border of a grid.
     *
     * @param array{float, float} $stretch
     */
    private function isMetByRowRules(MergedRules $rules, float $position, array $stretch): bool
    {
        $meeting = array_filter($rules->horizontals, fn(array $horizontal): bool => $this->isAtTheHeightOfTheGrid($horizontal['position'], $stretch[0], $stretch[1])
            && array_any($horizontal['stretches'], static fn(array $span): bool => $span[0] <= $position + GridGeometry::RULE_TOLERANCE_IN_PIXELS
                && $span[1] >= $position - GridGeometry::RULE_TOLERANCE_IN_PIXELS));

        return count($meeting) >= self::MIN_ROW_RULES;
    }

    /**
     * @return array{float, float}|null top and bottom of the longest stretch of a vertical rule that row rules meet
     */
    private function findTallestStretch(MergedRules $rules): ?array
    {
        $tallest = null;

        foreach ($rules->verticals as $vertical) {
            foreach ($vertical['stretches'] as $stretch) {
                if ($this->isMetByRowRules($rules, $vertical['position'], $stretch) && ($tallest === null || $stretch[1] - $stretch[0] > $tallest[1] - $tallest[0])) {
                    $tallest = $stretch;
                }
            }
        }

        return $tallest;
    }

    /**
     * The borders of a grid can stop and start again: a band painted over them holds a group title, and a row of totals
     * stands a little apart. The rows beyond such a gap belong to the grid when most of its vertical rules run on there
     * and the grid is wide: the boxes of two tables of a few columns, one above the other, are two grids.
     *
     * @return array{float, float} top and bottom of the grid
     */
    private function extendOverGapsInTheBorders(MergedRules $rules, float $top, float $bottom): array
    {
        $ofTheGrid = array_values(array_filter($rules->verticals, static fn(array $vertical): bool => array_any(
            $vertical['stretches'],
            static fn(array $stretch): bool => $stretch[0] <= $top + self::SAME_END_TOLERANCE_IN_PIXELS && $stretch[1] >= $bottom - self::SAME_END_TOLERANCE_IN_PIXELS,
        )));

        if (count($ofTheGrid) < self::MIN_RULES_OF_A_WIDE_GRID) {
            return [$top, $bottom];
        }

        $stretches = array_merge([], ...array_column($ofTheGrid, 'stretches'));
        $minCount = self::MIN_SHARE_OF_VERTICAL_RULES_THAT_GO_ON_BEYOND_A_GAP * count($ofTheGrid);

        do {
            $above = array_filter($stretches, static fn(array $stretch): bool => $stretch[0] < $top - self::SAME_END_TOLERANCE_IN_PIXELS
                && $stretch[1] >= $top - self::MAX_HEIGHT_OF_A_GAP_IN_THE_BORDERS_IN_PIXELS);
            $below = array_filter($stretches, static fn(array $stretch): bool => $stretch[1] > $bottom + self::SAME_END_TOLERANCE_IN_PIXELS
                && $stretch[0] <= $bottom + self::MAX_HEIGHT_OF_A_GAP_IN_THE_BORDERS_IN_PIXELS);
            $growsUp = $above !== [] && count($above) >= $minCount;
            $growsDown = $below !== [] && count($below) >= $minCount;
            $top = $growsUp ? min(array_column($above, 0)) : $top;
            $bottom = $growsDown ? max(array_column($below, 1)) : $bottom;
        } while ($growsUp || $growsDown);

        return [$top, $bottom];
    }

    /**
     * The vertical rules that lie within the height of the grid. Where the rules between the rows reach beyond the
     * outermost of them, their ends are the edges of the grid; else the outermost text of its rows is.
     *
     * @param non-empty-list<TextFragment> $fragments of the rows of the grid
     *
     * @return non-empty-list<float>|null from left to right; null without a vertical rule
     */
    private function findColumnEdges(MergedRules $rules, float $top, float $bottom, array $fragments): ?array
    {
        $edges = [];

        foreach ($rules->verticals as $vertical) {
            $isOfTheGrid = array_any($vertical['stretches'], static fn(array $stretch): bool => ($stretch[0] >= $top - self::SAME_END_TOLERANCE_IN_PIXELS
                && $stretch[1] <= $bottom + self::SAME_END_TOLERANCE_IN_PIXELS)
                || ($stretch[0] <= $top + self::SAME_END_TOLERANCE_IN_PIXELS && $stretch[1] >= $bottom - self::SAME_END_TOLERANCE_IN_PIXELS));

            if ($isOfTheGrid) {
                $edges[] = $vertical['position'];
            }
        }

        if ($edges === []) {
            return null;
        }

        [$left, $right] = $this->findEndsOfTheRowRules($rules, $edges[0], $edges[count($edges) - 1], $top, $bottom);
        $left ??= min(array_map(static fn(TextFragment $fragment): float => $fragment->left, $fragments));
        $right ??= max(array_map(static fn(TextFragment $fragment): float => $fragment->right, $fragments));

        if ($left < $edges[0] - GridGeometry::RULE_TOLERANCE_IN_PIXELS) {
            array_unshift($edges, $left);
        }

        if ($right > $edges[count($edges) - 1] + GridGeometry::RULE_TOLERANCE_IN_PIXELS) {
            $edges[] = $right;
        }

        return $edges;
    }

    /**
     * @return array{float|null, float|null} how far the horizontal rules that cross all vertical ones reach beyond them
     */
    private function findEndsOfTheRowRules(MergedRules $rules, float $firstRule, float $lastRule, float $top, float $bottom): array
    {
        $ends = [];

        foreach ($rules->horizontals as $horizontal) {
            if (!$this->isAtTheHeightOfTheGrid($horizontal['position'], $top, $bottom)) {
                continue;
            }

            foreach ($horizontal['stretches'] as [$from, $to]) {
                if (MergedRules::measureCover([[$from, $to]], $firstRule, $lastRule) >= self::MIN_SHARE_OF_A_COLUMN_CROSSED_BY_A_ROW_RULE * ($lastRule - $firstRule)) {
                    $ends[] = [$from, $to];
                }
            }
        }

        return $ends === [] ? [null, null] : [min(array_column($ends, 0)), max(array_column($ends, 1))];
    }

    /**
     * The horizontal rules that reach the right edge and cross every column from one in the left half on.
     *
     * @param non-empty-list<array{left: float, right: float}> $columns
     *
     * @return list<array{height: float, firstColumn: int}>
     */
    private function findRowRules(MergedRules $rules, array $columns, float $leftEdge, float $top, float $bottom): array
    {
        $rowRules = [];

        foreach ($rules->horizontals as $horizontal) {
            if (!$this->isAtTheHeightOfTheGrid($horizontal['position'], $top, $bottom)) {
                continue;
            }

            $firstColumn = count($columns);

            while ($firstColumn > 0 && $this->crossesColumn($horizontal['stretches'], $firstColumn === 1 ? $leftEdge : $columns[$firstColumn - 2]['right'], $columns[$firstColumn - 1]['right'])) {
                --$firstColumn;
            }

            if ($firstColumn <= self::MAX_SHARE_OF_COLUMNS_LEFT_OF_A_PARTIAL_RULE * count($columns)) {
                $rowRules[] = ['height' => $horizontal['position'], 'firstColumn' => $firstColumn];
            }
        }

        return $rowRules;
    }

    /**
     * @param list<array{float, float}> $stretches of a horizontal rule
     */
    private function crossesColumn(array $stretches, float $left, float $right): bool
    {
        return MergedRules::measureCover($stretches, $left, $right) >= self::MIN_SHARE_OF_A_COLUMN_CROSSED_BY_A_ROW_RULE * ($right - $left);
    }

    /**
     * @param non-empty-list<array{left: float, right: float}> $columns
     *
     * @return list<list<array{float, float}>> the drawn stretches of the border right of every column but the last
     */
    private function findBorders(MergedRules $rules, array $columns): array
    {
        return array_map(static function (array $column) use ($rules): array {
            $stretches = [];

            foreach ($rules->verticals as $vertical) {
                if (abs($vertical['position'] - $column['right']) <= GridGeometry::RULE_TOLERANCE_IN_PIXELS) {
                    array_push($stretches, ...$vertical['stretches']);
                }
            }

            return $stretches;
        }, array_slice($columns, 0, -1));
    }

    /**
     * Cuts the texts at the rules of the grid, as the line building does, and looks at what is left.
     *
     * @param list<Region> $grids those found before
     */
    private function keepsItsTextInItsCells(PageFragments $page, Region $region, PageRules $rules, array $grids): bool
    {
        $grid = $region->amountGrid;
        \assert($grid !== null);
        $right = $region->columns[count($region->columns) - 1]['right'];
        $rows = FragmentRows::of(GridCellFragments::cut($page, [$region], $rules)->fragments);

        if (count($region->columns) < self::MIN_COLUMNS_OF_A_WIDE_GRID) {
            $minValues = $this->isBoxOfOneRowBelowAGrid($region, $rules, $grids) ? self::MIN_VALUES_IN_A_COLUMN_OF_A_ROW_OF_TOTALS : self::MIN_VALUES_IN_A_COLUMN_OF_VALUES;

            if (!$this->holdsColumnsOfValues($rows, $region, $minValues)) {
                return false;
            }
        }

        foreach ($rows as $row) {
            $inTheGrid = array_values(array_filter($row, fn(TextFragment $fragment): bool => $this->isBetween($fragment->centerHeight(), $region->top, $region->bottom)
                && $this->isBetween(($fragment->left + $fragment->right) / 2, $region->columns[0]['left'] - GridGeometry::RULE_TOLERANCE_IN_PIXELS, $right)));

            if ($inTheGrid !== [] && (array_any($inTheGrid, fn(TextFragment $fragment): bool => $this->runsAcrossADrawnBorder($fragment, $grid))
                || $this->holdsValuesBesideEachOther($inTheGrid, $grid))) {
                return false;
            }
        }

        return true;
    }

    /**
     * Whether the region is a closed box of one row, the next row of the page below a grid, whose column rules are second
     * stretches of rules of that grid: the box of its row of totals (AmountGridRows::appendTotalRow()).
     *
     * @param list<Region> $grids those found before: the tallest rules come first, so a grid comes before its box
     */
    private function isBoxOfOneRowBelowAGrid(Region $box, PageRules $rules, array $grids): bool
    {
        $gridAbove = array_find($grids, static fn(Region $grid): bool => $grid->firstRow + $grid->rowCount === $box->firstRow);
        $centre = ($box->top + $box->bottom) / 2;
        $isClosed = array_any($box->rowBoundaries, static fn(float $height): bool => $height < $centre)
            && array_any($box->rowBoundaries, static fn(float $height): bool => $height > $centre);

        if ($gridAbove === null || $box->rowCount !== 1 || !$isClosed) {
            return false;
        }

        $runsBetween = static fn(array $vertical, float $top, float $bottom): bool => array_any(
            $vertical['stretches'],
            static fn(array $stretch): bool => $stretch[0] <= $bottom && $stretch[1] >= $top,
        );
        $rulesOfTheBox = array_filter($this->mergeRules($rules)->verticals, static fn(array $vertical): bool => $runsBetween($vertical, $centre, $centre));

        return array_all($rulesOfTheBox, static fn(array $vertical): bool => $runsBetween($vertical, $gridAbove->top, $gridAbove->bottom));
    }

    private function mergeRules(PageRules $rules): MergedRules
    {
        return MergedRules::of($rules->lines)->withoutShortVerticals(self::MIN_LENGTH_OF_A_COLUMN_RULE_IN_PIXELS);
    }

    /**
     * A table of amounts has columns of values; the synopses and the other grids of text that the drawn rules make do not.
     *
     * @param list<non-empty-list<TextFragment>> $rows      the rows of the page, the texts cut at the rules
     * @param int                                $minValues in a column of values
     */
    private function holdsColumnsOfValues(array $rows, Region $region, int $minValues): bool
    {
        /** @var array<int, array{all: int, values: int}> $texts */
        $texts = array_fill(0, count($region->columns), ['all' => 0, 'values' => 0]);

        foreach (array_merge(...$rows) as $fragment) {
            $column = GridGeometry::findColumnAt(($fragment->left + $fragment->right) / 2, $this->findEdgesOf($region));

            if ($column === null || !$this->isBetween($fragment->centerHeight(), $region->top, $region->bottom)) {
                continue;
            }

            $words = preg_split('/\s+/u', FootnoteMarker::strip($fragment->text), -1, PREG_SPLIT_NO_EMPTY) ?: [];
            $isValue = $words !== [] && array_all($words, AmountPages::isValue(...));
            $texts[$column] = ['all' => $texts[$column]['all'] + 1, 'values' => $texts[$column]['values'] + ($isValue ? 1 : 0)];
        }

        $columnsOfValues = array_filter($texts, static fn(array $column): bool => $column['values'] >= $minValues
            && $column['values'] >= self::MIN_SHARE_OF_VALUES_IN_A_COLUMN_OF_VALUES * $column['all']);

        return count($columnsOfValues) >= self::MIN_COLUMNS_OF_VALUES;
    }

    /**
     * @return non-empty-list<float> the edges of the columns of the region, from left to right
     */
    private function findEdgesOf(Region $region): array
    {
        return [$region->columns[0]['left'], ...array_column($region->columns, 'right')];
    }

    private function runsAcrossADrawnBorder(TextFragment $fragment, AmountGrid $grid): bool
    {
        $end = GridGeometry::findRightEndOfText($fragment);

        return array_any(array_keys($grid->borders), static fn(int $column): bool => $grid->columns[$column]['right'] > $fragment->left + GridGeometry::RULE_TOLERANCE_IN_PIXELS
            && $grid->columns[$column]['right'] < $end - GridGeometry::RULE_TOLERANCE_IN_PIXELS
            && $grid->isBorderDrawn($column, $fragment->centerHeight()));
    }

    /**
     * Whether a cell of this line holds two or more values and nothing else: columns that no rule separates.
     *
     * @param non-empty-list<TextFragment> $line from left to right
     */
    private function holdsValuesBesideEachOther(array $line, AmountGrid $grid): bool
    {
        $lineHeight = max(array_map(static fn(TextFragment $fragment): float => $fragment->height, $line));
        $textsOfCells = [];
        $column = 0;
        $cell = 0;

        foreach ($line as $fragment) {
            $middle = ($fragment->left + $fragment->right) / 2;

            while ($column < count($grid->columns) - 1 && $middle > $grid->columns[$column]['right']) {
                $cell = $grid->isBorderDrawn($column, $fragment->centerHeight()) ? $column + 1 : $cell;
                ++$column;
            }

            if ($fragment->height >= self::MAX_SHARE_OF_THE_LINE_HEIGHT_OF_A_NOTE_NUMBER * $lineHeight) {
                $textsOfCells[$cell][] = $fragment->text;
            }
        }

        return array_any($textsOfCells, static function (array $texts): bool {
            $words = preg_split('/\s+/u', implode(' ', $texts), -1, PREG_SPLIT_NO_EMPTY) ?: [];

            return count($words) > 1 && array_all($words, AmountPages::isValue(...));
        });
    }

    private function isAtTheHeightOfTheGrid(float $height, float $top, float $bottom): bool
    {
        return $this->isBetween($height, $top - GridGeometry::RULE_TOLERANCE_IN_PIXELS, $bottom + GridGeometry::RULE_TOLERANCE_IN_PIXELS);
    }

    /**
     * @param non-empty-list<TextFragment> $fragments
     * @param non-empty-list<float>        $edges
     *
     * @return non-empty-list<TextFragment> those whose middle lies between the outer edges: a margin tab beside the grid
     *                                      is no start of its first column
     */
    private function keepFragmentsBetween(array $fragments, array $edges): array
    {
        $between = array_values(array_filter($fragments, static fn(TextFragment $fragment): bool => GridGeometry::findColumnAt(($fragment->left + $fragment->right) / 2, $edges) !== null));

        return $between === [] ? $fragments : $between;
    }

    /**
     * @param non-empty-list<TextFragment> $row
     */
    private function findCentreOf(array $row): float
    {
        return (min(array_map(static fn(TextFragment $fragment): float => $fragment->top, $row))
            + max(array_map(static fn(TextFragment $fragment): float => $fragment->top + $fragment->height, $row))) / 2;
    }

    private function isBetween(float $value, float $from, float $to): bool
    {
        return $value >= $from && $value <= $to;
    }
}
