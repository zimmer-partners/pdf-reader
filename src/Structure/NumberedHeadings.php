<?php

declare(strict_types=1);

namespace PdfReader\Structure;

use PdfReader\Layout\DrawnGrid;

/**
 * The headings of a draft that begin with a section number (HeadingNumber), in their order. A drawn grid that holds one of
 * them would take a section out of the outline: "2.1 Flüssige Mittel" in the first row of its table, while 2.2 to 2.4 stay
 * headings (380654, page 45).
 *
 * A number alone does not make a section: the rows of a budget and the paragraphs of a law in a synopsis have one, too. It
 * counts when it fits the numbered heading before the grid or the one after it. The numbers inside the grid do not count
 * for each other, as the rows of a budget go on from one to the next like sections.
 *
 * @internal Helper of DrawnGridRule, not part of the public API.
 */
final readonly class NumberedHeadings
{
    /**
     * @param list<array{number: HeadingNumber, line: FlowItem|null}> $headings each with its first line, which holds the number
     */
    private function __construct(private array $headings) {}

    /**
     * @param StructureDraft $draft with its headings as blocks or with their lines opened (HeadingsInDrawnGrids)
     */
    public static function in(StructureDraft $draft): self
    {
        $headings = [];

        foreach ($draft->items as $item) {
            $heading = $item->headingOfTheLine ?? $item;
            $number = $heading->isHeading() ? HeadingNumber::parse($heading->block->text ?? '') : null;

            // A heading of several opened lines is in the list once for each of them; that changes no answer.
            if ($number !== null) {
                $headings[] = ['number' => $number, 'line' => $heading->linesOfTheBlock[0] ?? null];
            }
        }

        return new self($headings);
    }

    /**
     * Whether a cell of the grid holds the number of a heading that fits the numbered headings around the grid.
     *
     * @param DrawnGrid $grid in the positions of the lines (UprightDrawnGrids)
     */
    public function haveASectionIn(DrawnGrid $grid): bool
    {
        $text = new DrawnGridText($grid);
        $isInTheGrid = static fn(array $heading): bool => $heading['line']?->line !== null
            && $heading['line']->pageIndex === $grid->pageIndex
            && $text->partByCell($heading['line']->line)['cells'] !== [];

        $inTheGrid = array_filter($this->headings, $isInTheGrid);
        $around = array_diff_key($this->headings, $inTheGrid);

        return array_any($inTheGrid, static function (array $heading, int $position) use ($around): bool {
            $before = array_find(array_reverse($around, true), static fn(array $other, int $place): bool => $place < $position);
            $after = array_find($around, static fn(array $other, int $place): bool => $place > $position);

            return $before !== null && $before['number']->isFollowedBy($heading['number'])
                || $after !== null && $heading['number']->isFollowedBy($after['number']);
        });
    }
}
