<?php

declare(strict_types=1);

namespace PdfReader\Structure;

use PdfReader\Layout\Region;
use PdfReader\Layout\TextCellMeasures;

/**
 * Which lines of the draft a region of cells holds: the table stages that read regions share this.
 *
 * @internal Helper of the structure stages, not part of the public API.
 */
final class RegionLines
{
    /**
     * @param list<FlowItem> $items
     *
     * @return array<int, list<int>> page index => positions of the line items of the page
     */
    public static function collectPositionsByPage(array $items): array
    {
        $positions = [];

        foreach ($items as $position => $item) {
            if ($item->line !== null) {
                $positions[$item->pageIndex][] = $position;
            }
        }

        return $positions;
    }

    /**
     * @param list<FlowItem> $items
     * @param list<int>      $linePositionsOfPage
     *
     * @return list<int> the positions of the lines inside the region, one after the other in the flow; none when a block
     *                   or a line outside the region lies between them
     */
    public static function findPositionsInRegion(array $items, array $linePositionsOfPage, Region $region): array
    {
        $positions = [];

        foreach ($linePositionsOfPage as $position) {
            $line = $items[$position]->line;
            \assert($line !== null);

            if ($line->top >= $region->top - TextCellMeasures::REGION_TOP_TOLERANCE_IN_PIXELS && $line->top <= $region->bottom) {
                $positions[] = $position;
            }
        }

        if ($positions === [] || $positions[array_key_last($positions)] - $positions[0] + 1 !== count($positions)) {
            return [];
        }

        return $positions;
    }
}
