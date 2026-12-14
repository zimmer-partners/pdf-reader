<?php

declare(strict_types=1);

namespace PdfReader\Layout;

use PdfReader\Profile\Conventions;

/**
 * Corrects the regions of the column analysis with the drawn rules of the page. Where a drawn grid holds the columns of
 * a candidate region (a region of text columns, unclear or of text cells), its rows become one region of text cells with
 * the columns of the drawn vertical rules and the heights of the horizontal ones as row boundaries. A region of text
 * cells without a grid gets the horizontal rules that cross all its columns as row boundaries.
 *
 * Where that made no grid, a drawn vertical rule with text on both sides makes a grid of its own when it is a framed
 * table or when the paragraphs beside it start on the same rows (texts side by side in two languages, a synopsis): see
 * areCellsOfText(). Such a grid takes all rows within the rule, of any region but an amount table. Rows of text columns
 * are meant to be among them: the German and French agreement of 26.0645.01, pages 41 to 48, is read by the column
 * analysis as columns and is a table of paragraph pairs (the only document of the two corpora where this happens).
 *
 * A box at the top of the next page with the column rules of the last grid of a page is marked (markContinuationOfGrid):
 * a cell that the page break cut goes on in it.
 *
 * A grid that holds a graphic (a map, a chart, pictograms) is a dashboard or a layout of boxes, no table: it stays text.
 *
 * A grid takes rows of the candidate regions (text columns, unclear, text cells) and the rows of one column right above
 * or below them that lie within its rules and cross none (header rows, rows with text in one cell only); rows of an
 * amount table stay.
 *
 * A region has a grid when in every gutter a vertical rule covers at least 0.6 of its height, and along that rule at
 * least two horizontal rules cross every column of the grid. It stays as it is when no row of the grid holds text in
 * two columns, or when a piece of text of the grid spans a rule (two cells that pdftohtml wrote as one fragment) or lies
 * outside it. A grid whose columns lie closer than paragraphs need may hold such a piece: GridCellFragments cuts it at
 * the rule, and the reading of text cells decides whether the grid is a table of text or goes to the reading of amount
 * tables. The thresholds are chosen on the library corpus and the documents of bs-docs only.
 *
 * Pages that are double-page spreads are not refined: the reading of the tables skips their halves.
 *
 * @internal Helper of the layout reader, not part of the public API.
 */
final class RuledGridRefiner
{
    /** The hits of the investigation of 2026-12-12 cover 0.86 to 1.0 of their band, regions that are no grid 0 to 0.28. */
    private const MIN_SHARE_OF_HEIGHT_COVERED_BY_A_RULE = 0.6;
    private const MIN_ROW_RULES = 2;
    /** A single row beside a rule is a label and its value, or a legend: it stays as it is. */
    private const MIN_ROWS_OF_TEXT_BESIDE_RULES = 2;
    /** A rule between rows runs from border to border; an underline or a strike through stays well short of this. */
    private const MIN_SHARE_OF_A_COLUMN_CROSSED_BY_A_ROW_RULE = 0.8;
    /** An empty stretch this narrow between two rules is a double line, no column. */
    private const MIN_WIDTH_OF_AN_EMPTY_COLUMN_IN_PIXELS = 20.0;
    /** A space is at most about this share of the height of its text. */
    private const SHARE_OF_THE_HEIGHT_OF_A_TRAILING_SPACE = 0.5;
    /** A rule may lie this far outside the gutter that the text leaves, and text this far beyond a rule. */
    private const RULE_TOLERANCE_IN_PIXELS = 3.0;
    /** The vertical rule of a gutter is searched at least this wide, also where the text leaves a narrower gutter. */
    private const MIN_WIDTH_OF_A_GUTTER_SEARCH_IN_PIXELS = 4 * self::RULE_TOLERANCE_IN_PIXELS;
    /** A rule between rows may lie this far above the first or below the last text of a region of text cells. */
    private const ROW_RULE_MARGIN_IN_PIXELS = 30.0;
    /** A graphic as large as this share of the grid is a background or a frame, not a picture in a cell. */
    private const MIN_SHARE_OF_THE_GRID_COVERED_BY_A_BACKGROUND = 0.9;
    /** A graphic belongs to the grid that holds at least this share of its area. */
    private const MIN_SHARE_OF_A_GRAPHIC_INSIDE_ITS_GRID = 0.5;

