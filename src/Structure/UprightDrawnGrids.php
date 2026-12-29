<?php

declare(strict_types=1);

namespace PdfReader\Structure;

use PdfReader\Layout\DrawnGrid;
use PdfReader\Layout\PageRules;

/**
 * The drawn grids of a draft in the positions of its lines: those of a page that was set sideways are turned with it. A
 * grid whose sheet does not fit the page of the lines (a drawing at another scale) is left out, as
 * PdfLayout::withVectorRegions() leaves out the regions of such a drawing, and so is one of a page without lines.
 *
 * @internal Helper of the structure stages, not part of the public API.
 */
final class UprightDrawnGrids
{
    /**
     * @return list<DrawnGrid> in the order of the draft
     */
    public static function of(StructureDraft $draft): array
    {
        if ($draft->drawnGrids === []) {
            return [];
        }

        $pageHeights = self::collectHeightsOfPagesWithLines($draft->items);
        $grids = [];

        foreach ($draft->drawnGrids as $grid) {
            $turn = $draft->pageTurns[$grid->pageIndex] ?? null;
            $upright = $turn === null ? $grid : $grid->turnedWith($turn);
            $pageHeight = $pageHeights[$grid->pageIndex] ?? null;

            if ($pageHeight !== null && abs($upright->sheetHeight - $pageHeight) <= PageRules::MAX_SHARE_OF_HEIGHT_DIFFERENCE_TO_THE_TEXT * $pageHeight) {
                $grids[] = $upright;
            }
        }

        return $grids;
    }

    /**
     * @param list<FlowItem> $items
     *
     * @return array<int, float> by page index
     */
    private static function collectHeightsOfPagesWithLines(array $items): array
    {
        $heights = [];

        foreach ($items as $item) {
            if ($item->line !== null) {
                $heights[$item->pageIndex] ??= $item->pageHeight;
            }
        }

        return $heights;
    }
}
