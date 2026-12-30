<?php

declare(strict_types=1);

namespace PdfReader\Structure;

use PdfReader\Document\BlockKind;
use PdfReader\Document\FootnoteMarker;
use PdfReader\Document\TextBlock;
use PdfReader\Document\TocEntry;
use PdfReader\Layout\LayoutLine;

/**
 * Makes the lines that DrawnGridHeadingOpener gave to the table stages the headings again that they were, unless a table
 * took them. A heading of which a table took some of the lines is the rest of its lines: a section title right above a grid
 * is one heading with the titles of the columns until then. The entries of the table of contents lose the link to a heading
 * that stands in a table now.
 *
 * @internal Helper of the structure stages, not part of the public API.
 */
final class DrawnGridHeadingRestorer implements OrderedStage
{
    public function __construct(private readonly LineJoiner $lineJoiner) {}

    public function runsAfter(): array
    {
        return [DrawnGridHeadingOpener::class, DrawnGridTableDetector::class];
    }

    /**
     * Every stage after the tables tells the headings from the lines.
     */
    public function runsBefore(): array
    {
        return [VectorFigureStage::class];
    }

    public function apply(StructureDraft $draft): StructureDraft
    {
        $linesByHeading = [];

        foreach ($draft->items as $item) {
            if ($item->headingOfTheLine !== null) {
                $linesByHeading[spl_object_id($item->headingOfTheLine)][] = $item;
            }
        }

        $items = [];

        foreach ($draft->items as $item) {
            if ($item->headingOfTheLine === null) {
                $items[] = $item;
                continue;
            }

            $headingId = spl_object_id($item->headingOfTheLine);

            if ($linesByHeading[$headingId][0] === $item) {
                $items[] = $this->restoreHeading($item->headingOfTheLine, $linesByHeading[$headingId]);
            }
        }

        return $draft->withItems(self::unlinkMissingHeadings($items));
    }

    /**
     * @param non-empty-list<FlowItem> $linesLeft
     */
    private function restoreHeading(FlowItem $heading, array $linesLeft): FlowItem
    {
        if ($heading->block === null || count($linesLeft) === count($heading->linesOfTheHeading)) {
            return $heading;
        }

        $lines = array_values(array_filter(array_column($linesLeft, 'line')));
        $text = array_reduce(
            $lines,
            fn(?string $text, LayoutLine $line): string => $text === null ? $line->text : $this->lineJoiner->join($text, $line->text),
        );

        return FlowItem::ofBlock(
            TextBlock::heading(FootnoteMarker::strip((string) $text), $heading->block->level, $heading->block->anchor),
            $linesLeft[0]->pageIndex,
            $linesLeft[0]->pageHeight,
            $lines === [] ? null : FlowBounds::around($lines),
            $linesLeft[0]->printedPage,
        );
    }

    /**
     * @param list<FlowItem> $items
     *
     * @return list<FlowItem> with no entry of a table of contents that links to a heading that is not there
     */
    private static function unlinkMissingHeadings(array $items): array
    {
        $isAnchor = [];

        foreach ($items as $item) {
            if ($item->isHeading() && $item->block?->anchor !== null) {
                $isAnchor[$item->block->anchor] = true;
            }
        }

        return array_map(static function (FlowItem $item) use ($isAnchor): FlowItem {
            if ($item->block?->kind !== BlockKind::TableOfContents) {
                return $item;
            }

            $entries = array_map(
                static fn(TocEntry $entry): TocEntry => $entry->anchor === null || isset($isAnchor[$entry->anchor]) ? $entry : new TocEntry($entry->title, $entry->level, null),
                $item->block->entries,
            );

            return FlowItem::ofBlock(TextBlock::tableOfContents($item->block->text, $entries), $item->pageIndex, $item->pageHeight, $item->bounds(), $item->printedPage);
        }, $items);
    }
}
