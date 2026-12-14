<?php

declare(strict_types=1);

namespace PdfReader\Structure;

use PdfReader\Layout\LayoutLine;
use PdfReader\Layout\LayoutRun;
use PdfReader\Layout\OutlineEntry;

/**
 * Finds the grouped lists of amounts of a draft: lists of credits with a heading for each group, which the standard
 * table reading breaks on where one heading follows another.
 *
 * Such a list is a run of lines of one page, each at most three line pitches below the one before, all starting at one
 * left edge: value rows (the amount ends on the right edge of the list, which is that of its first value row), group
 * rows and note rows (GroupedAmountRow). A bold line that goes on the bold line above it is part of that row, and a
 * label that wraps above its amount is one value row with it. A line in
 * larger type than the values is no row. The list starts at its first group or value row and ends at its last value
 * row, or with the note rows right below it, unless the text below them goes on. It counts only with enough value rows, enough group rows that follow a group or note row, and amounts that are
 * sums of money (not page numbers).
 *
 * A section heading is no row, so that the list ends there (HeadingDetector, which asks this finder, too, then reads
 * it as a heading):
 * - a line without amount with a section number of one or two digits ("3 Ausgaben", "3.2 Investitionen", the numbers
 *   of HeadingNumber, so the numbered entries of a printed table of contents, too) or a capital letter ("A. Antrag"),
 *   with the rest of its text below;
 * - above the first amount, a line with a bookmark of the same text on its page. Group rows with an account number of
 *   three or more digits ("2201 Generalsekretariat") are rows nevertheless, as are bookmarked rows between amounts.
 *
 * The lines above the list that end on the right edge of the amounts are its header.
 *
 * @internal Helper of the structure stages, not part of the public API.
 */
final class GroupedAmountListFinder
{
    private const int MIN_VALUE_ROWS = 5;
    private const int MIN_GROUP_BREAKS = 1;
    private const int MIN_GROUPED_AMOUNTS = 3;
    private const float MIN_SHARE_OF_LARGE_OR_EMPTY = 0.5;
    private const float MAX_ROW_DISTANCE_IN_LINE_PITCHES = 3.0;
    private const float MAX_WRAP_DISTANCE_IN_LINE_PITCHES = 1.4;
    private const float MAX_NOTE_DISTANCE_IN_LINE_PITCHES = 1.4;
    private const float LARGER_TYPE_FACTOR = 1.15;
    /** An amount that stands for nothing: zero or a dash. */
    private const string EMPTY_AMOUNT_PATTERN = '/^[0\-–—−]$/u';

    /** A heading counted with letters, as LetteredHeadingFinder reads it. */
    private const string LETTERED_HEADING_PATTERN = '/^[A-Z]\.\s+\p{L}/u';
    /** The number of an account or an office, which no section of a document has. */
    private const string ACCOUNT_NUMBER_PATTERN = '/^\d{3,}\s/';

    private readonly LineJoiner $lineJoiner;

    public function __construct(private readonly AmountText $amountText)
    {
        $this->lineJoiner = new LineJoiner();
    }

    /**
     * @return list<array{start: int, end: int, header: ?array{string, string}, rows: list<array{string, string, bool, bool}>, lines: list<LayoutLine>}>
     *     per list the positions of its first and last item, the label and value of its header, per row the label, the
     *     amount ('' without one) and whether each is bold, and all its lines
     */
    public function find(StructureDraft $draft): array
    {
        $pitches = LinePitches::of($draft);
        $lists = [];

        foreach ($this->collectRuns($draft, $pitches) as $run) {
            $rows = $this->trimToList($run, $draft->outline);

            if ($rows !== [] && $this->isAGroupedList($rows)) {
                $rows = [...$rows, ...$this->collectTrailingNotes($draft, $pitches, $run, $rows[array_key_last($rows)])];
                $lists[] = $this->describeList($draft, $pitches, $rows);
            }
        }

        return $lists;
    }

