<?php

declare(strict_types=1);

namespace PdfReader\Structure;

use PdfReader\Layout\LayoutLine;

/**
 * Tells whether a list may begin below a line because the line is a row of a drawn grid: it has text in two cells, so it is
 * no wrapped line of a sentence, and the marker below it stands in one cell alone. A line below with text in two cells may be
 * the next line of the wrapped texts of both.
 *
 * Only the grids that are tables by their drawing and their text count (DrawnGridRule::refusalBeforeTheTables()). The lines of
 * most of them stand in a table by now; what is left stands in a grid of which a stage before has read a part.
 *
 * @internal Helper of ListDetector, not part of the public API.
 */
final readonly class RowsOfDrawnGrids
{
    /**
     * @param array<int, non-empty-list<DrawnGridText>> $gridsByPage by page index
     */
    private function __construct(private array $gridsByPage) {}

    /**
     * @param StructureDraft $draft one whose regions are not judged has gone through no stage that asks for its grids: it has no rows
     */
    public static function of(StructureDraft $draft): self
    {
        if ($draft->regionsJudgedAsGraphics === null) {
            return new self([]);
        }

        $rule = new DrawnGridRule();
        $gridsByPage = [];

        foreach (UprightDrawnGrids::of($draft) as $grid) {
            if ($rule->refusalBeforeTheTables($grid, $draft) === null) {
                $gridsByPage[$grid->pageIndex][] = new DrawnGridText($grid);
            }
        }

        return new self($gridsByPage);
    }

    /**
     * @param LayoutLine $markerLine the line below the row
     */
    public function mayAListBeginBelow(FlowItem $row, LayoutLine $markerLine): bool
    {
        $line = $row->line;

        return $line !== null && array_any(
            $this->gridsByPage[$row->pageIndex] ?? [],
            static fn(DrawnGridText $grid): bool => count($grid->partByCell($line)['cells']) > 1 && count($grid->partByCell($markerLine)['cells']) === 1,
        );
    }
}
