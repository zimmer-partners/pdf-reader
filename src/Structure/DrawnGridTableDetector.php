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
 * the place of the first line with text in a cell. Text beside or between the cells stays a line, also when it is a piece
 * of a line that goes on in a cell. A grid inside a cell of another one finds its lines taken and is the text of that cell.
 *
 * The lines of the tables are kept in the draft like those of the tables of text cells: they still tell how their page is
 * set (ParagraphStarts::ofDraft()).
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
        $positionsByPage = RegionLines::collectPositionsByPage($draft->items);
        $itemsByPosition = array_map(static fn(FlowItem $item): array => [$item], $draft->items);
        $rule = new DrawnGridRule();
        $takenLines = [];

        foreach ($grids as $grid) {
            if ($rule->refusal($grid, $draft) !== null) {
                continue;
            }

            $itemsOfThePage = array_intersect_key($itemsByPosition, array_flip($positionsByPage[$grid->pageIndex] ?? []));
            $changedItems = $this->replaceLinesByTable($grid, $itemsOfThePage);
            $itemsByPosition = array_replace($itemsByPosition, $changedItems);
            $takenLines += array_intersect_key($draft->items, $changedItems);
        }

        return $takenLines === [] ? $draft : $draft
            ->withItems(array_merge(...$itemsByPosition))
            ->withLinesOfTextCellTables([...$draft->linesOfTextCellTables, ...array_values($takenLines)]);
    }

    /**
     * @param array<int, list<FlowItem>> $itemsByPosition what stands on the page of the grid at the place of each line: the
     *                                                    line, or the tables and the rest that grids beside this one left
     *
     * @return array<int, list<FlowItem>> the same for the lines with text in a cell: the table at the first of them, and
     *                                    what is left of each line outside the cells
     */
    private function replaceLinesByTable(DrawnGrid $grid, array $itemsByPosition): array
    {
        $text = new DrawnGridText($grid);
        $lines = [];
        $changedItems = [];

        foreach ($itemsByPosition as $position => $items) {
            $item = array_pop($items);
            $parted = $item?->line === null ? null : $text->partByCell($item->line);

            if ($item?->line === null || $parted === null || $parted['cells'] === []) {
                continue;
            }

            $lines[] = $item->line;
            $changedItems[$position] = $parted['outside'] === [] ? $items : [...$items, $item->withRewrittenLine(RestOfALine::of($item->line, $parted['outside']))];
        }

        $first = array_key_first($changedItems);
        $rows = DrawnGridRows::of($grid, $lines);

        if ($first === null || $rows === null) {
            return [];
        }

        $itemsBefore = array_slice($itemsByPosition[$first], 0, -1);
        $changedItems[$first] = [...$itemsBefore, $this->tableAt($itemsByPosition[$first][0], $grid, $rows), ...array_slice($changedItems[$first], count($itemsBefore))];

        return $changedItems;
    }

    /**
     * @param FlowItem                 $item what stood at the place of the table
     * @param non-empty-list<TableRow> $rows
     */
    private function tableAt(FlowItem $item, DrawnGrid $grid, array $rows): FlowItem
    {
        return FlowItem::ofBlock(TextBlock::table($rows), $item->pageIndex, $item->pageHeight, $this->boundsOf($grid), $item->printedPage);
    }

    private function boundsOf(DrawnGrid $grid): FlowBounds
    {
        return new FlowBounds($grid->top(), $grid->left(), $grid->bottom(), $grid->right());
    }
}
