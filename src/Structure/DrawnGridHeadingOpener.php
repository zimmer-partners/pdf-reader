<?php

declare(strict_types=1);

namespace PdfReader\Structure;

use PdfReader\Layout\DrawnGrid;

/**
 * Gives the table stages the lines of the headings that stand in the cells of drawn grids: the title of a column is often
 * set like a heading, and a stage that sees a heading there reads a table without its header row. Only the headings in a
 * grid that will be a table unless a stage before reads it (DrawnGridRule::refusalBeforeTheTables()) are opened; whether it
 * becomes one is known only after the table stages. DrawnGridHeadingRestorer then makes the lines that went into no table
 * the heading again that they were.
 *
 * @internal Helper of the structure stages, not part of the public API.
 */
final class DrawnGridHeadingOpener implements OrderedStage
{
    /**
     * Until the table stages a line in a cell is what it would be without the grid: it counts for the style of the headings,
     * the table of contents links to it, and a quote ends at it.
     */
    public function runsAfter(): array
    {
        return [HeadingDetector::class, TableOfContentsDetector::class, FootnoteExtractor::class, QuoteDetector::class];
    }

    public function runsBefore(): array
    {
        return [AmountGridTableDetector::class, TextCellTableDetector::class, GroupedAmountListDetector::class, TableDetector::class];
    }

    public function apply(StructureDraft $draft): StructureDraft
    {
        $openedItems = $this->openHeadingsOnPagesOf($draft->drawnGrids, $draft->items);

        if ($openedItems === []) {
            return $draft;
        }

        // The rule asks for the text in the cells, so it needs the lines of all headings.
        $draftWithAllLines = $draft->withItems(array_merge(...self::replaceItems($draft->items, $openedItems)));
        $rule = new DrawnGridRule();
        $textByPage = [];

        foreach (UprightDrawnGrids::of($draftWithAllLines) as $grid) {
            if ($rule->refusalBeforeTheTables($grid, $draftWithAllLines) === null) {
                $textByPage[$grid->pageIndex][] = new DrawnGridText($grid);
            }
        }

        $isInACell = static fn(FlowItem $lineOfAHeading): bool => $lineOfAHeading->line !== null
            && array_any($textByPage[$lineOfAHeading->pageIndex] ?? [], static fn(DrawnGridText $text): bool => $text->partByCell($lineOfAHeading->line)['cells'] !== []);
        $openedInCells = array_filter($openedItems, static fn(array $lines): bool => array_any($lines, $isInACell));

        if ($openedInCells === []) {
            return $draft;
        }

        return $draft->withItems(array_merge(...self::replaceItems($draft->items, $openedInCells)))
            ->withOpenedHeadings(array_values(array_intersect_key($draft->items, $openedInCells)));
    }

    /**
     * @param list<DrawnGrid> $grids
     * @param list<FlowItem>  $items
     *
     * @return array<int, non-empty-list<FlowItem>> the lines of each heading by the position of the heading
     */
    private function openHeadingsOnPagesOf(array $grids, array $items): array
    {
        $isPageWithAGrid = array_fill_keys(array_column($grids, 'pageIndex'), true);
        $openedItems = [];

        foreach ($items as $position => $item) {
            if ($item->linesOfTheBlock !== [] && isset($isPageWithAGrid[$item->pageIndex])) {
                $openedItems[$position] = array_map(static fn(FlowItem $line): FlowItem => $line->asLineOfTheHeading($item), $item->linesOfTheBlock);
            }
        }

        return $openedItems;
    }

    /**
     * @param list<FlowItem>                       $items
     * @param array<int, non-empty-list<FlowItem>> $openedItems by position
     *
     * @return list<non-empty-list<FlowItem>>
     */
    private static function replaceItems(array $items, array $openedItems): array
    {
        return array_map(static fn(FlowItem $item, int $position): array => $openedItems[$position] ?? [$item], $items, array_keys($items));
    }
}
