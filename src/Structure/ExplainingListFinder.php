<?php

declare(strict_types=1);

namespace PdfReader\Structure;

use PdfReader\Document\TableRow;
use PdfReader\Document\TextBlock;
use PdfReader\Layout\LayoutLine;

/**
 * Finds the lists that explain the margin numbers of a table ("Wichtigste Abweichungen"), as runs of lines of one page
 * (ExplainingListRun).
 *
 * A run with numbers is such a list only when every number is a margin number (MarginNumbers) of a table above, on the
 * same page or the page before, and the nearest table of values above has margin numbers itself. A list that was read as
 * a table already is passed over for that. So numbered lists and footnotes below other tables are left alone.
 *
 * A run that starts with further amounts goes on with a list of the page before, and is one only when the item directly
 * before it, on the page before, is that list: a list found here, or a table of the shape of an explaining list with
 * amounts, as TableDetector reads it.
 *
 * @internal Helper of the structure stages, not part of the public API.
 */
final class ExplainingListFinder
{
    /** The cells of a list with amounts as a table: number ('' for a further amount), signed amount and text. */
    private const int CELLS_OF_A_LIST_WITH_AMOUNTS = 3;
    private const string LIST_NUMBER_CELL_PATTERN = '/^(?:[1-9]\d?)?$/';
    private const string SIGNED_AMOUNT_CELL_PATTERN = '/^[+\-–]\d[\d’\']*(?:\.\d+)?$/u';

    public function __construct(private readonly AmountText $amountText) {}

    /**
     * @return list<array{start: int, end: int, rows: non-empty-list<array{string, string, string}>, lines: non-empty-list<LayoutLine>}>
     *     per list the positions of its first and last item, per row the number ('' for a further amount of the entry
     *     above), the amount ('' without one) and the text, and all its lines
     */
    public function find(StructureDraft $draft): array
    {
        $pitches = LinePitches::of($draft);
        $lists = [];
        $endOfTheLastList = null;

        for ($position = 0, $count = count($draft->items); $position < $count; ++$position) {
            $line = $draft->items[$position]->line;
            $first = $line === null ? null : ExplainingListLine::fromLine($line);

            if ($line === null || $first === null
                || ($first->number === '' && !$this->goesOnAfterThePageBreak($draft->items, $position, $endOfTheLastList))) {
                continue;
            }

            $run = new ExplainingListRun($first, $line);
            $end = $this->extend($run, $draft->items, $position, $pitches);

            if (array_diff($run->numbers(), $this->marginNumbersBefore($draft->items, $position)) === []) {
                $lists[] = ['start' => $position, 'end' => $end, 'rows' => $run->rows, 'lines' => $run->lines];
                $endOfTheLastList = $end;
            }

            $position = $end;
        }

        return $lists;
    }

    /**
     * @param list<FlowItem> $items
     *
     * @return int the position of the last item of the run
     */
    private function extend(ExplainingListRun $run, array $items, int $position, LinePitches $pitches): int
    {
        $pageIndex = $items[$position]->pageIndex;
        $end = $position;

        while (($next = $items[$end + 1] ?? null)?->line !== null && $next->pageIndex === $pageIndex && $run->takes($next, $pitches)) {
            ++$end;
        }

        return $end;
    }

    /**
     * @param list<FlowItem> $items
     */
    private function goesOnAfterThePageBreak(array $items, int $position, ?int $endOfTheLastList): bool
    {
        $before = $items[$position - 1] ?? null;

        return $before !== null && $before->pageIndex === $items[$position]->pageIndex - 1
            && ($endOfTheLastList === $position - 1 || ($before->block !== null && $this->isAListWithAmounts($before->block)));
    }

    private function isAListWithAmounts(TextBlock $table): bool
    {
        return $table->rows !== [] && array_all($table->rows, static fn(TableRow $row): bool => count($row->cells) === self::CELLS_OF_A_LIST_WITH_AMOUNTS
            && preg_match(self::LIST_NUMBER_CELL_PATTERN, $row->cells[0]->text) === 1
            && preg_match(self::SIGNED_AMOUNT_CELL_PATTERN, $row->cells[1]->text) === 1);
    }

    /**
     * @param list<FlowItem> $items
     *
     * @return list<int> the margin numbers of all tables above on the same page and the page before; empty when the
     *     nearest table of values has none
     */
    private function marginNumbersBefore(array $items, int $position): array
    {
        $firstPageIndex = $items[$position]->pageIndex - 1;
        $numbers = [];

        for ($above = $position - 1; $above >= 0 && $items[$above]->pageIndex >= $firstPageIndex; --$above) {
            $numbersOfTheItem = $this->marginNumbersOfTheTable($items[$above]);

            if ($numbersOfTheItem === null) {
                continue;
            }

            if ($numbers === [] && $numbersOfTheItem === []) {
                return [];
            }

            array_push($numbers, ...$numbersOfTheItem);
        }

        return $numbers;
    }

    /**
     * @return ?list<int> null when the item is no table of values: a line counts only when it ends in a margin number
     */
    private function marginNumbersOfTheTable(FlowItem $item): ?array
    {
        if ($item->line !== null) {
            return MarginNumbers::ofLine($item->line, $this->amountText) ?: null;
        }

        $block = $item->block;

        if ($block === null || $this->isAListWithAmounts($block) || !MarginNumbers::isATableOfValues($block, $this->amountText)) {
            return null;
        }

        return MarginNumbers::of($block, $this->amountText);
    }
}