    private readonly NumericShare $numericShare;
    private readonly RowStartAlignment $rowAlignment;

    public function __construct(Conventions $conventions = new Conventions())
    {
        $this->numericShare = new NumericShare($conventions);
        $this->rowAlignment = new RowStartAlignment();
    }

    /**
     * @param list<Region> $regions the regions of the page from the column analysis
     *
     * @return list<Region> from top to bottom
     */
    public function refine(PageFragments $page, array $regions, PageRules $rules): array
    {
        $isSpread = array_any($regions, static fn(Region $region): bool => $region->half !== null);

        if ($isSpread || abs($rules->pageHeight - $page->height) > PageRules::MAX_SHARE_OF_HEIGHT_DIFFERENCE_TO_THE_TEXT * $page->height) {
            return $regions;
        }

        $merged = MergedRules::of($rules->lines);
        $rows = FragmentRows::of($page->fragments);
        $grids = [];

        foreach ($regions as $region) {
            $grid = $this->isCandidate($region) ? $this->findGrid($region, $regions, $rows, $merged, $rules->graphics) : null;

            if ($grid !== null && !array_any($grids, static fn(RuledGrid $other): bool => $grid->firstRow <= $other->lastRow && $other->firstRow <= $grid->lastRow)) {
                $grids[] = $grid;
            }
        }

        foreach ($this->findStretchesOfVerticalRules($merged) as [$top, $bottom]) {
            $grid = $this->findGridBesideRules($top, $bottom, $regions, $rows, $merged, $rules->graphics);

            if ($grid !== null && !$this->overlapsAGrid($grid, $grids)) {
                $grids[] = $grid;
            }
        }

        return array_map(fn(Region $region): Region => $this->withRowRules($region, $merged), $this->insertGrids($regions, $grids, $rows));
    }

    /**
     * The regions of the page with the box at its top that has the column rules of the grid at the end of the page before
     * marked: a cell of that grid may go on in it. Such a box is a region of text cells also with text in one column only.
     *
     * @param list<Region> $regions   the regions of the page
     * @param Region       $gridAbove the last grid of the page before
     *
     * @return list<Region> from top to bottom; unchanged when the page has no such box
     */
    public function markContinuationOfGrid(PageFragments $page, array $regions, PageRules $rules, Region $gridAbove): array
    {
        $merged = MergedRules::of($rules->lines);
        $rows = FragmentRows::of($page->fragments);
        $grid = $this->findBoxAtTheTop($rows, $merged, $regions, $rules->graphics, $gridAbove);

        if ($grid === null) {
            return $regions;
        }

        foreach ($regions as $index => $region) {
            if ($region->isRuledGrid && $region->firstRow === $grid->firstRow) {
                $regions[$index] = $region->asContinuationOfTheGridAbove();

                return $regions;
            }
        }

        return $this->insertGrids($regions, [$grid], $rows, isContinuation: true);
    }

    /**
     * @param list<non-empty-list<TextFragment>> $rows    the rows of the page
     * @param list<Region>                       $regions of the page
     * @param list<VectorRegion>                 $graphics of the page
     */
    private function findBoxAtTheTop(array $rows, MergedRules $rules, array $regions, array $graphics, Region $gridAbove): ?RuledGrid
    {
        $stretches = $this->findStretchesOfVerticalRules($rules);
        usort($stretches, static fn(array $a, array $b): int => $a[0] <=> $b[0]);

        foreach ($stretches as [$top, $bottom]) {
            $rowIndexes = array_keys(array_filter($rows, fn(array $row): bool => $this->isBetween($this->findCentreOf($row), $top, $bottom)));

            if ($rowIndexes === [] || $this->holdsARowOfAnAmountTable($regions, $rowIndexes)) {
                continue;
            }

            [$firstRow, $lastRow] = [min($rowIndexes), max($rowIndexes)];
            $fragments = array_merge(...array_slice($rows, $firstRow, $lastRow - $firstRow + 1));
            \assert($fragments !== []);
            $edges = $this->findColumnEdges($rules, $top, $bottom, $fragments);
            $columns = $this->buildColumns($edges, $fragments);

            if ($columns === [] || !$this->haveTheSameRightEdges($columns, $gridAbove->columns)
                || $this->holdsAGraphic($graphics, $edges, $top, $bottom) || $this->holdsTextAcrossRules($edges, $fragments)) {
                continue;
            }

            $rowBoundaries = $this->findRowRules($rules, $columns, $top - self::RULE_TOLERANCE_IN_PIXELS, $bottom + self::RULE_TOLERANCE_IN_PIXELS);

            return new RuledGrid($firstRow, $lastRow, $this->findTopOf($rows[$firstRow]), $this->findBottomOf($rows[$lastRow]), $columns, $rowBoundaries);
        }

        return null;
    }

