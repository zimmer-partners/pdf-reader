<?php

declare(strict_types=1);

namespace PdfReader\Layout;

/**
 * A piece of text of pdftohtml in a run (LayoutRun). Its box is that of the drawn text, with every blank before, between and
 * behind the words; the run has one blank between two words and none around them. So the box of a run can begin left of its
 * first letter, in the cell beside it.
 *
 * @internal Helper of the layout reader and of the drawn grids, not part of the public API.
 */
final readonly class RunPiece
{
    /**
     * @param string $text      as the run writes it (a footnote marker encoded)
     * @param string $drawnText with every blank that was drawn; empty when it is the text itself
     * @param bool   $isRaisedNumber the number of a footnote or of a clause, small and raised
     */
    public function __construct(
        public string $text,
        public float $left,
        public float $right,
        public string $drawnText = '',
        public bool $isRaisedNumber = false,
    ) {}

    /**
     * @param non-empty-list<self> $pieces of one run
     *
     * @return list<self> none when they say nothing that the run does not
     */
    public static function unlessTheyAreTheRun(array $pieces): array
    {
        return count($pieces) === 1 && $pieces[0]->drawnText === '' && !$pieces[0]->isRaisedNumber ? [] : $pieces;
    }

    public function withText(string $text): self
    {
        return new self($text, $this->left, $this->right, $this->drawnText, $this->isRaisedNumber);
    }

    /**
     * The words of the piece and where they stand, estimated from the widths of the letters. A piece whose text is not that
     * of the drawing (a footnote marker) is one word.
     *
     * @return non-empty-list<array{start: int, length: int, left: float, right: float}> start and length in characters of the text
     */
    public function findWords(): array
    {
        $drawnText = $this->drawnText === '' ? $this->text : $this->drawnText;
        $pixelsPerWeight = ($this->right - $this->left) / max(1.0, GridCellFragments::weightOf($drawnText));
        $words = [];
        $weightBefore = 0.0;

        foreach (explode(' ', $drawnText) as $word) {
            if ($word !== '') {
                $left = $this->left + $weightBefore * $pixelsPerWeight;
                $words[] = ['text' => $word, 'left' => $left, 'right' => $left + GridCellFragments::weightOf($word) * $pixelsPerWeight];
            }

            $weightBefore += GridCellFragments::weightOf($word) + GridCellFragments::weightOf(' ');
        }

        if ($words === [] || implode(' ', array_column($words, 'text')) !== $this->text) {
            return [['start' => 0, 'length' => mb_strlen($this->text), 'left' => $words[0]['left'] ?? $this->left, 'right' => $words[count($words) - 1]['right'] ?? $this->right]];
        }

        $placed = [];
        $start = 0;

        foreach ($words as $word) {
            $length = mb_strlen($word['text']);
            $placed[] = ['start' => $start, 'length' => $length, 'left' => $word['left'], 'right' => $word['right']];
            $start += $length + 1;
        }

        return $placed;
    }
}
