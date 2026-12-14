<?php

declare(strict_types=1);

namespace PdfReader\Structure;

use PdfReader\Layout\LayoutLine;

/**
 * The lines of an explaining list on one page while they are collected: entries with increasing numbers at one left edge,
 * further amounts of an entry at its amount position, and continuation lines at the left edge of the text. Further
 * amounts and continuation lines follow at most two line pitches below the line before. A run can start with further
 * amounts, of an entry on the page before.
 *
 * @internal Helper of the structure stages, not part of the public API.
 */
final class ExplainingListRun
{
    private const float MAX_DISTANCE_IN_LINE_PITCHES = 2.0;

    /** @var non-empty-list<array{string, string, string}> per row the number, the amount and the text */
    public private(set) array $rows;

    /** @var non-empty-list<LayoutLine> */
    public private(set) array $lines;

    /** The left edge of the numbers, null as long as the run holds further amounts only. */
    private ?float $leftEdge = null;

    private ?float $amountLeft = null;

    private ?float $textLeft = null;

    private int $lastNumber = 0;

    private readonly LineJoiner $lineJoiner;

    public function __construct(ExplainingListLine $first, LayoutLine $line)
    {
        $this->lineJoiner = new LineJoiner();
        $this->lines = [$line];
        $this->rows = [[$first->number, $first->amount, $first->text]];
        $this->rememberEdges($first);
    }

    /**
     * Takes the line into the run, when it goes on with it.
     */
    public function takes(FlowItem $item, LinePitches $pitches): bool
    {
        $line = $item->line;
        \assert($line !== null);
        $read = ExplainingListLine::fromLine($line);
        $distance = $line->top - $this->lines[array_key_last($this->lines)]->top;
        $isCloseBelow = $distance > 0.0 && $distance <= self::MAX_DISTANCE_IN_LINE_PITCHES * $pitches->pitchFor($item);

        if ($read !== null && ($this->isTheNextEntry($read) || ($isCloseBelow && $this->isAFurtherAmount($read)))) {
            $this->rows[] = [$read->number, $read->amount, $read->text];
            $this->rememberEdges($read);
        } elseif ($isCloseBelow && $this->isAContinuation($line)) {
            $last = array_key_last($this->rows);
            $this->rows[$last][2] = $this->lineJoiner->join($this->rows[$last][2], $line->text);
            $this->textLeft ??= $line->left;
        } else {
            return false;
        }

        $this->lines[] = $line;

        return true;
    }

    /**
     * @return list<int> the numbers of the entries
     */
    public function numbers(): array
    {
        $numbers = array_filter(array_column($this->rows, 0), static fn(string $number): bool => $number !== '');

        return array_values(array_map(intval(...), $numbers));
    }

    private function rememberEdges(ExplainingListLine $read): void
    {
        if ($read->number !== '') {
            $this->leftEdge ??= $read->left;
            $this->lastNumber = (int) $read->number;
        }

        $this->amountLeft ??= $read->amount === '' ? null : $read->amountLeft;
        $this->textLeft ??= $read->textLeft;
    }

    private function isTheNextEntry(ExplainingListLine $read): bool
    {
        if ($read->number === '' || (int) $read->number <= $this->lastNumber) {
            return false;
        }

        // A run that started with further amounts learns its left edge here: left of the amounts.
        return $this->leftEdge === null
            ? $read->left < ($this->amountLeft ?? $this->textLeft ?? INF) - TableBuilder::ANCHOR_TOLERANCE
            : abs($read->left - $this->leftEdge) <= TableBuilder::ANCHOR_TOLERANCE;
    }

    /**
     * Whether the line is a further amount of the entry above: that entry has an amount, and the line starts at the
     * position of the amounts, or, where that is unknown, between the numbers and the text.
     */
    private function isAFurtherAmount(ExplainingListLine $read): bool
    {
        if ($read->number !== '' || $this->rows[array_key_last($this->rows)][1] === '') {
            return false;
        }

        if ($this->amountLeft !== null) {
            return abs($read->left - $this->amountLeft) <= TableBuilder::ANCHOR_TOLERANCE;
        }

        return $read->left > ($this->leftEdge ?? 0.0) + TableBuilder::ANCHOR_TOLERANCE
            && $read->left < ($this->textLeft ?? INF) - TableBuilder::ANCHOR_TOLERANCE;
    }

    /**
     * A line at the left edge of the text. Where that edge is not known yet, any line right of the numbers, unless it
     * starts with a signed amount.
     */
    private function isAContinuation(LayoutLine $line): bool
    {
        if ($this->textLeft !== null) {
            return abs($line->left - $this->textLeft) <= TableBuilder::ANCHOR_TOLERANCE;
        }

        return $line->left > ($this->leftEdge ?? $line->left) + TableBuilder::ANCHOR_TOLERANCE
            && !ExplainingListLine::startsWithASignedAmount($line);
    }
}