    /**
     * @param list<array{left: float, right: float}> $columns
     * @param list<array{left: float, right: float}> $others
     */
    private function haveTheSameRightEdges(array $columns, array $others): bool
    {
        return count($columns) === count($others)
            && array_all($columns, static fn(array $column, int $index): bool => abs($column['right'] - $others[$index]['right']) <= self::RULE_TOLERANCE_IN_PIXELS);
    }

    /**
     * @param list<RuledGrid> $grids
     */
    private function overlapsAGrid(RuledGrid $grid, array $grids): bool
    {
        return array_any($grids, static fn(RuledGrid $other): bool => $grid->firstRow <= $other->lastRow && $other->firstRow <= $grid->lastRow);
    }

    /**
     * @return list<array{float, float}> top and bottom of every stretch of a vertical rule, the longest first
     */
    private function findStretchesOfVerticalRules(MergedRules $rules): array
    {
        $stretches = [];

        foreach ($rules->verticals as $vertical) {
            array_push($stretches, ...$vertical['stretches']);
        }

        usort($stretches, static fn(array $a, array $b): int => ($b[1] - $b[0]) <=> ($a[1] - $a[0]) ?: $a[0] <=> $b[0]);

        return $stretches;
    }

    /**
     * A grid along the vertical rules from $top to $bottom that needs no band of the column analysis: its columns are
     * those the rules separate, its rows all rows of the page within that height (none of an amount table).
     *
     * @param list<Region>                       $regions  of the page
     * @param list<non-empty-list<TextFragment>> $rows     the rows of the page
     * @param list<VectorRegion>                 $graphics of the page
     */
    private function findGridBesideRules(float $top, float $bottom, array $regions, array $rows, MergedRules $rules, array $graphics): ?RuledGrid
    {
        $rowIndexes = array_keys(array_filter($rows, fn(array $row): bool => $this->isBetween($this->findCentreOf($row), $top, $bottom)));

        if ($rowIndexes === [] || $this->holdsARowOfAnAmountTable($regions, $rowIndexes)) {
            return null;
        }

        [$firstRow, $lastRow] = [min($rowIndexes), max($rowIndexes)];
        $gridRows = array_slice($rows, $firstRow, $lastRow - $firstRow + 1);
        \assert($gridRows !== []);
        $fragments = array_merge(...$gridRows);
        $edges = $this->findColumnEdges($rules, $top, $bottom, $fragments);
        $columns = $this->buildColumns($edges, $fragments);

        if (count($columns) < 2 || $this->isDataGrid($columns) || $this->holdsAGraphic($graphics, $edges, $top, $bottom) || $this->holdsTextAcrossRules($edges, $fragments)) {
            return null;
        }

        $rowBoundaries = $this->findRowRules($rules, $columns, $top - self::RULE_TOLERANCE_IN_PIXELS, $bottom + self::RULE_TOLERANCE_IN_PIXELS);
        $candidate = new ColumnCandidate($firstRow, array_slice(array_column($columns, 'left'), 1), $gridRows);

        return $this->areCellsOfText($candidate, $columns, $rowBoundaries)
            ? new RuledGrid($firstRow, $lastRow, $this->findTopOf($rows[$firstRow]), $this->findBottomOf($rows[$lastRow]), $columns, $rowBoundaries)
            : null;
    }

    /**
     * @param list<Region> $regions
     * @param list<int>    $rowIndexes
     */
    private function holdsARowOfAnAmountTable(array $regions, array $rowIndexes): bool
    {
        return array_any($regions, static fn(Region $region): bool => $region->kind === RegionKind::Table
            && array_any($rowIndexes, static fn(int $row): bool => $row >= $region->firstRow && $row < $region->firstRow + $region->rowCount));
    }

