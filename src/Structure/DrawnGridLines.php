<?php

declare(strict_types=1);

namespace PdfReader\Structure;

/**
 * The lines in the cells of the drawn grids that will be tables, unless a table stage of today reads them first
 * (DrawnGridRule::refusalBeforeTheTables()). The stages before the tables leave them alone: a line in a cell is no
 * heading, no entry of a table of contents and no quote.
 *
 * @internal Helper of the structure stages, not part of the public API.
 */
final class DrawnGridLines
{
    /**
     * @param StructureDraft $draft with the regions that are judged as graphics (GraphicRegionFilter::judgeRegionsUnlessAlreadyJudged())
     *
     * @return array<int, true> by spl_object_id() of the LayoutLine
     */
    public static function of(StructureDraft $draft): array
    {
        $grids = UprightDrawnGrids::of($draft);

        if ($grids === []) {
            return [];
        }

        $positionsByPage = RegionLines::collectPositionsByPage($draft->items);
        $rule = new DrawnGridRule();
        $lines = [];

        foreach ($grids as $grid) {
            if ($rule->refusalBeforeTheTables($grid, $draft) !== null) {
                continue;
            }

            $text = new DrawnGridText($grid);

            foreach ($positionsByPage[$grid->pageIndex] ?? [] as $position) {
                $line = $draft->items[$position]->line;

                if ($line !== null && $text->partByCell($line)['cells'] !== []) {
                    $lines[spl_object_id($line)] = true;
                }
            }
        }

        return $lines;
    }
}
