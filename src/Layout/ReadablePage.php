<?php

declare(strict_types=1);

namespace PdfReader\Layout;

use PdfReader\Completeness\RemovedText;

/**
 * What the layout reader reads of one page, and what it leaves out. A page whose text is set sideways on its sheet stands
 * here turned upright; its rotated words and removed texts are then those that the turned page does not hold.
 *
 * @internal Helper of the layout reader, not part of the public API.
 */
final readonly class ReadablePage
{
    /**
     * @param PageFragments     $page                the fragments that are read
     * @param list<RotatedWord> $rotatedWords        the words of the rotated lines that are left out, in pixels of the sheet
     * @param list<RemovedText> $removedRotatedLines one entry for each of these lines
     * @param list<RemovedText> $otherRemovedTexts   the entries of the fragments left out
     * @param PageTurn|null     $turn                how the page was turned, null for a page that stands as on its sheet
     * @param string|null       $reasonNotTurned     the fault that kept the sheet from being turned
     */
    public function __construct(
        public PageFragments $page,
        public array $rotatedWords,
        private array $removedRotatedLines,
        private array $otherRemovedTexts,
        public ?PageTurn $turn = null,
        public ?string $reasonNotTurned = null,
    ) {}

    /**
     * @return list<RemovedText>
     */
    public function removedTexts(): array
    {
        return [...$this->removedRotatedLines, ...$this->otherRemovedTexts];
    }

    /**
     * This page, which holds the turned text alone, completed by what was read on its sheet: the upright texts are put in,
     * whatever their place is. The texts left out on the sheet stay left out, but its rotated lines are read now, except
     * those that this page names itself.
     */
    public function asTurnOf(self $sheet, TurnedPage $turnedPage): self
    {
        $fragments = [...$turnedPage->uprightFragments, ...$this->page->fragments];
        // Later steps rely on an order close to the reading order.
        usort($fragments, static fn(TextFragment $a, TextFragment $b): int => [$a->top, $a->left] <=> [$b->top, $b->left]);

        return new self(
            new PageFragments($this->page->width, $this->page->height, $fragments),
            $this->rotatedWords,
            $this->removedRotatedLines,
            [...$sheet->otherRemovedTexts, ...$this->otherRemovedTexts],
            $turnedPage->turn,
        );
    }

    /**
     * The same sheet, read as it stands because a fault kept it from being turned.
     */
    public function withReasonNotTurned(string $reason): self
    {
        return new self($this->page, $this->rotatedWords, $this->removedRotatedLines, $this->otherRemovedTexts, null, $reason);
    }
}