    /**
     * Whether the columns beside the rules are the cells of a table of text. Rules that cross all columns at least twice
     * are evidence enough (a framed table). So are paragraphs of the columns that start on the same rows (texts side by
     * side, as the German and French of an agreement; text that flows from one column into the next starts its
     * paragraphs wherever they fall). In both cases some row of the grid holds text in two columns, and the columns hold
     * no amounts.
     *
     * @param list<array{left: float, right: float}> $columns
     * @param list<float>                            $rowBoundaries
     */
    private function areCellsOfText(ColumnCandidate $candidate, array $columns, array $rowBoundaries): bool
    {
        return count($candidate->rows) >= self::MIN_ROWS_OF_TEXT_BESIDE_RULES
            && $this->holdsARowWithTextInTwoColumns(array_merge(...$candidate->rows), $columns, $rowBoundaries)
            && $this->numericShare->measure($candidate, self::RULE_TOLERANCE_IN_PIXELS) < NumericShare::MIN_SHARE_OF_A_TABLE_OF_AMOUNTS
            && (count($rowBoundaries) >= self::MIN_ROW_RULES || $this->rowAlignment->isAligned($candidate, self::RULE_TOLERANCE_IN_PIXELS));
    }

    private function isCandidate(Region $region): bool
    {
        return $region->kind !== RegionKind::Single && $region->kind !== RegionKind::Table && count($region->columns) > 1;
    }

    /**
     * @param list<Region>                       $regions  of the page
     * @param list<non-empty-list<TextFragment>> $rows     the rows of the page
     * @param list<VectorRegion>                 $graphics of the page
     */
    private function findGrid(Region $region, array $regions, array $rows, MergedRules $rules, array $graphics): ?RuledGrid
    {
        $extent = $this->findExtentOfTheGutterRules($region, $rules);

        if ($extent === null) {
            return null;
        }

        [$top, $bottom] = $extent;
        $rowIndexes = array_keys(array_filter($rows, fn(array $row): bool => $this->isBetween($this->findCentreOf($row), $top, $bottom)));

        $rowRange = $this->findRowsOfTheGrid($region, $regions, $rowIndexes, $rows, fn(array $fragments): array => $this->findColumnEdges($rules, $top, $bottom, $fragments));

        if ($rowRange === null) {
            return null;
        }

        [$firstRow, $lastRow] = $rowRange;
        $gridRows = array_slice($rows, $firstRow, $lastRow - $firstRow + 1);
        $fragments = array_merge(...$gridRows);
        \assert($fragments !== []);
        $edges = $this->findColumnEdges($rules, $top, $bottom, $fragments);
        $columns = $this->buildColumns($edges, $fragments);

        if (count($columns) < 2 || $this->holdsAGraphic($graphics, $edges, $top, $bottom) || ($this->holdsTextAcrossRules($edges, $fragments) && !$this->isDataGrid($columns))) {
            return null;
        }

        $rowBoundaries = $this->findRowRules($rules, $columns, $top - self::RULE_TOLERANCE_IN_PIXELS, $bottom + self::RULE_TOLERANCE_IN_PIXELS);

        if (count($rowBoundaries) < self::MIN_ROW_RULES || !$this->holdsARowWithTextInTwoColumns($fragments, $columns, $rowBoundaries)) {
            return null;
        }

        return new RuledGrid($firstRow, $lastRow, $this->findTopOf($rows[$firstRow]), $this->findBottomOf($rows[$lastRow]), $columns, $rowBoundaries);
    }

    /**
     * The rows within the rules that belong to the grid: those of the region, on to the rows of the candidate regions
     * next to it, and above and below those the rows of one column whose text crosses no rule.
     *
     * @param list<Region>                                                               $regions    of the page
     * @param list<int>                                                                  $rowIndexes the rows within the rules
     * @param list<non-empty-list<TextFragment>>                                         $rows       of the page
     * @param \Closure(non-empty-list<TextFragment>): non-empty-list<float> $findEdges the column edges for this text
     *
     * @return array{int, int}|null the first and the last row
     */
    private function findRowsOfTheGrid(Region $region, array $regions, array $rowIndexes, array $rows, \Closure $findEdges): ?array
    {
        $ownRows = array_values(array_filter($rowIndexes, static fn(int $row): bool => $row >= $region->firstRow && $row < $region->firstRow + $region->rowCount));

        if ($ownRows === []) {
            return null;
        }

        $kinds = [];

        foreach ($regions as $other) {
            for ($row = $other->firstRow; $row < $other->firstRow + $other->rowCount; ++$row) {
                $kinds[$row] = $other->kind;
            }
        }

        $isWithin = array_fill_keys($rowIndexes, true);
        $isCandidateRow = static fn(int $row): bool => isset($isWithin[$row]) && $kinds[$row] !== RegionKind::Single && $kinds[$row] !== RegionKind::Table;
        $firstRow = min($ownRows);
        $lastRow = max($ownRows);

        while ($isCandidateRow($lastRow + 1)) {
            ++$lastRow;
        }

        while ($isCandidateRow($firstRow - 1)) {
            --$firstRow;
        }

        $fragments = array_merge(...array_slice($rows, $firstRow, $lastRow - $firstRow + 1));
        \assert($fragments !== []);
        $edges = $findEdges($fragments);
        $isRowOfACell = fn(int $row): bool => isset($isWithin[$row]) && $kinds[$row] === RegionKind::Single && !$this->holdsTextAcrossRules($edges, $rows[$row]);

        while ($isRowOfACell($lastRow + 1)) {
            ++$lastRow;
        }

        while ($isRowOfACell($firstRow - 1)) {
            --$firstRow;
        }

        return [$firstRow, $lastRow];
    }

