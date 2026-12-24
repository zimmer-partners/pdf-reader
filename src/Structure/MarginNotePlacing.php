<?php

declare(strict_types=1);

namespace PdfReader\Structure;

use PdfReader\Document\TextBlock;

/**
 * Builds the notes that stand in the margin or beside the text and puts them into the flow: where the paragraph starts that
 * a note goes before, the note as a block of its own, and the flow with the notes in it.
 *
 * @internal Helper of the stages that place margin notes, not part of the public API.
 */
final class MarginNotePlacing
{
    /**
     * @param array<int, true> $starts the positions of the lines that start a paragraph
     *
     * @return int the nearest start at or before the position; the position itself when there is none
     */
    public static function findParagraphStart(int $position, array $starts): int
    {
        for ($candidate = $position; $candidate >= 0; --$candidate) {
            if (isset($starts[$candidate])) {
                return $candidate;
            }
        }

        return $position;
    }

    /**
     * The note on the page of the item it is placed at, so the order of the pages holds.
     */
    public static function noteAt(FlowItem $item, string $text): FlowItem
    {
        return FlowItem::ofBlock(TextBlock::custom(TextBlock::MARGIN_NOTE, $text), $item->pageIndex, $item->pageHeight, null, $item->printedPage);
    }

    /**
     * @param array<int, FlowItem>       $itemsByPosition the items by their position in the flow; a position whose item was
     *                                                    taken out may be missing, its notes stay
     * @param array<int, list<FlowItem>> $notesBefore     position => the notes that go before its item
     * @param array<int, list<FlowItem>> $notesAfter      position => the notes that go after its item
     *
     * @return list<FlowItem> the flow with the notes, in the order of the positions
     */
    public static function insert(array $itemsByPosition, array $notesBefore, array $notesAfter = []): array
    {
        // The union of the keys: a note may stand at a position without an item, taken out or after the last one.
        $positions = array_keys($itemsByPosition + $notesBefore + $notesAfter);
        sort($positions);

        $flow = [];
        foreach ($positions as $position) {
            $itemAtPosition = isset($itemsByPosition[$position]) ? [$itemsByPosition[$position]] : [];
            array_push($flow, ...$notesBefore[$position] ?? [], ...$itemAtPosition, ...$notesAfter[$position] ?? []);
        }

        return $flow;
    }
}
