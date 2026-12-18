<?php

declare(strict_types=1);

namespace PdfReader\Render;

use PdfReader\Document\TextBlock;
use PdfReader\Structure\ListMarker;

/**
 * Writes consecutive list items as nested Markdown lists, nested by the same rule as the HTML lists (see ListNesting).
 *
 * @internal Helper of the Markdown renderer, not part of the public API.
 */
final readonly class MarkdownListWriter
{
    /** A number from 1 to 99 with a full stop or a parenthesis: written as it is printed. */
    private const NUMBERED_MARKER_PATTERN = '/^[1-9]\d?[.)]$/';

    /**
     * Consecutive list items as nested lists, nested by the same rule as the HTML renderer: a deeper item opens a list
     * inside the item before it (a jump of several levels counts as one), a shallower item closes the lists below its
     * level. A nested list is indented by the width of the marker of its parent item, so that it belongs to the item.
     * A nested ordered list that does not start with 1 gets a blank line before it, because only "1." may interrupt the
     * text of the parent item; GFM has no other way, and the blank line makes the parent list loose.
     *
     * @param non-empty-list<TextBlock> $items
     */
    public function buildNestedLists(array $items, MarkdownInlineFormatter $formatter): string
    {
        // The width of the marker of the latest item of each open list, outermost first.
        $nesting = ListNesting::none();
        $markerWidths = [];
        $lines = [];
        $previousItemText = '';

        foreach ($items as $item) {
            $openListCount = count($nesting->openLevels);
            $nesting = $nesting->afterItemOfLevel($item->level);
            $depth = count($nesting->openLevels);
            $markerWidths = array_pad(array_slice($markerWidths, 0, $depth), $depth, 0);

            // The real marker is ASCII ("- ", "2. "), so its length in bytes is its width.
            $marker = $this->buildListMarker($item);
            $markerWidths[array_key_last($markerWidths)] = strlen($marker);
            $itemText = $this->buildItemText($item, $formatter);

            $indentation = str_repeat(' ', array_sum(array_slice($markerWidths, 0, -1)));
            $opensSublist = $nesting->hasOpenedList && $openListCount > 0;

            // Only a list that starts with 1 may interrupt the text of the item above it; an item without text has none.
            if ($opensSublist && $previousItemText !== '' && $this->isNumberedMarkerOtherThanOne($marker)) {
                $lines[] = '';
            }

            array_push($lines, ...$this->buildItemLines($indentation, $marker, $itemText));
            $previousItemText = $itemText;
        }

        return implode("\n", $lines);
    }


    private function isNumberedMarkerOtherThanOne(string $marker): bool
    {
        return preg_match(self::NUMBERED_MARKER_PATTERN, rtrim($marker)) === 1 && (int) $marker !== 1;
    }


    /**
     * The first line carries the marker, the others stay inside the item, below the start of its text.
     *
     * @return non-empty-list<string>
     */
    private function buildItemLines(string $indentation, string $marker, string $itemText): array
    {
        $textLines = explode("\n", $itemText);
        $lines = [$indentation . $marker . array_shift($textLines)];

        foreach ($textLines as $textLine) {
            $lines[] = $indentation . str_repeat(' ', strlen($marker)) . $textLine;
        }

        return $lines;
    }


    /**
     * A number with a full stop or parenthesis keeps its number ("2. ", "2) "), every other marker is a bullet ("- "). The
     * sublists are indented by the width of this real marker.
     */
    private function buildListMarker(TextBlock $item): string
    {
        $printedMarker = (string) $item->marker;

        return preg_match(self::NUMBERED_MARKER_PATTERN, $printedMarker) === 1 ? $printedMarker . ' ' : '- ';
    }


    /**
     * A marker that is neither a bullet nor a number (a letter) is written as text in front of the item text, so that no
     * printed marker is lost; it is protected, so that it cannot start a nested list ("-", "100.").
     */
    private function buildItemText(TextBlock $item, MarkdownInlineFormatter $formatter): string
    {
        $text = $formatter->format($item->text, $item->spans);
        $printedMarker = (string) $item->marker;

        if ($printedMarker === ListMarker::BULLET || preg_match(self::NUMBERED_MARKER_PATTERN, $printedMarker) === 1) {
            return $text;
        }

        return MarkdownText::protectLineStarts(MarkdownText::escape($printedMarker)) . ' ' . $text;
    }
}
