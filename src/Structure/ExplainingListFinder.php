<?php

declare(strict_types=1);

namespace PdfReader\Structure;

use PdfReader\Layout\LayoutLine;
use PdfReader\Layout\LayoutRun;

/**
 * Finds the lists that explain the margin numbers of a table ("Wichtigste Abweichungen").
 *
 * An entry starts with a number from 1 to 99 at the left edge of the list, followed by its text, with an amount before
 * the text when there is one. The runs of the line are read, not its segments: the number can stand closer to the text
 * than a column gap, or even share its run with it ("10 Auf den ..."). The lines of an entry go on at the left edge of
 * its text, at most two line pitches below the line before.
 *
 * A run of entries with increasing numbers on one page is such a list only when every number is a margin number
 * (MarginNumbers) of the nearest table above that has some, on the same page or the page before. So numbered lists and
 * footnotes below other tables are left alone.
 *
 * @internal Helper of the structure stages, not part of the public API.
 */
final class ExplainingListFinder
{
    private const float MAX_CONTINUATION_DISTANCE_IN_LINE_PITCHES = 2.0;
    private const string NUMBER_PATTERN = '/^[1-9]\d?$/';
    private const string NUMBER_WITH_TEXT_PATTERN = '/^([1-9]\d?)\s+(\S.*)$/u';
    private const string AMOUNT = '(?:[+\-–]\d[\d’\']*(?:\.\d+)?|\d[\d’\']*\.\d+)';
    private const string AMOUNT_ALONE_PATTERN = '/^' . self::AMOUNT . '$/u';
    private const string AMOUNT_WITH_TEXT_PATTERN = '/^(' . self::AMOUNT . ')\s+(.+)$/u';
    /** An amount with its sign, as it starts a further amount of an entry, which has no number of its own. */
    private const string SIGNED_AMOUNT_START_PATTERN = '/^[+\-–]\d/u';

    private readonly LineJoiner $lineJoiner;

    public function __construct()
    {
        $this->lineJoiner = new LineJoiner();
    }

    /**
     * @return list<array{start: int, end: int, rows: list<array{string, string, string}>, lines: list<LayoutLine>}>
     *     per list the positions of its first and last item, per entry the number, the amount ('' without one) and the
     *     text, and all its lines
     */
    public function find(StructureDraft $draft): array
    {
        $pitches = LinePitches::of($draft);
        $lists = [];

        for ($position = 0, $count = count($draft->items); $position < $count; ++$position) {
            $list = $this->readRunAt($draft, $position, $pitches);

            if ($list === null) {
                continue;
            }

            $numbers = array_map(static fn(array $row): int => (int) $row[0], $list['rows']);

            if (array_diff($numbers, $this->marginNumbersBefore($draft->items, $position)) === []) {
                $lists[] = $list;
            }

            $position = $list['end'];
        }

        return $lists;
    }

    /**
     * The entries that follow each other from this position on, whether a table is explained by them or not.
     *
     * @return ?array{start: int, end: int, rows: non-empty-list<array{string, string, string}>, lines: non-empty-list<LayoutLine>}
     */
    private function readRunAt(StructureDraft $draft, int $position, LinePitches $pitches): ?array
    {
        $first = $draft->items[$position];
        $entry = $first->line === null ? null : $this->readEntry($first->line);

        if ($first->line === null || $entry === null) {
            return null;
        }

        $leftEdge = $first->line->left;
        $textLeft = $entry['textLeft'];
        $rows = [[$entry['number'], $entry['amount'], $entry['text']]];
        $lines = [$first->line];
        $end = $position;

        for ($next = $position + 1, $count = count($draft->items); $next < $count; ++$next) {
            $item = $draft->items[$next];
            $line = $item->line;

            if ($line === null || $item->pageIndex !== $first->pageIndex) {
                break;
            }

            $last = array_key_last($rows);
            $entry = abs($line->left - $leftEdge) <= TableBuilder::ANCHOR_TOLERANCE ? $this->readEntry($line) : null;

            if ($entry !== null && (int) $entry['number'] > (int) $rows[$last][0]) {
                $rows[] = [$entry['number'], $entry['amount'], $entry['text']];
                $textLeft ??= $entry['textLeft'];
            } elseif ($this->isContinuation($item, $lines[array_key_last($lines)], $leftEdge, $textLeft, $pitches)) {
                $rows[$last][2] = $this->lineJoiner->join($rows[$last][2], $line->text);
                $textLeft ??= $line->left;
            } else {
                break;
            }

            $lines[] = $line;
            $end = $next;
        }

        return ['start' => $position, 'end' => $end, 'rows' => $rows, 'lines' => $lines];
    }

