<?php

declare(strict_types=1);

namespace PdfReader\Structure;

use PdfReader\Layout\DrawnGrid;

/**
 * The headings of a draft that stand in the cells of a drawn grid that is a table by what the draft holds
 * (DrawnGridRule::refusal()): the title of a column is often set like a heading. They can be opened: their lines stand in
 * the flow again, for the stages that read tables. DrawnGridHeadingRestorer makes the lines that went into no table the
 * heading again that they were.
 *
 * @internal Helper of DrawnGridHeaderRowOpener and DrawnGridHeadingOpener, not part of the public API.
 */
final readonly class HeadingsInDrawnGrids implements \Countable
{
    /**
     * @param array<int, non-empty-list<FlowItem>> $linesByPosition the lines of each heading by its position in the draft
     */
    private function __construct(private StructureDraft $draft, private array $linesByPosition) {}

    public static function of(StructureDraft $draft): self
    {
        $openedItems = self::openHeadingsOnPagesOf($draft->drawnGrids, $draft->items);

        if ($openedItems === []) {
            return new self($draft, []);
        }

        // The rule asks for the text in the cells, so it needs the lines of all headings.
        $draftWithAllLines = new self($draft, $openedItems)->open();
        $rule = new DrawnGridRule();
        $positions = [];

        foreach (UprightDrawnGrids::of($draftWithAllLines) as $grid) {
            $positionsInTheGrid = self::findHeadingsIn($grid, $openedItems);

            // The rule reads the whole page for each grid, and few grids of a long document hold a heading.
            if ($positionsInTheGrid !== [] && $rule->refusal($grid, $draftWithAllLines) === null) {
                $positions += $positionsInTheGrid;
            }
        }

        return new self($draft, array_intersect_key($openedItems, $positions));
    }

    public function count(): int
    {
        return count($this->linesByPosition);
    }

    /**
     * @param array<int, true> $pageIndexes the pages as keys
     */
    public function withoutThoseOnPages(array $pageIndexes): self
    {
        return new self($this->draft, array_filter(
            $this->linesByPosition,
            fn(int $position): bool => !isset($pageIndexes[$this->draft->items[$position]->pageIndex]),
            ARRAY_FILTER_USE_KEY,
        ));
    }

    /**
     * The draft with the lines of these headings in their place; the very same draft when there are none.
     */
    public function open(): StructureDraft
    {
        if ($this->linesByPosition === []) {
            return $this->draft;
        }

        $items = array_map(
            fn(FlowItem $item, int $position): array => $this->linesByPosition[$position] ?? [$item],
            $this->draft->items,
            array_keys($this->draft->items),
        );

        return $this->draft->withItems(array_merge(...$items))
            ->withOpenedHeadings([...$this->draft->openedHeadings, ...array_values(array_intersect_key($this->draft->items, $this->linesByPosition))]);
    }

    /**
     * @param array<int, non-empty-list<FlowItem>> $linesByPosition the lines of each heading by its position in the draft
     *
     * @return array<int, true> the positions, as keys, of the headings with a line in a cell of the grid
     */
    private static function findHeadingsIn(DrawnGrid $grid, array $linesByPosition): array
    {
        $text = new DrawnGridText($grid);
        $isInACell = static fn(FlowItem $item): bool => $item->line !== null && $item->pageIndex === $grid->pageIndex && $text->partByCell($item->line)['cells'] !== [];

        return array_map(static fn(): bool => true, array_filter($linesByPosition, static fn(array $lines): bool => array_any($lines, $isInACell)));
    }

    /**
     * @param list<DrawnGrid> $grids
     * @param list<FlowItem>  $items
     *
     * @return array<int, non-empty-list<FlowItem>> the lines of each heading by the position of the heading
     */
    private static function openHeadingsOnPagesOf(array $grids, array $items): array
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
}
