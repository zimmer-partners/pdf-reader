<?php

declare(strict_types=1);

namespace PdfReader\Structure;

use PdfReader\Document\BlockKind;
use PdfReader\Layout\LayoutLine;
use PdfReader\Document\TextBlock;

/**
 * One element of the document while the stages work: either a line that is not yet understood, or a finished block.
 * A block made of lines can keep their box (a table, for VectorFigureStage). A line can be marked as part of a quote
 * (QuoteDetector); the blocks built from such lines are quoted blocks.
 */
final readonly class FlowItem
{
    private function __construct(
        public ?LayoutLine $line,
        public ?TextBlock $block,
        public int $pageIndex,
        public float $pageHeight,
        private ?FlowBounds $blockBounds = null,
        public bool $quoted = false,
    ) {
    }

    public function asQuoted(): self
    {
        return new self($this->line, $this->block, $this->pageIndex, $this->pageHeight, $this->blockBounds, true);
    }

    public static function ofLine(LayoutLine $line, int $pageIndex, float $pageHeight): self
    {
        return new self($line, null, $pageIndex, $pageHeight);
    }

    public static function ofBlock(TextBlock $block, int $pageIndex, float $pageHeight = 0.0, ?FlowBounds $bounds = null): self
    {
        return new self(null, $block, $pageIndex, $pageHeight, $bounds);
    }

    public function isHeading(): bool
    {
        return $this->block?->kind === BlockKind::Heading;
    }

    /**
     * Where the item lies on its page: the box of the line, the box a block was given, or null for a block without one.
     */
    public function bounds(): ?FlowBounds
    {
        return $this->line !== null ? FlowBounds::ofLine($this->line) : $this->blockBounds;
    }
}
