<?php

declare(strict_types=1);

namespace PdfReader\Structure;

use PdfReader\Layout\LayoutLine;

/**
 * Finds the lists that explain the margin numbers of a table ("Wichtigste Abweichungen"), as runs of lines of one page
 * (ExplainingListRun).
 *
 * A run with numbers is such a list only when every number is a margin number (MarginNumbers) of a table above, on the
 * same page or the page before, or when it goes on with a list over the page break: the item directly before it, on the
 * page before, is that list, and its first number is the last one of the list plus one.
 *
 * A run directly below a table on its page holds the footnotes of that table and is left alone when a label of the table
 * names one of its numbers, or when the table is one of values that names none of them, neither in its last column nor
 * in the row lines right above it that no table took. So numbered lists and footnotes below other tables are left alone.
 *
 * TableDetector can read a part of a list as a table (AmountList). Such a table directly above or below a run on the
 * same page is one list with it, when the numbers go on increasing.
 *
 * A run that starts with further amounts goes on with a list, and is one only when the item directly before it is that
 * list: on the page before, a list found here or one that TableDetector read; on its page, one that TableDetector read.
 *
 * @internal Helper of the structure stages, not part of the public API.
 */
final class ExplainingListFinder
{
    public function __construct(private readonly AmountText $amountText) {}

    /**
     * @return list<array{start: int, end: int, rows: non-empty-list<array{string, string, string}>}> per list the
     *     positions of its first and last item, per row the number ('' for a further amount of the entry above), the
     *     amount ('' without one) and the text
     */
    public function find(StructureDraft $draft): array
    {
        $pitches = LinePitches::of($draft);
        $lists = [];

        for ($position = 0, $count = count($draft->items); $position < $count; ++$position) {
            $line = $draft->items[$position]->line;
            $first = $line === null ? null : ExplainingListLine::fromLine($line);
            $endOfTheLastList = $lists === [] ? null : $lists[array_key_last($lists)]['end'];

            if ($line === null || $first === null
                || ($first->number === '' && !$this->goesOnWithAList($draft->items, $position, $endOfTheLastList))) {
                continue;
            }

            $run = new ExplainingListRun($first, $line);
            $end = $this->extend($run, $draft->items, $position, $pitches);

            if (!$this->holdsFootnotesOfTheTableAbove($draft->items, $position, $run)
                && ($this->hasTheNextNumberOfTheListBefore($draft->items, $position, $lists, $run)
                    || array_diff($run->numbers(), $this->marginNumbersBefore($draft->items, $position)) === [])) {
                $lists = $this->addWithTheTablesAround($lists, ['start' => $position, 'end' => $end, 'rows' => $run->rows], $draft->items);
                $end = $lists[array_key_last($lists)]['end'];
            }

            $position = $end;
        }

        return $lists;
    }

    /**
     * Whether the run goes on with a list over the page break by its number.
     *
     * @param list<FlowItem>                                                              $items
     * @param list<array{start: int, end: int, rows: non-empty-list<array{string, string, string}>}> $lists
     */
    private function hasTheNextNumberOfTheListBefore(array $items, int $position, array $lists, ExplainingListRun $run): bool
    {
        $before = $items[$position - 1] ?? null;

        if ($before === null || $before->pageIndex !== $items[$position]->pageIndex - 1) {
            return false;
        }

        $previous = $lists === [] ? null : $lists[array_key_last($lists)];
        $rows = $previous !== null && $previous['end'] === $position - 1
            ? $previous['rows']
            : $this->readListTable($before, $before->pageIndex);
        $last = $rows === null ? null : AmountList::lastNumberOf($rows);

        return $last !== null && AmountList::firstNumberOf($run->rows) === $last + 1;
    }

