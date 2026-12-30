<?php

declare(strict_types=1);

namespace PdfReader\Layout;

/**
 * A piece of a line with its horizontal position: the fragments of pdftohtml that touch, written together. The gaps
 * between the runs of a line tell table cells apart; a footnote marker belongs to the run before it.
 *
 * A footnote reference in the right margin of a table is a run of its own, marked so: it is no cell of a column.
 */
final readonly class LayoutRun
{
    public function __construct(
        public string $text,
        public float $left,
        public float $right,
        public bool $bold = false,
        public bool $italic = false,
        /** @internal set by the layout reader for the table stages; not covered by semantic versioning */
        public bool $isMarginReference = false,
        /**
         * @internal the pieces of the text in another style than the rest of the run, for the table stages; empty
         *           when the whole run has one style, else the texts of the parts write the text of the run
         *
         * @var list<EmphasisPart>
         */
        public array $parts = [],
        /**
         * @internal the font size of most characters of the run, set by the layout reader so that a stage that cuts runs off
         *           a line can measure the style of the rest; 0.0 when unknown (runs built by the table stages)
         */
        public float $fontSize = 0.0,
        /**
         * @internal the pieces of pdftohtml that the run was written from, for cutting it at the side of a drawn cell; empty
         *           when it is one piece without further blanks, and for runs that other classes build
         *
         * @var list<RunPiece>
         */
        public array $pieces = [],
    ) {}

    /**
     * The same run with another text. Its parts stay only when their texts still write the new text.
     */
    public function withText(string $text): self
    {
        $keepsParts = $this->parts !== [] && implode('', array_map(static fn(EmphasisPart $part): string => $part->text, $this->parts)) === $text;

        return new self($text, $this->left, $this->right, $this->bold, $this->italic, $this->isMarginReference, $keepsParts ? $this->parts : [], $this->fontSize);
    }

    /**
     * @internal not covered by semantic versioning
     */
    public function beginsWithARaisedNumber(): bool
    {
        return $this->pieces !== [] && $this->pieces[0]->isRaisedNumber;
    }

    /**
     * The same run with its text written anew, piece by piece where it knows them.
     *
     * @internal not covered by semantic versioning
     *
     * @param \Closure(string): string $rewrite
     */
    public function withRewrittenText(\Closure $rewrite): self
    {
        $run = $this->withText($rewrite($this->text));
        $pieces = array_map(static fn(RunPiece $piece): RunPiece => $piece->withText($rewrite($piece->text)), $this->pieces);

        return new self($run->text, $run->left, $run->right, $run->bold, $run->italic, $run->isMarginReference, $run->parts, $run->fontSize, $pieces);
    }
}
