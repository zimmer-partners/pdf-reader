<?php

declare(strict_types=1);

namespace PdfReader\Structure;

use PdfReader\Document\TableRow;
use PdfReader\Document\TextBlock;
use PdfReader\Layout\DrawnGrid;
use PdfReader\Layout\LayoutLine;
use PdfReader\Layout\LayoutRun;

/**
 * The lines of one page while DrawnGridTableDetector makes tables of its grids: each table takes its pieces out of them,
 * and what is left of a line is there for the grid beside it.
 *
 * A table stands at the place of the first line with text in one of its cells. Only one that stands beside another one, at
 * its right, does not come before it: the first line of the right one is often a little higher.
 *
 * The numbers of notes that stand in the margin beside the rows (LayoutRun::$isMarginReference) go into the table, as in
 * those of the other stages (ReferenceColumn). Where it is not certain that a number belongs to a row of the grid, it stays
 * text (findReferencesBeside()).
 *
 * @internal Helper of DrawnGridTableDetector, not part of the public API.
 */
final class DrawnGridPage
{
    /** @var array<int, FlowItem|null> by position: what the tables left of the line, null for nothing */
    private array $rests;

    /** @var array<int, true> the positions of the lines that the tables took text of */
    private array $changedPositions = [];

    /** @var list<array{grid: DrawnGrid, rows: non-empty-list<TableRow>, lines: non-empty-array<int, LayoutLine>, rest: list<FlowItem>}> the lines by position, those of the next page */
    private array $tables = [];

    /**
     * @param array<int, FlowItem> $items the lines of the page by their position in the draft
     * @param list<DrawnGrid>      $grids all grids of the page, also those that become no table
     */
    public function __construct(private readonly array $items, private readonly array $grids)
    {
        $this->rests = $items;
    }

    /**
     * Makes a table of the grid; none when the grids before have taken the text of its cells.
     *
     * @param list<FlowItem> $rest the lines of the last row that stand on the next page (takeFirstRowOf())
     */
    public function readTableOf(DrawnGrid $grid, array $rest = []): void
    {
        $text = new DrawnGridText($grid);
        $lines = [];
        $references = [];

        foreach ($this->rests as $position => $item) {
            if ($item?->line === null) {
                continue;
            }

            $parted = $text->partByCell($item->line);

            if ($parted['cells'] !== []) {
                $lines[$position] = $item->line;
                $references[$position] = $this->findReferencesBeside($grid, $item->line, $parted);
                $runsLeft = array_values(array_filter($parted['outside'], static fn(LayoutRun $run): bool => !in_array($run, $references[$position], true)));
                $this->rests[$position] = $runsLeft === [] ? null : $item->asRestOfATableLine(RestOfALine::of($item->line, $runsLeft));
                $this->changedPositions[$position] = true;
            }
        }

        if ($lines === []) {
            return;
        }

        $linesBelow = self::moveBelow($lines, $rest);
        $wholeGrid = $linesBelow === [] ? $grid : $grid->withBottomAt(self::findBottomOf($linesBelow));
        $rows = DrawnGridRows::of($wholeGrid, [...array_values($lines), ...$linesBelow], array_values($references));

        if ($rows !== null) {
            $this->tables[] = ['grid' => $grid, 'rows' => $rows, 'lines' => $lines, 'rest' => $rest];
        }
    }

    /**
     * Takes the lines of the first row out of the page: they are the rest of a row on the page before.
     *
     * @return list<FlowItem> what stands in the cells of the row
     */
    public function takeFirstRowOf(DrawnGrid $grid): array
    {
        $text = new DrawnGridText($grid);
        $taken = [];

        foreach ($this->rests as $position => $item) {
            if ($item?->line === null) {
                continue;
            }

            $parted = $text->partByCell($item->line);
            $runs = array_merge(...array_values(array_filter($parted['cells'], static fn(int $cell): bool => $grid->cells[$cell]->firstRow === 0, ARRAY_FILTER_USE_KEY)));
            $rest = array_values(array_filter($item->line->runs, static fn(LayoutRun $run): bool => !in_array($run, $runs, true)));

            if ($runs !== []) {
                $taken[] = $item->withRewrittenLine(RestOfALine::of($item->line, $runs));
                $this->rests[$position] = $rest === [] ? null : $item->asRestOfATableLine(RestOfALine::of($item->line, $rest));
                $this->changedPositions[$position] = true;
            }
        }

        return $taken;
    }

    /**
     * The lines of the next page as if they stood directly below the lines of this one.
     *
     * @param non-empty-array<int, LayoutLine> $lines
     * @param list<FlowItem>                   $rest
     *
     * @return list<LayoutLine>
     */
    private static function moveBelow(array $lines, array $rest): array
    {
        $linesBelow = array_values(array_filter(array_map(static fn(FlowItem $item): ?LayoutLine => $item->line, $rest)));

        if ($linesBelow === []) {
            return [];
        }

        $distance = self::findBottomOf($lines) - min(array_column($linesBelow, 'top'));

        return array_map(static fn(LayoutLine $line): LayoutLine => new LayoutLine($line->text, $line->fontSize, $line->bold, $line->top + $distance, $line->left, $line->right, $line->height, $line->runs), $linesBelow);
    }