    /**
     * Takes the lines at the end of the run whose text goes on in the label of the amount row: set in the same weight
     * and close above.
     *
     * @param list<GroupedAmountRow> $run shortened by the lines taken
     */
    private function joinTheWrappedLabel(array &$run, GroupedAmountRow $row, LinePitches $pitches): GroupedAmountRow
    {
        while ($run !== [] && $this->isTheStartOfTheLabel($run[array_key_last($run)], $row, $pitches)) {
            $above = array_pop($run);
            $row = $above->beforeAmountRow($row, $this->lineJoiner->join($above->label->text, $row->label->text));
        }

        return $row;
    }

    private function isTheStartOfTheLabel(GroupedAmountRow $above, GroupedAmountRow $row, LinePitches $pitches): bool
    {
        return !$above->isValueRow() && $above->label->bold === $row->label->bold
            && $this->standsCloselyBelow($above->lastItem, $row->firstItem, self::MAX_WRAP_DISTANCE_IN_LINE_PITCHES, $pitches)
            && TableLine::wrapsOnto($above->label->text, $row->label->text);
    }

    /**
     * @return list<non-empty-list<GroupedAmountRow>> the runs of rows that follow each other closely at one left edge
     */
    private function collectRuns(StructureDraft $draft, LinePitches $pitches): array
    {
        $runs = [];
        $run = [];
        $heading = null;

        foreach ($draft->items as $position => $item) {
            $row = GroupedAmountRow::fromLine($position, $item, $this->amountText);

            if ($row !== null && $this->isASectionHeading($row)) {
                $heading = $row;
                $row = null;
            } elseif ($row !== null && $heading !== null && $this->isTheRestOfTheGroupRow($heading, $row, $pitches)) {
                $heading = $heading->withContinuation($row, $this->lineJoiner->join($heading->label->text, $row->label->text));
                $row = null;
            } else {
                $heading = null;
            }

            if ($run !== [] && ($row === null || !$this->goesOnTheRun($run, $row, $pitches))) {
                $runs[] = $run;
                $run = [];
            }

            if ($row === null) {
                continue;
            }

            $last = array_key_last($run);

            if ($last !== null && $this->isTheRestOfTheGroupRow($run[$last], $row, $pitches)) {
                $run[$last] = $run[$last]->withContinuation($row, $this->lineJoiner->join($run[$last]->label->text, $row->label->text));
                continue;
            }

            $run[] = $row->isValueRow() ? $this->joinTheWrappedLabel($run, $row, $pitches) : $row;
        }

        if ($run !== []) {
            $runs[] = $run;
        }

        return $runs;
    }

    private function isASectionHeading(GroupedAmountRow $row): bool
    {
        if ($row->isValueRow()) {
            return false;
        }

        $number = HeadingNumber::parse($row->label->text);

        return preg_match(self::LETTERED_HEADING_PATTERN, $row->label->text) === 1
            || ($number !== null && preg_match('/^\p{Lu}/u', $number->title) === 1);
    }

    /**
     * @param list<OutlineEntry> $outline
     */
    private function isABookmarkedHeading(GroupedAmountRow $row, array $outline): bool
    {
        if (preg_match(self::ACCOUNT_NUMBER_PATTERN, $row->label->text) === 1) {
            return false;
        }

        $page = $row->lastItem->pageIndex + 1;
        $key = ComparisonKey::of($row->label->text);

        return array_any($outline, static fn(OutlineEntry $entry): bool => $entry->page === $page && ComparisonKey::of($entry->title) === $key);
    }

    /**
     * @param non-empty-list<GroupedAmountRow> $run
     */
    private function goesOnTheRun(array $run, GroupedAmountRow $row, LinePitches $pitches): bool
    {
        $above = $run[array_key_last($run)];

        if (!$this->standsCloselyBelow($above->lastItem, $row->lastItem, self::MAX_ROW_DISTANCE_IN_LINE_PITCHES, $pitches)
            || abs($row->label->left - $run[0]->label->left) > TableBuilder::ANCHOR_TOLERANCE) {
            return false;
        }

        $firstValueRow = array_find($run, static fn(GroupedAmountRow $candidate): bool => $candidate->isValueRow());

        // Larger type before the first value row is trimmed off later: the size of the values is not known yet.
        return $firstValueRow === null || (!$this->isInLargerTypeThan($row, $firstValueRow)
            && ($row->amount === null || $this->endsOnTheSameEdge($row->amount, $firstValueRow->amount)));
    }

