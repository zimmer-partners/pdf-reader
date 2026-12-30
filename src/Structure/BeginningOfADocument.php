<?php

declare(strict_types=1);

namespace PdfReader\Structure;

use PdfReader\Document\BlockKind;
use PdfReader\Layout\VectorRegion;

/**
 * The lines of a document down to the end of its first paragraph, as the stages after the tables would read it without the
 * tables of its drawn grids. TitleExtractor takes the title from that paragraph. A list or the text of a graphic may stand before it, so
 * the first line of the document alone does not tell where it is.
 *
 * The same stages say it that build the lists and the paragraphs (ListDetector, ParagraphStarts), asked with the first pages
 * only: they measure page by page, and a list or a paragraph goes on over one page break at a time.
 *
 * @internal Helper of DrawnGridRule, not part of the public API.
 */
final class BeginningOfADocument
{
    /**
     * @param StructureDraft $draft with the regions that are judged as graphics
     *
     * @return list<FlowItem> the lines that are no heading, from the first one to the last one of the paragraph
     */
    public static function findLines(StructureDraft $draft): array
    {
        // A heading whose lines are opened (HeadingsInDrawnGrids) stands once for each of them, which changes no answer.
        $items = array_map(static fn(FlowItem $item): FlowItem => $item->headingOfTheLine ?? $item, $draft->items);
        $pages = array_values(array_unique(array_map(static fn(FlowItem $item): int => $item->pageIndex, $items)));

        for ($pageCount = 2; $pageCount < count($pages); ++$pageCount) {
            $itemsOfFirstPages = array_values(array_filter($items, static fn(FlowItem $item): bool => $item->pageIndex <= $pages[$pageCount - 1]));
            $lines = self::findLinesIn($itemsOfFirstPages, $draft);

            // The page after the paragraph tells whether its lines are a list that goes on there.
            if ($lines !== null && ($lines === [] || $lines[count($lines) - 1]->pageIndex < $pages[$pageCount - 1])) {
                return $lines;
            }
        }

        return self::findLinesIn($items, $draft) ?? [];
    }

    /**
     * @param list<FlowItem> $items
     *
     * @return list<FlowItem>|null null when there is no paragraph in the items
     */
    private static function findLinesIn(array $items, StructureDraft $draft): ?array
    {
        $graphics = $draft->regionsJudgedAsGraphics ?? [];
        $bodyFontSize = GraphicRegionFilter::bodyFontSize($draft->items);
        $isInAGraphic = static fn(FlowItem $item): bool => $item->line !== null && array_any(
            $graphics,
            static fn(VectorRegion $graphic): bool => $graphic->pageIndex === $item->pageIndex && GraphicRegionFilter::holdsLine($graphic, $item->line, $bodyFontSize),
        );

        // Whether the text of a graphic leaves the flow is decided later, so the paragraph is looked for behind it.
        $last = self::findEndOfTheFirstParagraph(array_values(array_filter($items, static fn(FlowItem $item): bool => !$isInAGraphic($item))), $draft);

        if ($last === null) {
            return null;
        }

        $itemsToTheEnd = array_slice($items, 0, (int) array_search($last, $items, true) + 1);

        return array_values(array_filter($itemsToTheEnd, static fn(FlowItem $item): bool => $item->line !== null));
    }

    /**
     * @param list<FlowItem> $items
     *
     * @return FlowItem|null the last line of the paragraph, or the paragraph itself when a stage before has built it (a note)
     */
    private static function findEndOfTheFirstParagraph(array $items, StructureDraft $draft): ?FlowItem
    {
        $draftWithLists = new ListDetector(new LineJoiner())->apply($draft->withItems($items));
        $first = array_find_key($draftWithLists->items, static fn(FlowItem $item): bool => $item->line !== null || $item->block?->kind === BlockKind::Paragraph);

        if ($first === null || $draftWithLists->items[$first]->line === null) {
            return $first === null ? null : $draftWithLists->items[$first];
        }

        $starts = ParagraphStarts::ofDraft($draftWithLists);
        $last = $first;

        while (isset($draftWithLists->items[$last + 1]) && $draftWithLists->items[$last + 1]->line !== null && !isset($starts[$last + 1])) {
            ++$last;
        }

        return $draftWithLists->items[$last];
    }
}