    /**
     * @param non-empty-array<int, LayoutLine> $lines
     */
    private static function findBottomOf(array $lines): float
    {
        return max(array_map(static fn(LayoutLine $line): float => $line->top + $line->height, $lines));
    }

    /**
     * The numbers of notes at the right of the grid that belong to the row of the line: the layout reader has marked them,
     * nothing else stands at the right of the grid on the line, no other grid reaches further to the right at its height,
     * and the line has text in a cell of one row alone.
     *
     * @param array{cells: array<int, non-empty-list<LayoutRun>>, outside: list<LayoutRun>} $parted the line by cells
     *
     * @return list<LayoutRun>
     */
    private function findReferencesBeside(DrawnGrid $grid, LayoutLine $line, array $parted): array
    {
        $runsAtTheRight = array_values(array_filter($parted['outside'], static fn(LayoutRun $run): bool => $run->right > $grid->right()));
        $middle = $line->top + $line->height / 2;
        $reachesFurther = static fn(DrawnGrid $other): bool => $other->right() > $grid->right() && $other->top() <= $middle && $other->bottom() >= $middle;
        $isInOneRow = array_any(array_keys($parted['cells']), static fn(int $position): bool => $grid->cells[$position]->rowCount === 1);
        $areReferences = array_all($runsAtTheRight, static fn(LayoutRun $run): bool => $run->isMarginReference);

        return $areReferences && $isInOneRow && !array_any($this->grids, $reachesFurther) ? $runsAtTheRight : [];
    }

    /**
     * @return array<int, list<FlowItem>> by the positions of the lines that changed: the tables that begin there and what is
     *                                    left of the line
     */
    public function changedItems(): array
    {
        $changedItems = [];

        foreach (array_keys($this->changedPositions) as $position) {
            $rest = $this->rests[$position];
            $changedItems[$position] = $rest === null ? [] : [$rest];
        }

        foreach ($this->collectTablesByPlace() as $place => $tables) {
            $changedItems[$place] = [...$tables, ...$changedItems[$place] ?? []];
        }

        return $changedItems;
    }

    /**
     * @return array<int, non-empty-list<FlowItem>> by position, those of one position from left to right
     */
    private function collectTablesByPlace(): array
    {
        $tables = $this->tables;
        usort($tables, static fn(array $a, array $b): int => $a['grid']->left() <=> $b['grid']->left());
        $placesOfTables = [];
        $tablesByPlace = [];
        $linesLeft = $this->items;

        foreach ($tables as $index => ['grid' => $grid, 'rows' => $rows, 'lines' => $lines, 'rest' => $rest]) {
            $neighbour = self::findLeftNeighbour(array_slice($tables, 0, $index), $lines);
            $place = max(array_key_first($lines), $neighbour === null ? 0 : $placesOfTables[$neighbour]);
            $placesOfTables[$index] = $place;

            $item = $this->items[$place];
            $box = new FlowBounds($grid->top(), $grid->left(), $grid->bottom(), $grid->right());
            $tablesByPlace[$place][] = FlowItem::ofBlock(TextBlock::table($rows), $item->pageIndex, $item->pageHeight, $box, $item->printedPage)
                ->withLinesOfTheBlock([...array_values(array_intersect_key($linesLeft, $lines)), ...$rest]);
            $linesLeft = array_diff_key($linesLeft, $lines);
        }

        return $tablesByPlace;
    }

    /**
     * @param list<array{grid: DrawnGrid, rows: non-empty-list<TableRow>, lines: non-empty-array<int, LayoutLine>, rest: list<FlowItem>}> $tablesAtTheLeft
     * @param non-empty-array<int, LayoutLine>                                                                      $lines
     *
     * @return int|null the index of the nearest table with a line at the height of one of these, null for none
     */
    private static function findLeftNeighbour(array $tablesAtTheLeft, array $lines): ?int
    {
        $neighbour = null;

        foreach ($tablesAtTheLeft as $index => $table) {
            $isNearest = $neighbour === null || $table['grid']->right() > $tablesAtTheLeft[$neighbour]['grid']->right();

            if ($isNearest && self::haveLinesAtOneHeight($table['lines'], $lines)) {
                $neighbour = $index;
            }
        }

        return $neighbour;
    }

    /**
     * Whether the middle of a line lies within the height of one of the others. The frames say less: those of tables that
     * stand one under the other may share a few pixels.
     *
     * @param array<int, LayoutLine> $lines
     * @param array<int, LayoutLine> $others
     */
    private static function haveLinesAtOneHeight(array $lines, array $others): bool
    {
        return array_any($lines, static fn(LayoutLine $line): bool => array_any(
            $others,
            static fn(LayoutLine $other): bool => $other->top < $line->top + $line->height / 2 && $other->top + $other->height > $line->top + $line->height / 2,
        ));
    }
}