    private function isTheRestOfTheGroupRow(GroupedAmountRow $above, GroupedAmountRow $row, LinePitches $pitches): bool
    {
        return $above->isGroupRow() && $row->isGroupRow()
            && $this->standsCloselyBelow($above->lastItem, $row->lastItem, self::MAX_WRAP_DISTANCE_IN_LINE_PITCHES, $pitches)
            && TableLine::wrapsOnto($above->label->text, $row->label->text);
    }

    private function standsCloselyBelow(FlowItem $above, FlowItem $below, float $maxDistanceInLinePitches, LinePitches $pitches): bool
    {
        \assert($above->line !== null && $below->line !== null);
        $distance = $below->line->top - $above->line->top;

        return $above->pageIndex === $below->pageIndex && $distance >= 0.0 && $distance <= $maxDistanceInLinePitches * $pitches->pitchFor($below);
    }

    private function isInLargerTypeThan(GroupedAmountRow $row, GroupedAmountRow $valueRow): bool
    {
        return $row->fontSize() > self::LARGER_TYPE_FACTOR * $valueRow->fontSize();
    }

    private function endsOnTheSameEdge(LayoutRun $run, ?LayoutRun $amount): bool
    {
        return $amount !== null && abs($run->right - $amount->right) <= TableBuilder::ANCHOR_TOLERANCE;
    }

    /**
     * @param non-empty-list<GroupedAmountRow> $run
     * @param list<OutlineEntry>               $outline
     *
     * @return list<GroupedAmountRow> from the first group or value row to the last value row; empty without a value row
     */
    private function trimToList(array $run, array $outline): array
    {
        $firstValueRow = array_find($run, static fn(GroupedAmountRow $row): bool => $row->isValueRow());

        if ($firstValueRow === null) {
            return [];
        }

        $start = 0;
        $end = 0;

        foreach ($run as $index => $row) {
            if ($row->isValueRow()) {
                $end = $index;
            } elseif ($row->position < $firstValueRow->position
                && ($this->isInLargerTypeThan($row, $firstValueRow) || $this->isABookmarkedHeading($row, $outline))) {
                $start = $index + 1;
            }
        }

        while (!$run[$start]->isValueRow() && !$run[$start]->isGroupRow()) {
            ++$start;
        }

        return array_slice($run, $start, $end - $start + 1);
    }

    /**
     * The note rows that follow the last amount row by row. Lines that the text goes on below, closely, are the start of
     * running text, not notes of the list.
     *
     * @param non-empty-list<GroupedAmountRow> $run
     *
     * @return list<GroupedAmountRow>
     */
    private function collectTrailingNotes(StructureDraft $draft, LinePitches $pitches, array $run, GroupedAmountRow $lastValueRow): array
    {
        $notes = [];
        $above = $lastValueRow;

        foreach ($run as $row) {
            if ($row->position <= $lastValueRow->position) {
                continue;
            }

            if ($row->isGroupRow() || !$this->standsCloselyBelow($above->lastItem, $row->firstItem, self::MAX_NOTE_DISTANCE_IN_LINE_PITCHES, $pitches)) {
                break;
            }

            $notes[] = $row;
            $above = $row;
        }

        $next = $draft->items[$above->position + count($above->lines)] ?? null;
        $doesTheTextGoOn = $notes !== [] && $next?->line !== null
            && $this->standsCloselyBelow($above->lastItem, $next, self::MAX_NOTE_DISTANCE_IN_LINE_PITCHES, $pitches);

        return $doesTheTextGoOn ? [] : $notes;
    }

