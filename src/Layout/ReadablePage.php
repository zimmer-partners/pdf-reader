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
     * @param list<RotatedWord> $rotatedWords        the words of the rotated lines that are no part of the page, in pixels of
     *                                               the sheet; on an upright page they are handed on to the structuring
     * @param list<RemovedText> $removedRotatedLines one entry for each of these lines; removedTexts() names them only when
     *                                               the page is not upright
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
     * The rotated lines of an upright page are not named here: their words go on to the structuring, which lists those that
     * it does not read (UnreadRotatedText).
     *
     * @return list<RemovedText>
     */
    public function removedTexts(): array
    {
        return $this->isUpright() ? $this->otherRemovedTexts : [...$this->removedRotatedLines, ...$this->otherRemovedTexts];
    }

    /**
     * Whether the text of the page is set upright on its sheet: the page was not turned, and no fault kept it from that.
     */
    public function isUpright(): bool
    {
        return $this->turn === null && $this->reasonNotTurned === null;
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