    /**
     * @param list<VectorRegion>    $graphics
     * @param non-empty-list<float> $edges    of the columns of the grid, from left to right
     */
    private function holdsAGraphic(array $graphics, array $edges, float $top, float $bottom): bool
    {
        $left = $edges[0];
        $right = $edges[count($edges) - 1];
        $gridArea = ($right - $left) * ($bottom - $top);

        return array_any($graphics, static fn(VectorRegion $graphic): bool => $graphic->area() < self::MIN_SHARE_OF_THE_GRID_COVERED_BY_A_BACKGROUND * $gridArea
            && $graphic->overlapWith($top, $left, $bottom, $right) >= self::MIN_SHARE_OF_A_GRAPHIC_INSIDE_ITS_GRID * $graphic->area());
    }

    /**
     * The height that a vertical rule in every gutter of the region has in common: the rule of each gutter must cover
     * at least 0.6 of the region.
     *
     * @return array{float, float}|null top and bottom
     */
    private function findExtentOfTheGutterRules(Region $region, MergedRules $rules): ?array
    {
        $top = -INF;
        $bottom = INF;

        for ($index = 1; $index < count($region->columns); ++$index) {
            $from = $region->columns[$index - 1]['right'] - self::RULE_TOLERANCE_IN_PIXELS;
            $to = $region->columns[$index]['left'] + self::RULE_TOLERANCE_IN_PIXELS;
            $stretch = $this->findLongestStretchIn($rules, min($from, $to - self::MIN_WIDTH_OF_A_GUTTER_SEARCH_IN_PIXELS), $to, $region);

            if ($stretch === null || MergedRules::measureCover([$stretch], $region->top, $region->bottom) < self::MIN_SHARE_OF_HEIGHT_COVERED_BY_A_RULE * ($region->bottom - $region->top)) {
                return null;
            }

            $top = max($top, $stretch[0]);
            $bottom = min($bottom, $stretch[1]);
        }

        return $top < $bottom ? [$top, $bottom] : null;
    }

    /**
     * @return array{float, float}|null the stretch of a vertical rule between $from and $to that covers most of the region
     */
    private function findLongestStretchIn(MergedRules $rules, float $from, float $to, Region $region): ?array
    {
        $longest = null;
        $mostCovered = 0.0;

        foreach ($rules->verticals as $vertical) {
            if (!$this->isBetween($vertical['position'], $from, $to)) {
                continue;
            }

            foreach ($vertical['stretches'] as $stretch) {
                $covered = MergedRules::measureCover([$stretch], $region->top, $region->bottom);

                if ($covered > $mostCovered) {
                    $longest = $stretch;
                    $mostCovered = $covered;
                }
            }
        }

        return $longest;
    }

    /**
     * The x of the column borders of the grid: every vertical rule that runs along most of it, and the outermost text
     * where the grid has no frame.
     *
     * @param non-empty-list<TextFragment> $fragments
     *
     * @return non-empty-list<float> from left to right
     */
    private function findColumnEdges(MergedRules $rules, float $top, float $bottom, array $fragments): array
    {
        $edges = [];

        foreach ($rules->verticals as $vertical) {
            if (MergedRules::measureCover($vertical['stretches'], $top, $bottom) >= self::MIN_SHARE_OF_HEIGHT_COVERED_BY_A_RULE * ($bottom - $top)) {
                $edges[] = $vertical['position'];
            }
        }

        $textLeft = min(array_map(static fn(TextFragment $fragment): float => $fragment->left, $fragments));
        $textRight = max(array_map(static fn(TextFragment $fragment): float => $fragment->right, $fragments));

        if ($edges === [] || $edges[0] > $textLeft + self::RULE_TOLERANCE_IN_PIXELS) {
            array_unshift($edges, $textLeft);
        }

        if ($edges[count($edges) - 1] < $textRight - self::RULE_TOLERANCE_IN_PIXELS) {
            $edges[] = $textRight;
        }

        return $edges;
    }

