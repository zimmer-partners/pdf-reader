<?php

declare(strict_types=1);

namespace PdfReader\Structure;

use PdfReader\Document\BlockKind;
use PdfReader\Layout\VectorRegion;
use PdfReader\Document\TextBlock;

/**
 * Puts a hint at the figures and the text-less graphics of a page into the text: one FigureHint block per page with
 * figures (FigureFilter) and one GraphicHint block per page with graphics that VectorFigureStage left without labels
 * (the graphic comes first), after
 * the last block that starts on that page, so a paragraph that goes on from the page before is never split; when that
 * block is a list item, after the whole list, so a list that goes on on the next page is not split either. A page
 * without a block of its own gets its hint after the last block of the pages before, a figure before the first block
 * comes first. The footnotes at the end of the flow do not count. Runs after ParagraphBuilder, when every line has
 * become a block.
 *
 * A graphic that a picture touches has no graphic hint: FigureFilter counts it together with its picture in the figure hint
 * of the page. Where it had labels, VectorFigureStage has left a placeholder for the stages between the two
 * (FlowItem::$isPartOfAFigure). It is taken out first, so the places of the hints are found as if it had never been there.
 */
final class FigureHintInserter implements OrderedStage
{
    public function __construct(private readonly FigureFilter $figureFilter) {}

    /**
     * Needs the finished blocks and the graphics without text that VectorFigureStage hands on.
     */
    public function runsAfter(): array
    {
        return [ParagraphBuilder::class, VectorFigureStage::class];
    }

    public function runsBefore(): array
    {
        return [];
    }

    public function apply(StructureDraft $draft): StructureDraft
    {
        $draft = $this->withoutPlaceholders($draft);
        $figureCounts = $this->figureFilter->figureCountsByPage($draft);

        if ($figureCounts === [] && $draft->graphicsWithoutText === []) {
            return $draft;
        }

        /** @var array<int, list<FlowItem>> $hintsAfterPosition position of the item before (-1: at the start) => hints */
        $hintsAfterPosition = [];
        foreach ($this->graphicsByPage($draft->graphicsWithoutText) as $pageIndex => $graphics) {
            $hintsAfterPosition[$this->endOfListAt($draft, $this->lastPositionUpTo($draft, $pageIndex))][] = $this->graphicHint($pageIndex, $graphics);
        }
        foreach ($figureCounts as $page => $count) {
            $pageIndex = $page - 1;
            $hintsAfterPosition[$this->endOfListAt($draft, $this->lastPositionUpTo($draft, $pageIndex))][] = FlowItem::ofBlock(TextBlock::figureHint($page, $count), $pageIndex);
        }

        $items = $hintsAfterPosition[-1] ?? [];
        foreach ($draft->items as $position => $item) {
            $items[] = $item;
            array_push($items, ...$hintsAfterPosition[$position] ?? []);
        }

        return $draft->withItems(GraphicHintJoiner::join($items));
    }

    /**
     * The same draft when it has no placeholder.
     */
    private function withoutPlaceholders(StructureDraft $draft): StructureDraft
    {
        $items = array_filter($draft->items, static fn(FlowItem $item): bool => !$item->isPartOfAFigure);

        return count($items) === count($draft->items) ? $draft : $draft->withItems($items);
    }

    /**
     * @param list<VectorRegion> $graphics
     *
     * @return array<int, non-empty-list<VectorRegion>> page index => the graphics of the page
     */
    private function graphicsByPage(array $graphics): array
    {
        $byPage = [];

        foreach ($graphics as $graphic) {
            $byPage[$graphic->pageIndex][] = $graphic;
        }
        ksort($byPage);

        return $byPage;
    }

    /**
     * @param non-empty-list<VectorRegion> $graphics
     */
    private function graphicHint(int $pageIndex, array $graphics): FlowItem
    {
        $bounds = null;
        foreach ($graphics as $graphic) {
            $bounds = GraphicHintJoiner::unionOfBounds($bounds, new FlowBounds($graphic->top, $graphic->left, $graphic->bottom, $graphic->right));
        }

        return FlowItem::ofBlock(TextBlock::graphicHint($pageIndex + 1, count($graphics)), $pageIndex, $graphics[0]->pageHeight, $bounds);
    }

    /**
     * The position of the last list item of the run that the item at the position belongs to; the position itself when
     * that item is no list item.
     */
    private function endOfListAt(StructureDraft $draft, int $position): int
    {
        while ($position >= 0 && $this->isListItem($draft->items[$position] ?? null) && $this->isListItem($draft->items[$position + 1] ?? null)) {
            ++$position;
        }

        return $position;
    }

    private function isListItem(?FlowItem $item): bool
    {
        return $item?->block?->kind === BlockKind::ListItem;
    }

    /**
     * The position of the last item that starts on the page or before it, footnotes left out; -1 when there is none.
     */
    private function lastPositionUpTo(StructureDraft $draft, int $pageIndex): int
    {
        $last = -1;

        foreach ($draft->items as $position => $item) {
            if ($item->pageIndex <= $pageIndex && $item->block?->kind !== BlockKind::Footnote) {
                $last = $position;
            }
        }

        return $last;
    }
}
