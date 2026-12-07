<?php

declare(strict_types=1);

namespace PdfReader\Structure;

use PdfReader\Document\BlockKind;
use PdfReader\Document\TextBlock;
use PdfReader\Document\TocEntry;
use PdfReader\Profile\Conventions;

/**
 * Turns the table of contents of the PDF (lines of a title, dot leaders and a page number) into one block with
 * clickable entries. Documents without such a table get none: nothing is made up.
 */
final class TableOfContentsDetector implements StructureStage
{
    private const MIN_ENTRIES = 3;

    private readonly LineJoiner $lineJoiner;
    private readonly string $titlePattern;
    private readonly string $defaultTitle;

    public function __construct(Conventions $conventions = new Conventions())
    {
        $this->lineJoiner = new LineJoiner();
        $this->titlePattern = $conventions->contentsTitlePattern();
        $this->defaultTitle = $conventions->defaultContentsTitle;
    }

    public function apply(StructureDraft $draft): StructureDraft
    {
        $anchorsByKey = [];
        $anchorListsByNumber = [];
        foreach ($draft->items as $item) {
            if ($item->isHeading() && $item->block?->anchor !== null) {
                $anchorsByKey[ComparisonKey::of($item->block->text)] ??= $item->block->anchor;
                $number = HeadingNumber::parse($item->block->text);
                if ($number !== null) {
                    $anchorListsByNumber[$number->number][] = $item->block->anchor;
                }
            }
        }

        // The number alone links only when exactly one heading carries it (merged documents can number twice).
        $anchorsByNumber = array_map(
            static fn(array $anchors): string => $anchors[0],
            array_filter($anchorListsByNumber, static fn(array $anchors): bool => count($anchors) === 1),
        );

        $items = [];
        $count = count($draft->items);
        $position = 0;

        while ($position < $count) {
            if (!$this->isEntry($draft->items[$position])) {
                $items[] = $draft->items[$position];
                ++$position;
                continue;
            }

            $end = $position;
            while ($end < $count && ($this->isEntry($draft->items[$end]) || ($end > $position && $this->startsAWrappedEntry($draft->items, $end)))) {
                ++$end;
            }

            $run = array_slice($draft->items, $position, $end - $position);

            if (count(array_filter($run, $this->isEntry(...))) < self::MIN_ENTRIES) {
                array_push($items, ...$run);
            } else {
                $items[] = $this->blockOf($run, $this->takeTitle($items), $anchorsByKey, $anchorsByNumber);
            }

            $position = $end;
        }

        return $draft->withItems($items);
    }

    private function isEntry(FlowItem $item): bool
    {
        return $item->line !== null && DotLeaderLine::isEntry($item->line->text);
    }

    /**
     * A title too long for one line: the line without leader goes on in the next line, which carries the leader and
     * stands on the same page at the same or a larger indentation.
     *
     * @param list<FlowItem> $items
     */
    private function startsAWrappedEntry(array $items, int $index): bool
    {
        $line = $items[$index]->line;
        $next = $items[$index + 1] ?? null;

        return $line !== null
            && $next !== null
            && $this->isEntry($next)
            && $next->pageIndex === $items[$index]->pageIndex
            && ($next->line?->left ?? 0.0) >= $line->left;
    }

    /**
     * Takes the word right before the entries ("Inhalt") out of the items and returns it. It is a heading when its style
     * is a heading style, otherwise a plain line (in 25.0711.01 "Inhalt" is set larger than the chapters).
     *
     * @param list<FlowItem> $items
     */
    private function takeTitle(array &$items): string
    {
        $last = $items === [] ? null : $items[array_key_last($items)];
        $text = match (true) {
            $last === null => null,
            $last->block?->kind === BlockKind::Heading => $last->block->text,
            $last->line !== null => $last->line->text,
            default => null,
        };

        if ($text !== null && preg_match($this->titlePattern, $text) === 1) {
            array_pop($items);

            return $text;
        }

        return $this->defaultTitle;
    }

    /**
     * @param non-empty-list<FlowItem> $run
     * @param array<string, string>    $anchorsByKey
     * @param array<string, string>    $anchorsByNumber
     */
    private function blockOf(array $run, string $title, array $anchorsByKey, array $anchorsByNumber): FlowItem
    {
        $indentationLevels = $this->indentationLevels($run);
        $entries = [];
        $wrappedStart = null;

        foreach ($run as $item) {
            $line = $item->line;
            \assert($line !== null);

            if (!$this->isEntry($item)) {
                $wrappedStart = $line;
                continue;
            }

            $firstLine = $wrappedStart ?? $line;
            $text = DotLeaderLine::withoutLeaderAndPage($line->text);
            if ($wrappedStart !== null) {
                $text = $this->lineJoiner->join(trim($wrappedStart->text), $text);
            }
            $wrappedStart = null;
            $number = HeadingNumber::parse($text);

            $entries[] = new TocEntry(
                $text,
                $number !== null ? min($number->depth, TextBlock::MAX_HEADING_LEVEL) : $indentationLevels[(string) $firstLine->left],
                $anchorsByKey[ComparisonKey::of($text)] ?? ($number !== null ? $anchorsByNumber[$number->number] ?? null : null),
            );
        }

        return FlowItem::ofBlock(TextBlock::tableOfContents($title, $entries), $run[0]->pageIndex, printedPage: $run[0]->printedPage);
    }

    /**
     * Without numbers the indentation tells the level: the leftmost indentation is level 1, the next one level 2, ...
     *
     * @param non-empty-list<FlowItem> $run
     *
     * @return array<string, int> left position (as text) => level
     */
    private function indentationLevels(array $run): array
    {
        $lefts = [];
        $previousWasWrappedStart = false;
        foreach ($run as $item) {
            if (!$previousWasWrappedStart) {
                $lefts[] = $item->line?->left ?? 0.0;
            }
            $previousWasWrappedStart = !$this->isEntry($item);
        }
        $lefts = array_unique($lefts);
        sort($lefts);

        $levels = [];
        foreach ($lefts as $rank => $left) {
            $levels[(string) $left] = min($rank + 1, TextBlock::MAX_HEADING_LEVEL);
        }

        return $levels;
    }
}
