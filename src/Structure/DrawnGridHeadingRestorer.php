<?php

declare(strict_types=1);

namespace PdfReader\Structure;

use PdfReader\Document\BlockKind;
use PdfReader\Document\FootnoteMarker;
use PdfReader\Document\TextBlock;
use PdfReader\Document\TocEntry;
use PdfReader\Layout\LayoutLine;

/**
 * Makes the lines that DrawnGridHeaderRowOpener and DrawnGridHeadingOpener gave to the table stages the headings again that
 * they were, unless a table took them. A heading of which a table took some of the lines is the rest of its lines: a section
 * title right above a grid is one heading with the titles of the columns until then. The entries of the table of contents
 * lose the link to a heading that stands in a table now.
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

        $headingsInTables = array_filter($draft->openedHeadings, static fn(FlowItem $heading): bool => !isset($linesByHeading[spl_object_id($heading)]));

        return $draft->withItems($headingsInTables === [] ? $items : self::unlink($headingsInTables, $items))->withOpenedHeadings([]);
    }

    /**
     * @param non-empty-list<FlowItem> $linesLeft
     */
    private function restoreHeading(FlowItem $heading, array $linesLeft): FlowItem
    {
        if ($heading->block === null || count($linesLeft) === count($heading->linesOfTheBlock)) {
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
     * @param array<int, FlowItem> $headings
     * @param list<FlowItem>       $items
     *
     * @return list<FlowItem> with no entry of a table of contents that links to one of the headings
     */
    private static function unlink(array $headings, array $items): array
    {
        $anchors = array_filter(array_map(static fn(FlowItem $heading): ?string => $heading->block?->anchor, $headings), is_string(...));

        return array_map(static function (FlowItem $item) use ($anchors): FlowItem {
            if ($item->block?->kind !== BlockKind::TableOfContents) {
                return $item;
            }

            $entries = array_map(
                static fn(TocEntry $entry): TocEntry => in_array($entry->anchor, $anchors, true) ? new TocEntry($entry->title, $entry->level, null) : $entry,
                $item->block->entries,
            );

            return FlowItem::ofBlock(TextBlock::tableOfContents($item->block->text, $entries), $item->pageIndex, $item->pageHeight, $item->bounds(), $item->printedPage);
        }, $items);
    }
}
