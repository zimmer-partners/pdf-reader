<?php

declare(strict_types=1);

namespace PdfReader\Structure;

use PdfReader\Layout\LayoutLine;
use PdfReader\Layout\LayoutRun;

/**
 * One line that can be a row of a grouped list of amounts: a value row (a label and an amount), a group row (a bold
 * text alone) or a note row (a short text alone that is not bold and ends no sentence). A group row that goes on in the
 * next line takes that line, too; so does the label of an amount that wraps.
 *
 * @internal Helper of the structure stages, not part of the public API.
 */
final readonly class GroupedAmountRow
{
    private const int MAX_NOTE_LENGTH = 120;
    /** What stands in the amount column of a row without an amount. */
    private const string DASH_PATTERN = '/^[\-–—−]$/u';

    /**
     * @param int                        $position  the position of the first line in the items of the draft
     * @param FlowItem                   $firstItem the item of the first line of the row
     * @param FlowItem                   $lastItem  the item of the last line of the row
     * @param non-empty-list<LayoutLine> $lines
     */
    private function __construct(
        public int $position,
        public FlowItem $firstItem,
        public FlowItem $lastItem,
        public array $lines,
        public LayoutRun $label,
        public ?LayoutRun $amount,
    ) {}

    /**
     * The row that a line makes on its own, null for a line that is no row of such a list.
     */
    public static function fromLine(int $position, FlowItem $item, AmountText $amountText): ?self
    {
        if ($item->line === null) {
            return null;
        }

        $line = TableLine::row($position, $item);
        $segments = $line->segments;
        $reference = $line->marginReference();
        // A footnote reference in the margin stays with the label, so that no word is lost.
        $label = $reference === null ? $segments[0] : new LayoutRun($segments[0]->text . ' ' . $reference, $segments[0]->left, $segments[0]->right, $segments[0]->bold);

        if (count($segments) === 2) {
            $isAmount = $amountText->isAmount($segments[1]->text) || preg_match(self::DASH_PATTERN, $segments[1]->text) === 1;

            return $isAmount ? new self($position, $item, $item, [$item->line], $label, $segments[1]) : null;
        }

        $isNote = mb_strlen($label->text) <= self::MAX_NOTE_LENGTH && !SentenceEnd::isAt($label->text);

        return count($segments) === 1 && ($label->bold || $isNote) ? new self($position, $item, $item, [$item->line], $label, null) : null;
    }

    public function isValueRow(): bool
    {
        return $this->amount !== null;
    }

    public function isGroupRow(): bool
    {
        return $this->amount === null && $this->label->bold;
    }

    public function fontSize(): float
    {
        return $this->lines[0]->fontSize;
    }

    /**
     * This line of a label above the amount row that carries the rest of it: one row.
     */
    public function beforeAmountRow(self $amountRow, string $joinedText): self
    {
        $label = new LayoutRun($joinedText, $this->label->left, max($this->label->right, $amountRow->label->right), $this->label->bold);

        return new self($this->position, $this->firstItem, $amountRow->lastItem, [...$this->lines, ...$amountRow->lines], $label, $amountRow->amount);
    }

    /**
     * The same row with the next line of its label.
     */
    public function withContinuation(self $next, string $joinedText): self
    {
        $label = new LayoutRun($joinedText, $this->label->left, max($this->label->right, $next->label->right), true);

        return new self($this->position, $this->firstItem, $next->lastItem, [...$this->lines, ...$next->lines], $label, null);
    }
}
