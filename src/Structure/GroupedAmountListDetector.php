<?php

declare(strict_types=1);

namespace PdfReader\Structure;

use PdfReader\Document\CellAlignment;
use PdfReader\Document\TableCell;
use PdfReader\Document\TableRow;
use PdfReader\Document\TextBlock;

/**
 * Reads the grouped lists of amounts (GroupedAmountListFinder) as tables of two columns, the labels on the left and the
 * amounts on the right, with the group headings as rows. Each list is one table, so never over a page break.
 *
 * Runs before TableDetector, which only sees the lines that are in no such list.
 *
 * @internal Helper of the structure stages, not part of the public API.
 */
final class GroupedAmountListDetector implements OrderedStage
{
    public function __construct(private readonly GroupedAmountListFinder $finder) {}

    /**
     * Reads the grouped lists of amounts before TableDetector sees their lines.
     */
    public function runsAfter(): array
    {
        return [HeadingDetector::class, FootnoteExtractor::class];
    }

    public function runsBefore(): array
    {
        return [TableDetector::class];
    }

    public function apply(StructureDraft $draft): StructureDraft
    {
        $lists = $this->finder->find($draft);

        if ($lists === []) {
            return $draft;
        }

        $items = $draft->items;

        // From the last list on, so that the positions of the lists before stay right.
        foreach (array_reverse($lists) as $list) {
            $first = $items[$list['start']];
            \assert($list['lines'] !== []);
            $table = TextBlock::table($this->buildRows($list['header'], $list['rows']));
            $block = FlowItem::ofBlock($table, $first->pageIndex, $first->pageHeight, FlowBounds::around($list['lines']), $first->printedPage);
            array_splice($items, $list['start'], $list['end'] - $list['start'] + 1, [$block]);
        }

        return $draft->withItems($items);
    }

    /**
     * @param ?array{string, string}                    $header
     * @param list<array{string, string, bool, bool}>   $rows
     *
     * @return non-empty-list<TableRow>
     */
    private function buildRows(?array $header, array $rows): array
    {
        $tableRows = array_map(
            fn(array $row): TableRow => $this->buildRow($row[0], $row[1], $row[2], $row[3]),
            $rows,
        );

        if ($header !== null) {
            array_unshift($tableRows, $this->buildRow($header[0], $header[1], false, false, true));
        }

        \assert($tableRows !== []);

        return $tableRows;
    }

    private function buildRow(string $label, string $amount, bool $isLabelBold, bool $isAmountBold, bool $isHeader = false): TableRow
    {
        return new TableRow([
            new TableCell($label, CellAlignment::Left, $isLabelBold),
            new TableCell($amount, CellAlignment::Right, $isAmountBold),
        ], $isHeader);
    }
}