    /**
     * The columns between the edges; an empty one stays a column (a cell that is empty in every row), unless it is so
     * narrow that two lines of one border made it. A piece of text belongs to the column that holds its middle; where a
     * column starts is measured on the pieces within it only (one that spans a rule starts in the column left of it).
     *
     * @param non-empty-list<float>        $edges
     * @param non-empty-list<TextFragment> $fragments
     *
     * @return list<array{left: float, right: float}>
     */
    private function buildColumns(array $edges, array $fragments): array
    {
        $leftsOfText = [];

        foreach ($fragments as $fragment) {
            $column = $this->findColumnAt(($fragment->left + $fragment->right) / 2, $edges);

            if ($column !== null && $fragment->left >= $edges[$column] - self::RULE_TOLERANCE_IN_PIXELS) {
                $leftsOfText[$column] = min($leftsOfText[$column] ?? INF, $fragment->left);
            }
        }

        $columns = [];

        for ($column = 0; $column < count($edges) - 1; ++$column) {
            if (!isset($leftsOfText[$column]) && $edges[$column + 1] - $edges[$column] < self::MIN_WIDTH_OF_AN_EMPTY_COLUMN_IN_PIXELS) {
                continue;
            }

            $columns[] = ['left' => $leftsOfText[$column] ?? $edges[$column], 'right' => $edges[$column + 1]];
        }

        return $columns;
    }

    /**
     * @param non-empty-list<float>        $edges
     * @param non-empty-list<TextFragment> $fragments
     *
     * @return bool whether a piece of text spans an edge or lies outside the grid
     */
    private function holdsTextAcrossRules(array $edges, array $fragments): bool
    {
        return array_any($fragments, function (TextFragment $fragment) use ($edges): bool {
            $column = $this->findColumnAt(($fragment->left + $fragment->right) / 2, $edges);

            // pdftohtml counts a space at the end of a fragment into its width; it may reach over a rule.
            $trailingSpace = $fragment->spaceAfter ? self::SHARE_OF_THE_HEIGHT_OF_A_TRAILING_SPACE * $fragment->height : 0.0;

            return $column === null
                || $fragment->left < $edges[$column] - self::RULE_TOLERANCE_IN_PIXELS
                || $fragment->right - $trailingSpace > $edges[$column + 1] + self::RULE_TOLERANCE_IN_PIXELS;
        });
    }

