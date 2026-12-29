<?php

declare(strict_types=1);

namespace PdfReader\Structure;

use PdfReader\Completeness\RemovalReason;
use PdfReader\Completeness\RemovedText;
use PdfReader\Document\BlockKind;
use PdfReader\Document\TextBlock;
use PdfReader\Document\TocEntry;
use PdfReader\Profile\Conventions;

/**
 * Turns the table of contents of the PDF (lines of a title, dot leaders and a page number) into one block with
 * clickable entries. Documents without such a table get none: nothing is made up.
 */
final class TableOfContentsDetector implements OrderedStage
{
    private readonly AmountText $amountText;
    private readonly PrintedTableOfContents $printedContents;
    private readonly string $titlePattern;
    private readonly string $defaultTitle;

    public function __construct(Conventions $conventions = new Conventions())
    {
        $this->amountText = new AmountText($conventions);
        $this->printedContents = new PrintedTableOfContents();
        $this->titlePattern = $conventions->contentsTitlePattern();
        $this->defaultTitle = $conventions->defaultContentsTitle;
    }

    /**
     * Links its entries to the anchors of the headings.
     */
    public function runsAfter(): array
    {
        return [HeadingDetector::class];
    }

    /**
     * The lines of a table of contents (a title and a page number) look like the rows of a table, so TableDetector, and
     * everything after it, must see the block instead. Its order against the stages in front of TableDetector (footnotes,
     * quotes, the readers of grids and text cells) is free: with the detector right in front of TableDetector the 8
     * documents of the library corpus and the 166 of bs-docs are byte-identical (checked 2026-12-18).
     */
    public function runsBefore(): array
    {
        return [TableDetector::class];
    }

    public function apply(StructureDraft $draft): StructureDraft
    {
        $draft = GraphicRegionFilter::judgeRegionsUnlessAlreadyJudged($draft, $this->amountText);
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
        $runEnds = $this->printedContents->findRuns($draft->items, $draft->emptiedPages(), DrawnGridLines::of($draft));
        $position = 0;
        $removed = [];

        while ($position < $count) {
            if (!isset($runEnds[$position])) {
                $items[] = $draft->items[$position];
                ++$position;
                continue;
            }

            $run = array_slice($draft->items, $position, $runEnds[$position] - $position);
            $items[] = $this->blockOf($run, $this->takeTitle($items), $anchorsByKey, $anchorsByNumber);
            array_push($removed, ...$this->listPageNumbersOfEntries($run));
            $position = $runEnds[$position];
        }

        return $draft->withItems($items)->withAddedRemovedTexts($removed);
    }

    /**
     * The page numbers behind the leaders of the entry lines of a run: the block keeps the titles only.
     *
     * @param list<FlowItem> $run
     *
     * @return list<RemovedText>
     */
    private function listPageNumbersOfEntries(array $run): array
    {
        $pageNumbers = [];

        foreach ($run as $item) {
            $pageNumber = $item->line === null ? null : DotLeaderLine::pageNumberOf($item->line->text);

            $removedText = $pageNumber === null ? null : RemovedText::tryToList($item->pageIndex + 1, $pageNumber, RemovalReason::ContentsPageNumber);

            if ($removedText !== null) {
                $pageNumbers[] = $removedText;
            }
        }

        return $pageNumbers;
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

        foreach ($this->printedContents->readEntries($run) as ['title' => $text, 'firstLine' => $firstLine]) {
            $number = HeadingNumber::parse($text);

            $entries[] = new TocEntry(
                $text,
                $number !== null ? min($number->depth, TextBlock::MAX_HEADING_LEVEL) : $indentationLevels[(string) $firstLine->left],
                $anchorsByKey[ComparisonKey::of($text)] ?? ($number !== null ? $anchorsByNumber[$number->number] ?? null : null),
            );
        }

        return FlowItem::ofBlock(TextBlock::tableOfContents($title, $entries), $run[0]->pageIndex, bounds: $this->boundsOnTheFirstPage($run), printedPage: $run[0]->printedPage);
    }

    /**
     * The block belongs to the page of its first entry, so its box covers the entries of that page alone.
     *
     * @param non-empty-list<FlowItem> $run
     */
    private function boundsOnTheFirstPage(array $run): ?FlowBounds
    {
        $lines = [];

        foreach ($run as $item) {
            if ($item->line !== null && $item->pageIndex === $run[0]->pageIndex) {
                $lines[] = $item->line;
            }
        }

        return $lines === [] ? null : FlowBounds::around($lines);
    }

    /**
     * Without numbers the indentation tells the level: the leftmost indentation is level 1, the next one level 2, ...
     *
     * @param non-empty-list<FlowItem> $run
     *
     * @return array<int|string, int> left position (as text; PHP turns a whole number into an int key) => level
     */
    private function indentationLevels(array $run): array
    {
        $lefts = [];
        $previousWasWrappedStart = false;
        foreach ($run as $item) {
            if (!$previousWasWrappedStart) {
                $lefts[] = $item->line->left ?? 0.0;
            }
            $previousWasWrappedStart = !$this->printedContents->isEntry($item);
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
