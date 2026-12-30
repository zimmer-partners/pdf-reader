<?php

declare(strict_types=1);

namespace PdfReader\Structure;

use PdfReader\Document\TableRow;
use PdfReader\Document\TextBlock;
use PdfReader\Layout\DrawnGrid;
use PdfReader\Layout\LayoutLine;

/**
 * Makes a table of every drawn grid with text that no table stage before has read (DrawnGridRule), with the rows and
 * columns that its lines and tints show (DrawnGridRows): one table per grid, so never over a page break. The table takes
 * the place of the first line with text in a cell (DrawnGridPage). Text beside or between the cells stays a line, also when
 * it is a piece of a line that goes on in a cell; only the numbers of notes in the margin beside the rows become a last
 * column, as in the tables of the other stages. A grid inside a cell of a table is the text of that cell.
 *
 * What the tables took of the lines is kept in the draft like the lines of the tables of text cells: it still tells how the
 * page is set (ParagraphStarts::ofDraft()).
 *
 * Runs after every other stage that makes tables, because a table of theirs goes before, and before VectorFigureStage, for
 * which the lines and tints of the grid are the decoration of its table. The table has the box of the grid
 * (FlowItem::bounds()).
 *
 * @internal Helper of the structure stages, not part of the public API.
 */
final class DrawnGridTableDetector implements OrderedStage
{
    public function __construct(private readonly AmountText $amountText) {}

    public function runsAfter(): array
    {
        return [ExplainingListDetector::class];
    }

    public function runsBefore(): array
    {
        return [VectorFigureStage::class];
    }

    public function apply(StructureDraft $draft): StructureDraft
    {
        $grids = UprightDrawnGrids::of($draft);

        if ($grids === []) {
            return $draft;
        }

        $draft = GraphicRegionFilter::judgeRegionsUnlessAlreadyJudged($draft, $this->amountText);
        $pages = $this->readTables($grids, $draft);

        if ($pages === []) {
            return $draft;
        }

        $changedItems = array_replace(...array_map(static fn(DrawnGridPage $page): array => $page->changedItems(), $pages));
        $takenLines = array_merge(...array_map(static fn(DrawnGridPage $page): array => $page->takenLines(), $pages));

        return $draft
            ->withItems(array_merge(...array_replace(array_map(static fn(FlowItem $item): array => [$item], $draft->items), $changedItems)))
            ->withLinesOfTextCellTables([...$draft->linesOfTextCellTables, ...$takenLines]);
    }

    /**
     * @param list<DrawnGrid> $grids
     *
     * @return list<DrawnGridPage> the pages with a grid that becomes a table
     */
    private function readTables(array $grids, StructureDraft $draft): array
    {
        // A page that was set sideways has its grids in the order of the sheet.
        usort($grids, static fn(DrawnGrid $a, DrawnGrid $b): int => [$a->pageIndex, $a->top(), $a->left()] <=> [$b->pageIndex, $b->top(), $b->left()]);
        $rule = new DrawnGridRule();
        $positionsByPage = RegionLines::collectPositionsByPage($draft->items);
        $pages = [];

        foreach ($grids as $grid) {
            if ($rule->refusal($grid, $draft) === null) {
                $pages[$grid->pageIndex] ??= new DrawnGridPage(
                    array_intersect_key($draft->items, array_flip($positionsByPage[$grid->pageIndex] ?? [])),
                    array_values(array_filter($grids, static fn(DrawnGrid $other): bool => $other->pageIndex === $grid->pageIndex)),
                );
                $pages[$grid->pageIndex]->readTableOf($grid);
            }
        }

        return array_values($pages);
    }
}