    /**
     * @param non-empty-list<GroupedAmountRow> $rows
     */
    private function isAGroupedList(array $rows): bool
    {
        $groupBreaks = 0;

        foreach ($rows as $index => $row) {
            if ($index > 0 && $row->isGroupRow() && !$rows[$index - 1]->isValueRow()) {
                ++$groupBreaks;
            }
        }

        $amounts = [];
        foreach ($rows as $row) {
            if ($row->amount !== null) {
                $amounts[] = $row->amount->text;
            }
        }

        $grouped = count(array_filter($amounts, $this->amountText->isGroupedNumber(...)));
        $empty = count(preg_grep(self::EMPTY_AMOUNT_PATTERN, $amounts) ?: []);

        return count($amounts) >= self::MIN_VALUE_ROWS && $groupBreaks >= self::MIN_GROUP_BREAKS
            && $grouped >= self::MIN_GROUPED_AMOUNTS && $grouped + $empty >= self::MIN_SHARE_OF_LARGE_OR_EMPTY * count($amounts);
    }

    /**
     * @param non-empty-list<GroupedAmountRow> $rows
     *
     * @return array{start: int, end: int, header: ?array{string, string}, rows: list<array{string, string, bool, bool}>, lines: list<LayoutLine>}
     */
    private function describeList(StructureDraft $draft, LinePitches $pitches, array $rows): array
    {
        $headerLines = $this->collectHeaderLines($draft, $pitches, $rows);
        $lines = array_map(static fn(TableLine $line): LayoutLine => $line->item->line ?? throw new \LogicException('A header line is a line.'), $headerLines);

        foreach ($rows as $row) {
            array_push($lines, ...$row->lines);
        }

        return [
            'start' => $headerLines === [] ? $rows[0]->position : $headerLines[0]->position,
            'end' => $rows[array_key_last($rows)]->position,
            'header' => $headerLines === [] ? null : $this->readHeader($headerLines),
            'rows' => array_map(
                static fn(GroupedAmountRow $row): array => [$row->label->text, $row->amount->text ?? '', $row->label->bold, $row->amount->bold ?? false],
                $rows,
            ),
            'lines' => $lines,
        ];
    }

    /**
     * The lines above the list that end on the right edge of its amounts without being one: the titles of the columns.
     * A line of one text that starts at the left edge is running text, not a title of the amounts.
     *
     * @param non-empty-list<GroupedAmountRow> $rows
     *
     * @return list<TableLine> from top to bottom
     */
    private function collectHeaderLines(StructureDraft $draft, LinePitches $pitches, array $rows): array
    {
        $firstValueRow = array_find($rows, static fn(GroupedAmountRow $row): bool => $row->isValueRow());
        \assert($firstValueRow !== null);
        $headerLines = [];
        $below = $draft->items[$rows[0]->position];

        for ($position = $rows[0]->position - 1; $position >= 0; --$position) {
            $item = $draft->items[$position];

            if ($item->line === null || !$this->standsCloselyBelow($item, $below, self::MAX_ROW_DISTANCE_IN_LINE_PITCHES, $pitches)) {
                break;
            }

            $line = TableLine::row($position, $item);

            if (!$this->isAHeaderLine($line->segments, $rows[0]->label->left, $firstValueRow->amount)) {
                break;
            }

            array_unshift($headerLines, $line);
            $below = $item;
        }

        return $headerLines;
    }

    /**
     * @param non-empty-list<LayoutRun> $segments
     */
    private function isAHeaderLine(array $segments, float $leftEdge, ?LayoutRun $amount): bool
    {
        $last = $segments[array_key_last($segments)];
        $startsAtTheLeftEdge = abs($segments[0]->left - $leftEdge) <= TableBuilder::ANCHOR_TOLERANCE;

        return count($segments) <= 2 && $startsAtTheLeftEdge === (count($segments) === 2)
            && $this->endsOnTheSameEdge($last, $amount) && !$this->amountText->isAmount($last->text);
    }

    /**
     * @param non-empty-list<TableLine> $headerLines
     *
     * @return array{string, string} the texts above the labels and those above the amounts
     */
    private function readHeader(array $headerLines): array
    {
        $labels = [];
        $values = [];

        foreach ($headerLines as $line) {
            if (count($line->segments) === 2) {
                $labels[] = $line->segments[0]->text;
            }

            $values[] = $line->segments[array_key_last($line->segments)]->text;
        }

        return [implode(' ', $labels), implode(' ', $values)];
    }
}