    /**
     * @return ?array{number: string, amount: string, text: string, textLeft: ?float} textLeft only when the text is a
     *     run of its own, so that its left edge is known
     */
    private function readEntry(LayoutLine $line): ?array
    {
        $runs = $line->runs === [] ? TableLine::segmentsOf($line) : $line->runs;
        $texts = array_map(static fn(LayoutRun $run): string => $run->text, $runs);
        $isNumberSharingItsRun = preg_match(self::NUMBER_WITH_TEXT_PATTERN, $texts[0], $match) === 1;

        if ($isNumberSharingItsRun) {
            [, $number, $texts[0]] = $match;
        } elseif (count($texts) > 1 && preg_match(self::NUMBER_PATTERN, $texts[0]) === 1) {
            $number = array_shift($texts);
            array_shift($runs);
        } else {
            return null;
        }

        $amount = '';

        if (count($texts) > 1 && preg_match(self::AMOUNT_ALONE_PATTERN, $texts[0]) === 1) {
            $amount = array_shift($texts);
            array_shift($runs);
        }

        $text = implode(' ', $texts);
        // A text that shares its run with the number or the amount has no left edge of its own.
        $textLeft = $isNumberSharingItsRun && $amount === '' ? null : $runs[0]->left;

        if ($amount === '' && preg_match(self::AMOUNT_WITH_TEXT_PATTERN, $text, $match) === 1) {
            [, $amount, $text] = $match;
            $textLeft = null;
        }

        return ['number' => $number, 'amount' => $amount, 'text' => $text, 'textLeft' => $textLeft];
    }

    /**
     * The next line of an entry: close below, at the left edge of the text. Where that edge is not known yet, any line
     * right of the numbers, unless it starts with a signed amount (a further amount of the entry, which stays text).
     */
    private function isContinuation(FlowItem $item, LayoutLine $above, float $leftEdge, ?float $textLeft, LinePitches $pitches): bool
    {
        $line = $item->line;
        \assert($line !== null);
        $distance = $line->top - $above->top;

        if ($distance <= 0.0 || $distance > self::MAX_CONTINUATION_DISTANCE_IN_LINE_PITCHES * $pitches->pitchFor($item)
            || $line->left <= $leftEdge + TableBuilder::ANCHOR_TOLERANCE) {
            return false;
        }

        return $textLeft === null
            ? preg_match(self::SIGNED_AMOUNT_START_PATTERN, $line->text) !== 1
            : abs($line->left - $textLeft) <= TableBuilder::ANCHOR_TOLERANCE;
    }

    /**
     * @param list<FlowItem> $items
     *
     * @return list<int> the margin numbers of the nearest table above on the same page or the page before
     */
    private function marginNumbersBefore(array $items, int $position): array
    {
        $firstPageIndex = $items[$position]->pageIndex - 1;

        for ($above = $position - 1; $above >= 0 && $items[$above]->pageIndex >= $firstPageIndex; --$above) {
            $block = $items[$above]->block;
            $numbers = $block === null ? [] : MarginNumbers::of($block);

            if ($numbers !== []) {
                return $numbers;
            }
        }

        return [];
    }
}