    /**
     * @param list<array{left: float, right: float}> $columns
     */
    private function isDataGrid(array $columns): bool
    {
        for ($index = 1; $index < count($columns); ++$index) {
            if ($columns[$index]['left'] - $columns[$index - 1]['left'] < TextCellMeasures::MIN_DISTANCE_BETWEEN_COLUMNS_IN_PIXELS) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param non-empty-list<float> $edges
     */
    private function findColumnAt(float $x, array $edges): ?int
    {
        for ($column = 0; $column < count($edges) - 1; ++$column) {
            if ($this->isBetween($x, $edges[$column], $edges[$column + 1])) {
                return $column;
            }
        }

        return null;
    }

    /**
     * The heights between $top and $bottom of the horizontal rules that cross every column.
     *
     * @param list<array{left: float, right: float}> $columns
     *
     * @return list<float>
     */
    private function findRowRules(MergedRules $rules, array $columns, float $top, float $bottom): array
    {
        $heights = [];

        foreach ($rules->horizontals as $horizontal) {
            if (!$this->isBetween($horizontal['position'], $top, $bottom)) {
                continue;
            }

            $crossesAll = array_all($columns, static fn(array $column): bool => MergedRules::measureCover($horizontal['stretches'], $column['left'], $column['right'])
                >= self::MIN_SHARE_OF_A_COLUMN_CROSSED_BY_A_ROW_RULE * ($column['right'] - $column['left']));

            if ($crossesAll) {
                $heights[] = $horizontal['position'];
            }
        }

        return $heights;
    }

    /**
     * @param non-empty-list<TextFragment>           $fragments
     * @param list<array{left: float, right: float}> $columns
     * @param list<float>                            $rowBoundaries
     */
    private function holdsARowWithTextInTwoColumns(array $fragments, array $columns, array $rowBoundaries): bool
    {
        $columnsOfRows = [];

        foreach ($fragments as $fragment) {
            $row = count(array_filter($rowBoundaries, static fn(float $height): bool => $height < $fragment->centerHeight()));
            $column = count(array_filter($columns, static fn(array $column): bool => $column['right'] < ($fragment->left + $fragment->right) / 2));
            $columnsOfRows[$row][$column] = true;
        }

        return array_any($columnsOfRows, static fn(array $filled): bool => count($filled) > 1);
    }

    /**
     * The regions with the rows of the grids taken out of them, and one region of text cells for every grid.
     *
     * @param list<Region>                       $regions
     * @param list<RuledGrid>                    $grids
     * @param list<non-empty-list<TextFragment>> $rows
     *
     * @return list<Region>
     */
    private function insertGrids(array $regions, array $grids, array $rows, bool $isContinuation = false): array
    {
        if ($grids === []) {
            return $regions;
        }

        $refined = array_map(static fn(RuledGrid $grid): Region => new Region(
            $grid->top,
            $grid->bottom,
            $grid->columns,
            RegionKind::TextCells,
            $grid->firstRow,
            $grid->lastRow - $grid->firstRow + 1,
            rowBoundaries: $grid->rowBoundaries,
            isRuledGrid: true,
            continuesGridAbove: $isContinuation,
            isOnlyContinuation: $isContinuation,
        ), $grids);

        foreach ($regions as $region) {
            array_push($refined, ...$this->cutOutGrids($region, $grids, $rows));
        }

        usort($refined, static fn(Region $a, Region $b): int => $a->firstRow <=> $b->firstRow);

        return $refined;
    }

    /**
     * @param list<RuledGrid>                    $grids
     * @param list<non-empty-list<TextFragment>> $rows
     *
     * @return list<Region> the stretches of rows of the region that no grid covers
     */
    private function cutOutGrids(Region $region, array $grids, array $rows): array
    {
        $pieces = [];
        $start = null;
        $end = $region->firstRow + $region->rowCount;

        for ($row = $region->firstRow; $row <= $end; ++$row) {
            $isFree = $row < $end && !array_any($grids, static fn(RuledGrid $grid): bool => $row >= $grid->firstRow && $row <= $grid->lastRow);

            if ($isFree) {
                $start ??= $row;
            } elseif ($start !== null) {
                $pieces[] = $start === $region->firstRow && $row === $end ? $region : new Region(
                    $this->findTopOf($rows[$start]),
                    $this->findBottomOf($rows[$row - 1]),
                    $region->columns,
                    $region->kind,
                    $start,
                    $row - $start,
                );
                $start = null;
            }
        }

        return $pieces;
    }

    private function withRowRules(Region $region, MergedRules $rules): Region
    {
        if ($region->kind !== RegionKind::TextCells || $region->isRuledGrid || $region->columns === []) {
            return $region;
        }

        $heights = $this->findRowRules($rules, $region->columns, $region->top - self::ROW_RULE_MARGIN_IN_PIXELS, $region->bottom + self::ROW_RULE_MARGIN_IN_PIXELS);

        return $heights === [] ? $region : new Region($region->top, $region->bottom, $region->columns, $region->kind, $region->firstRow, $region->rowCount, $region->half, $region->spreadGutterX, $heights);
    }

    /**
     * @param non-empty-list<TextFragment> $row
     */
    private function findCentreOf(array $row): float
    {
        return ($this->findTopOf($row) + $this->findBottomOf($row)) / 2;
    }

    /**
     * @param non-empty-list<TextFragment> $row
     */
    private function findTopOf(array $row): float
    {
        return min(array_map(static fn(TextFragment $fragment): float => $fragment->top, $row));
    }

    /**
     * @param non-empty-list<TextFragment> $row
     */
    private function findBottomOf(array $row): float
    {
        return max(array_map(static fn(TextFragment $fragment): float => $fragment->top + $fragment->height, $row));
    }

    private function isBetween(float $value, float $from, float $to): bool
    {
        return $value >= $from && $value <= $to;
    }
}