    /**
     * Adds a run to the lists, as one list with the parts of it that TableDetector read directly above and below it.
     *
     * @param list<array{start: int, end: int, rows: non-empty-list<array{string, string, string}>}> $lists
     * @param array{start: int, end: int, rows: non-empty-list<array{string, string, string}>}       $run
     * @param list<FlowItem>                                                              $items
     *
     * @return non-empty-list<array{start: int, end: int, rows: non-empty-list<array{string, string, string}>}>
     */
    private function addWithTheTablesAround(array $lists, array $run, array $items): array
    {
        $pageIndex = $items[$run['start']]->pageIndex;
        $previous = $lists === [] ? null : $lists[array_key_last($lists)];

        // The list before ends with a table that it took from below, and the run goes on after it.
        if ($previous !== null && $previous['end'] === $run['start'] - 1 && $items[$previous['end']]->block !== null
            && $items[$previous['end']]->pageIndex === $pageIndex && $this->goesOn($previous['rows'], $run['rows'])) {
            array_pop($lists);
            $run = ['start' => $previous['start'], 'end' => $run['end'], 'rows' => [...$previous['rows'], ...$run['rows']]];
        }

        $firstFree = $lists === [] ? 0 : $lists[array_key_last($lists)]['end'] + 1;

        while ($run['start'] > $firstFree && ($above = $this->readListTable($items[$run['start'] - 1], $pageIndex)) !== null
            && $this->goesOn($above, $run['rows'])) {
            --$run['start'];
            $run['rows'] = [...$above, ...$run['rows']];
        }

        while (($next = $items[$run['end'] + 1] ?? null) !== null && ($below = $this->readListTable($next, $pageIndex)) !== null
            && $this->goesOn($run['rows'], $below)) {
            ++$run['end'];
            $run['rows'] = [...$run['rows'], ...$below];
        }

        return [...$lists, $run];
    }

    /**
     * @return ?list<array{string, string, string}> the rows of the item, when it is a list on that page as TableDetector
     *     reads it
     */
    private function readListTable(FlowItem $item, int $pageIndex): ?array
    {
        return $item->block !== null && $item->pageIndex === $pageIndex && AmountList::isOne($item->block)
            ? AmountList::rowsOf($item->block)
            : null;
    }

    /**
     * Whether the numbers go on increasing from the upper rows to the lower ones.
     *
     * @param list<array{string, string, string}> $upper
     * @param list<array{string, string, string}> $lower
     */
    private function goesOn(array $upper, array $lower): bool
    {
        $last = AmountList::lastNumberOf($upper);
        $first = AmountList::firstNumberOf($lower);

        return $last === null || $first === null || $first > $last;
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
    private function goesOnWithAList(array $items, int $position, ?int $endOfTheLastList): bool
    {
        $before = $items[$position - 1] ?? null;

        if ($before === null) {
            return false;
        }

        $isAListTable = $before->block !== null && AmountList::isOne($before->block);
        $pagesBack = $items[$position]->pageIndex - $before->pageIndex;

        return $pagesBack === 0 ? $isAListTable : $pagesBack === 1 && ($isAListTable || $endOfTheLastList === $position - 1);
    }

    /**
     * @param list<FlowItem> $items
     */
    private function holdsFootnotesOfTheTableAbove(array $items, int $position, ExplainingListRun $run): bool
    {
        $above = $items[$position - 1] ?? null;
        $block = $above?->block;

        if ($block === null || $above->pageIndex !== $items[$position]->pageIndex || AmountList::isOne($block)) {
            return false;
        }

        if (array_intersect($run->numbers(), MarginNumbers::readFootnoteNumbers($block)) !== []) {
            return true;
        }

        if (!MarginNumbers::isATableOfValues($block, $this->amountText)) {
            return false;
        }

        $named = [...MarginNumbers::readNamedNumbers($block), ...$this->readNumbersNamedByTheLinesAbove($items, $position - 1)];

        return array_intersect($run->numbers(), $named) === [];
    }

    /**
     * The numbers named by the lines right above a table: its first rows, where the table reading left them out.
     *
     * @param list<FlowItem> $items
     *
     * @return list<int>
     */
    private function readNumbersNamedByTheLinesAbove(array $items, int $position): array
    {
        $pageIndex = $items[$position]->pageIndex;
        $numbers = [];

        for ($above = $position - 1; $above >= 0 && $items[$above]->pageIndex === $pageIndex; --$above) {
            $line = $items[$above]->line;

            if ($line === null) {
                break;
            }

            array_push($numbers, ...MarginNumbers::readNamedNumbersOfARowLine($line->text));
        }

        return $numbers;
    }

    /**
     * @param list<FlowItem> $items
     *
     * @return list<int> the margin numbers of all tables above on the same page and the page before
     */
    private function marginNumbersBefore(array $items, int $position): array
    {
        $firstPageIndex = $items[$position]->pageIndex - 1;
        $numbers = [];

        for ($above = $position - 1; $above >= 0 && $items[$above]->pageIndex >= $firstPageIndex; --$above) {
            $block = $items[$above]->block;

            if ($block !== null) {
                array_push($numbers, ...MarginNumbers::of($block, $this->amountText));
            }
        }

        return $numbers;
    }
}
