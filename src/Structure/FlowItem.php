<?php

declare(strict_types=1);

namespace PdfReader\Structure;

use PdfReader\Document\BlockKind;
use PdfReader\Layout\LayoutLine;
use PdfReader\Document\TextBlock;

/**
 * One element of the document while the stages work: either a line that is not yet understood, or a finished block.
 * A block made of lines can keep their box (a table, a heading, a table of contents). A line can be marked as part of a quote
 * (QuoteDetector); the blocks built from such lines are quoted blocks.
 *
 * The item knows the page of the PDF it came from (pageIndex) and, from the page numbering scheme of the document, the
 * page number that page prints (printedPage; null when the page numbering scheme has none for it). Both are kept for the stages
 * only: neither is written to the blocks or to the raw data before schema 2.0.
 *
 * The graphic hint of a graphic that is one figure with a picture is only a placeholder (isPartOfAFigure): the figure hint of
 * the page counts the graphic. VectorFigureStage still puts it where the labels were, because every stage reads the lines
 * before and after a graphic by the block between them; FigureHintInserter takes it out once all blocks are built.
 */
final readonly class FlowItem
{
    /** The raised number of a clause or note: 1 to 99. The labels of a chart axis beside the text are 0 or larger. */
    private const RAISED_CLAUSE_NUMBER_PATTERN = '/^\x{E000}[1-9]\d?\x{E001}/u';

    /**
     * @internal the property $printedPage comes from an @internal type (PageNumberingScheme): not covered by semantic
     *           versioning; neither are $beginsWithRaisedNumber, $isPartOfAFigure, $isRestOfATableLine, $linesOfTheBlock and
     *           $headingOfTheLine
     *
     * @param list<self> $linesOfTheBlock  the line items that a heading (HeadingDetector) or a table of a drawn grid
     *                                     (DrawnGridTableDetector) was made of; empty for every other item
     * @param self|null  $headingOfTheLine the heading that the line was before the table stages (DrawnGridHeadingOpener)
     */
    private function __construct(
        public ?LayoutLine $line,
        public ?TextBlock $block,
        public int $pageIndex,
        public float $pageHeight,
        private ?FlowBounds $blockBounds = null,
        public bool $quoted = false,
        public ?int $printedPage = null,
        public bool $beginsWithRaisedNumber = false,
        public bool $isPartOfAFigure = false,
        public bool $isRestOfATableLine = false,
        public array $linesOfTheBlock = [],
        public ?self $headingOfTheLine = null,
    ) {}

    public function asQuoted(): self
    {
        return new self($this->line, $this->block, $this->pageIndex, $this->pageHeight, $this->blockBounds, true, $this->printedPage, $this->beginsWithRaisedNumber, $this->isPartOfAFigure, $this->isRestOfATableLine);
    }

    /**
     * The same graphic hint as a placeholder that FigureHintInserter takes out. Nothing else can be one: it would leave the
     * document without an entry in the list of removed text.
     *
     * @internal not covered by semantic versioning
     *
     * @throws \LogicException when the item is no graphic hint
     */
    public function asPartOfAFigure(): self
    {
        if ($this->block?->kind !== BlockKind::GraphicHint) {
            throw new \LogicException('Only a graphic hint can be a part of a figure.');
        }

        return new self($this->line, $this->block, $this->pageIndex, $this->pageHeight, $this->blockBounds, $this->quoted, $this->printedPage, $this->beginsWithRaisedNumber, isPartOfAFigure: true);
    }

    /**
     * The same line item with its line written anew, for example with other footnote markers.
     *
     * @internal not covered by semantic versioning
     */
    public function withRewrittenLine(LayoutLine $line): self
    {
        return new self($line, null, $this->pageIndex, $this->pageHeight, $this->blockBounds, $this->quoted, $this->printedPage, $this->beginsWithRaisedNumber, isRestOfATableLine: $this->isRestOfATableLine, headingOfTheLine: $this->headingOfTheLine);
    }

    /**
     * The same block with the line items it was made of.
     *
     * @internal not covered by semantic versioning
     *
     * @param list<self> $lines
     */
    public function withLinesOfTheBlock(array $lines): self
    {
        return new self(null, $this->block, $this->pageIndex, $this->pageHeight, $this->blockBounds, $this->quoted, $this->printedPage, linesOfTheBlock: $lines);
    }

    /**
     * The same line item as a line of the heading: a table may take it, and a line that none takes is the heading again.
     *
     * @internal not covered by semantic versioning
     */
    public function asLineOfTheHeading(self $heading): self
    {
        return new self($this->line, null, $this->pageIndex, $this->pageHeight, $this->blockBounds, $this->quoted, $this->printedPage, $this->beginsWithRaisedNumber, headingOfTheLine: $heading);
    }

    /**
     * The same line item with what a table left of its line. It keeps the top of the whole line, of which it may be a cell
     * set a little higher or lower than the others: the distance to the next line is no line pitch, so the page is measured
     * with the whole line (StructureDraft::itemsBeforeTheDrawnTables()). It is no line of a heading any more.
     *
     * @internal not covered by semantic versioning
     */
    public function asRestOfATableLine(LayoutLine $rest): self
    {
        return new self($rest, null, $this->pageIndex, $this->pageHeight, $this->blockBounds, $this->quoted, $this->printedPage, self::startsWithARaisedNumber($rest), isRestOfATableLine: true);
    }

    /**
     * @internal the parameter $printedPage is not covered by semantic versioning
     */
    public static function ofLine(LayoutLine $line, int $pageIndex, float $pageHeight, ?int $printedPage = null): self
    {
        return new self($line, null, $pageIndex, $pageHeight, null, false, $printedPage, self::startsWithARaisedNumber($line));
    }

    /**
     * @internal the parameter $printedPage is not covered by semantic versioning
     */
    public static function ofBlock(TextBlock $block, int $pageIndex, float $pageHeight = 0.0, ?FlowBounds $bounds = null, ?int $printedPage = null): self
    {
        return new self(null, $block, $pageIndex, $pageHeight, $bounds, false, $printedPage);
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

    private static function startsWithARaisedNumber(LayoutLine $line): bool
    {
        return preg_match(self::RAISED_CLAUSE_NUMBER_PATTERN, $line->text) === 1;
    }
}
