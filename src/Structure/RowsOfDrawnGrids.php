<?php

declare(strict_types=1);

namespace PdfReader\Structure;

/**
 * Tells whether a list may begin below a line because the line is a row of a drawn grid: it has text in two cells, and the
 * marker below it stands in one cell alone. A line below with text in two cells may be the next line of the wrapped texts of
 * both. The text of one of the cells may be wrapped too, and a dash inside its sentence stands at the start of a line like a
 * marker: only a second marker of the same kind further down in the cell makes a list of them.
 *
 * Only the grids of which a table stage has read a part count (DrawnGridRule::isReadInPart()): the lines left in them are rows
 * of a table. On the page of every other grid that became no table the lists are what they would be without it.
 *
 * @internal Helper of ListDetector, not part of the public API.
 */
final readonly class RowsOfDrawnGrids
{
    /**
     * @param list<FlowItem>                            $items
     * @param array<int, non-empty-list<DrawnGridText>> $gridsByPage by page index
     */
    private function __construct(private array $items, private array $gridsByPage) {}

    /**
     * @param StructureDraft $draft one whose regions are not judged has gone through no stage that asks for its grids: it has no rows
     */
    public static function of(StructureDraft $draft): self
    {
        if ($draft->regionsJudgedAsGraphics === null) {
            return new self($draft->items, []);
        }

        $rule = new DrawnGridRule();
        $gridsByPage = [];

        foreach (UprightDrawnGrids::of($draft) as $grid) {
            if ($rule->isReadInPart($grid, $draft)) {
                $gridsByPage[$grid->pageIndex][] = new DrawnGridText($grid);
            }
        }

        return new self($draft->items, $gridsByPage);
    }

    /**
     * @param int $position of the line with the marker in the items of the draft
     */
    public function mayAListBeginAt(int $position): bool
    {
        $row = $this->items[$position - 1]->line ?? null;
        $markerLine = $this->items[$position]->line;

        return $row !== null && $markerLine !== null && array_any(
            $this->gridsByPage[$this->items[$position - 1]->pageIndex] ?? [],
            fn(DrawnGridText $grid): bool => count($grid->partByCell($row)['cells']) > 1
                && count($grid->partByCell($markerLine)['cells']) === 1
                && $this->hasAnotherMarkerInTheCell($grid, $position),
        );
    }

    private function hasAnotherMarkerInTheCell(DrawnGridText $grid, int $position): bool
    {
        $markerItem = $this->items[$position];
        \assert($markerItem->line !== null);
        $style = ListMarker::ofLine($markerItem->line)?->style;
        $cells = array_keys($grid->partByCell($markerItem->line)['cells']);

        for ($next = $position + 1; ($this->items[$next]->pageIndex ?? null) === $markerItem->pageIndex; ++$next) {
            $line = $this->items[$next]->line;

            if ($line !== null && ListMarker::ofLine($line)?->style === $style && array_keys($grid->partByCell($line)['cells']) === $cells) {
                return true;
            }
        }

        return false;
    }
}
