<?php

declare(strict_types=1);

namespace PdfReader\Structure;

use PdfReader\Document\TableRow;
use PdfReader\Document\TextBlock;
use PdfReader\Layout\DrawnGrid;
use PdfReader\Layout\LayoutRun;

/**
 * The lines of one page while DrawnGridTableDetector makes tables of its grids: each table takes its pieces out of them,
 * and what is left of a line is there for the grid beside it.
 *
 * A table stands at the place of the first line with text in one of its cells. Of two grids that stand beside each other
 * the left one comes first, also when the first text of the right one stands higher. The grids are read from top to bottom.
 *
 * @internal Helper of DrawnGridTableDetector, not part of the public API.
 */
final class DrawnGridPage
{
    /** @var array<int, FlowItem|null> by position: what the tables left of the line, null for nothing */
    private array $rests;

    /** @var array<int, non-empty-list<LayoutRun>> by position: the pieces of the line that the tables took */
    private array $takenRuns = [];

    /** @var list<array{grid: DrawnGrid, rows: non-empty-list<TableRow>, position: int}> in reading order */
    private array $tables = [];

    /**
     * @param array<int, FlowItem> $items the lines of the page by their position in the draft
     */
    public function __construct(private readonly array $items)
    {
        $this->rests = $items;
    }

    /**
     * Makes a table of the grid; none when the grids before have taken the text of its cells.
     */
    public function readTableOf(DrawnGrid $grid): void
    {
        $text = new DrawnGridText($grid);
        $lines = [];

        foreach ($this->rests as $position => $item) {
            if ($item?->line === null) {
                continue;
            }

            $parted = $text->partByCell($item->line);

            if ($parted['cells'] !== []) {
                $lines[$position] = $item->line;
                $this->rests[$position] = $parted['outside'] === [] ? null : $item->asRestOfATableLine(RestOfALine::of($item->line, $parted['outside']));
                $this->takenRuns[$position] = [...$this->takenRuns[$position] ?? [], ...array_merge(...$parted['cells'])];
            }
        }

        $rows = DrawnGridRows::of($grid, array_values($lines));

        if ($rows !== null) {
            $this->insertInReadingOrder($grid, $rows, (int) array_key_first($lines));
        }
    }

    /**
     * @return array<int, list<FlowItem>> by the positions of the lines that changed: the tables that begin there and what is
     *                                    left of the line
     */
    public function changedItems(): array
    {
        $changedItems = [];

        foreach (array_keys($this->takenRuns) as $position) {
            $rest = $this->rests[$position];
            $changedItems[$position] = $rest === null ? [] : [$rest];
        }

        foreach ($this->collectTablesByPlace() as $place => $tables) {
            $changedItems[$place] = [...$tables, ...$changedItems[$place] ?? []];
        }

        return $changedItems;
    }

    /**
     * @return list<FlowItem> every line that a table took text of, once and with that text alone, in flow order
     */
    public function takenLines(): array
    {
        ksort($this->takenRuns);
        $takenLines = [];

        foreach ($this->takenRuns as $position => $runs) {
            $item = $this->items[$position];
            usort($runs, static fn(LayoutRun $a, LayoutRun $b): int => $a->left <=> $b->left);
            $takenLines[] = $item->line === null ? $item : $item->withRewrittenLine(RestOfALine::of($item->line, $runs));
        }

        return $takenLines;
    }

    /**
     * @param non-empty-list<TableRow> $rows
     * @param int                      $position of the first line with text in a cell
     */
    private function insertInReadingOrder(DrawnGrid $grid, array $rows, int $position): void
    {
        $isBesideAndRight = static fn(array $table): bool => $table['grid']->left() >= $grid->right() && $table['grid']->bottom() > $grid->top();
        $place = array_find_key($this->tables, $isBesideAndRight) ?? count($this->tables);
        array_splice($this->tables, $place, 0, [['grid' => $grid, 'rows' => $rows, 'position' => $position]]);
    }

    /**
     * @return array<int, non-empty-list<FlowItem>> by position; a table that another one goes before stands no higher than it
     */
    private function collectTablesByPlace(): array
    {
        $place = 0;
        $tablesByPlace = [];

        foreach ($this->tables as ['grid' => $grid, 'rows' => $rows, 'position' => $position]) {
            $place = max($place, $position);
            $item = $this->items[$place];
            $box = new FlowBounds($grid->top(), $grid->left(), $grid->bottom(), $grid->right());
            $tablesByPlace[$place][] = FlowItem::ofBlock(TextBlock::table($rows), $item->pageIndex, $item->pageHeight, $box, $item->printedPage);
        }

        return $tablesByPlace;
    }
}
