<?php

declare(strict_types=1);

namespace PdfReader\Structure;

use PdfReader\Document\TableRow;
use PdfReader\Document\TextBlock;

/**
 * Reads the complete drawn grids of tables of amounts as tables: one table per grid, so never over a page break.
 * AmountGridRows cuts the lines of a grid into rows and cells; without a region of kind AmountGrid the draft stays as it
 * is.
 *
 * The account numbers in front of the labels ("36 Transferaufwand") are a column of their own, as in every table
 * (AccountNumberColumn).
 *
 * Runs after FootnoteExtractor and PageNumberRemover (page notes and numbers are gone, markers in cells are numbered) and
 * before the other table stages, which then never see the lines of a grid. A table keeps the box of its lines
 * (FlowItem::bounds()).
 *
 * @internal Helper of the structure stages, not part of the public API.
 */
final class AmountGridTableDetector implements OrderedStage
{
    private readonly AccountNumberColumn $accountNumbers;

    public function __construct(private readonly AmountGridRows $rows)
    {
        $this->accountNumbers = new AccountNumberColumn();
    }

    /**
     * Reads the lines of a drawn grid before any other table stage sees them.
     */
    public function runsAfter(): array
    {
        return [PageNumberRemover::class, HeadingDetector::class, FootnoteExtractor::class];
    }

    public function runsBefore(): array
    {
        return [TextCellTableDetector::class, GroupedAmountListDetector::class, TableDetector::class];
    }

    public function apply(StructureDraft $draft): StructureDraft
    {
        $tablesByFirstPosition = [];

        foreach ($this->rows->find($draft) as $found) {
            $first = $draft->items[$found['first']];
            $rows = [];

            foreach ($found['cells'] as $index => $cells) {
                $rows[] = new TableRow($cells, $index < $found['headerRows']);
            }

            $table = FlowItem::ofBlock(TextBlock::table($this->accountNumbers->apply($rows)), $first->pageIndex, $first->pageHeight, FlowBounds::around($found['lines']), $first->printedPage);
            $tablesByFirstPosition[$found['first']] = [$found['last'], $table];
        }

        return $tablesByFirstPosition === [] ? $draft : $draft->withItems($this->replaceByTables($draft->items, $tablesByFirstPosition));
    }

    /**
     * @param list<FlowItem>                   $items
     * @param array<int, array{int, FlowItem}> $tablesByFirstPosition
     *
     * @return list<FlowItem>
     */
    private function replaceByTables(array $items, array $tablesByFirstPosition): array
    {
        $kept = [];
        $skipUntil = -1;

        foreach ($items as $position => $item) {
            if ($position <= $skipUntil) {
                continue;
            }

            if (isset($tablesByFirstPosition[$position])) {
                [$skipUntil, $table] = $tablesByFirstPosition[$position];
                $kept[] = $table;
                continue;
            }

            $kept[] = $item;
        }

        return $kept;
    }
}
