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
 * @internal Helper of DrawnGridTableDetector, not part of the public API.
 */
final class DrawnGridPage
{
    /** @var array<int, FlowItem|null> by position: what the tables left of the line, null for nothing */
    private array $rests;

    /** @var array<int, non-empty-list<LayoutRun>> by position: the pieces of the line that the tables took */
    private array $takenRuns = [];

    /** @var list<array{grid: DrawnGrid, rows: non-empty-list<TableRow>, lines: non-empty-array<int, LayoutLine>}> the lines by position */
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

        if ($rows !== null && $lines !== []) {
            $this->tables[] = ['grid' => $grid, 'rows' => $rows, 'lines' => $lines];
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
     * @return array<int, non-empty-list<FlowItem>> by position, those of one position from left to right
     */
    private function collectTablesByPlace(): array
    {
        $tables = $this->tables;
        usort($tables, static fn(array $a, array $b): int => $a['grid']->left() <=> $b['grid']->left());
        $placesOfTables = [];
        $tablesByPlace = [];

        foreach ($tables as $index => ['grid' => $grid, 'rows' => $rows, 'lines' => $lines]) {
            $neighbour = self::findLeftNeighbour(array_slice($tables, 0, $index), $lines);
            $place = max(array_key_first($lines), $neighbour === null ? 0 : $placesOfTables[$neighbour]);
            $placesOfTables[$index] = $place;

            $item = $this->items[$place];
            $box = new FlowBounds($grid->top(), $grid->left(), $grid->bottom(), $grid->right());
            $tablesByPlace[$place][] = FlowItem::ofBlock(TextBlock::table($rows), $item->pageIndex, $item->pageHeight, $box, $item->printedPage);
        }

        return $tablesByPlace;
    }

    /**
     * @param list<array{grid: DrawnGrid, rows: non-empty-list<TableRow>, lines: non-empty-array<int, LayoutLine>}> $tablesAtTheLeft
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
