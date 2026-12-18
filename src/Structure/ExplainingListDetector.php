<?php

declare(strict_types=1);

namespace PdfReader\Structure;

use PdfReader\Document\CellAlignment;
use PdfReader\Document\TableCell;
use PdfReader\Document\TableRow;
use PdfReader\Document\TextBlock;

/**
 * Reads the lists that explain the margin numbers of a table (ExplainingListFinder) as tables of their own: the number,
 * the amount when an entry of the list has one, and the text. A further amount of an entry is a row without a number.
 * The part of a list on the next page is a table of its own. The lines of the lists are kept in the draft: they still
 * tell how their page is set.
 *
 * Runs after TableDetector, whose tables hold the margin numbers, and before the stages that turn the remaining lines
 * into other blocks. A list that TableDetector already read as a table stays as it is, unless a part of it that only
 * this stage reads stands directly beside it: then both are one table.
 *
 * @internal Helper of the structure stages, not part of the public API.
 */
final class ExplainingListDetector implements OrderedStage
{
    public function __construct(private readonly ExplainingListFinder $finder) {}

    /**
     * Reads the margin numbers of the finished tables, before the remaining lines become other blocks.
     */
    public function runsAfter(): array
    {
        return [TableDetector::class];
    }

    public function runsBefore(): array
    {
        return [ListDetector::class, ParagraphBuilder::class];
    }

    public function apply(StructureDraft $draft): StructureDraft
    {
        $lists = $this->finder->find($draft);

        if ($lists === []) {
            return $draft;
        }

        $items = $draft->items;
        $takenLines = [];

        // From the last list on, so that the positions of the lists before stay right.
        foreach (array_reverse($lists) as $list) {
            $first = $items[$list['start']];
            $table = TextBlock::table($this->buildRows($list['rows']));
            $length = $list['end'] - $list['start'] + 1;
            $replaced = array_slice($items, $list['start'], $length);
            $takenLines = [...array_filter($replaced, static fn(FlowItem $item): bool => $item->line !== null), ...$takenLines];
            $bounds = $this->coverBounds($replaced);
            $block = FlowItem::ofBlock($table, $first->pageIndex, $first->pageHeight, $bounds, $first->printedPage);
            array_splice($items, $list['start'], $length, [$block]);
        }

        return $draft->withItems($items)->withLinesOfExplainingLists($takenLines);
    }

    /**
     * @param list<FlowItem> $items
     */
    private function coverBounds(array $items): ?FlowBounds
    {
        $bounds = array_values(array_filter(array_map(static fn(FlowItem $item): ?FlowBounds => $item->bounds(), $items)));

        return $bounds === [] ? null : FlowBounds::covering($bounds);
    }

    /**
     * @param non-empty-list<array{string, string, string}> $entries number ('' for a further amount), amount ('' without one) and text
     *
     * @return non-empty-list<TableRow>
     */
    private function buildRows(array $entries): array
    {
        $hasAmounts = array_any($entries, static fn(array $entry): bool => $entry[1] !== '');

        return array_map(static function (array $entry) use ($hasAmounts): TableRow {
            [$number, $amount, $text] = $entry;
            $amountCells = $hasAmounts ? [new TableCell($amount, CellAlignment::Right)] : [];

            return new TableRow([new TableCell($number), ...$amountCells, new TableCell($text)]);
        }, $entries);
    }
}
