<?php

declare(strict_types=1);

namespace PdfReader\Layout;

/**
 * Puts the regions of drawn grids among the regions of a page: the rows a grid covers leave the other regions.
 *
 * @internal Helper of the layout reader, not part of the public API.
 */
final class RegionsAroundGrids
{
    /**
     * @param list<Region>                       $regions of the page
     * @param list<Region>                       $grids   the regions of the grids, which share no row with each other
     * @param list<non-empty-list<TextFragment>> $rows    the rows of the page
     *
     * @return list<Region> from top to bottom
     */
    public static function insert(array $regions, array $grids, array $rows): array
    {
        $refined = $grids;

        foreach ($regions as $region) {
            array_push($refined, ...self::cutOutGrids($region, $grids, $rows));
        }

        usort($refined, static fn(Region $a, Region $b): int => $a->firstRow <=> $b->firstRow);

        return $refined;
    }

    /**
     * @param list<Region>                       $grids
     * @param list<non-empty-list<TextFragment>> $rows
     *
     * @return list<Region> the stretches of rows of the region that no grid covers
     */
    private static function cutOutGrids(Region $region, array $grids, array $rows): array
    {
        $pieces = [];
        $start = null;
        $end = $region->firstRow + $region->rowCount;

        for ($row = $region->firstRow; $row <= $end; ++$row) {
            $isFree = $row < $end && !array_any($grids, static fn(Region $grid): bool => $row >= $grid->firstRow && $row < $grid->firstRow + $grid->rowCount);

            if ($isFree) {
                $start ??= $row;
            } elseif ($start !== null) {
                $pieces[] = $start === $region->firstRow && $row === $end ? $region : new Region(
                    min(array_map(static fn(TextFragment $fragment): float => $fragment->top, $rows[$start])),
                    max(array_map(static fn(TextFragment $fragment): float => $fragment->top + $fragment->height, $rows[$row - 1])),
                    $region->columns,
                    $region->kind,
                    $start,
                    $row - $start,
                );
                $start = null;
            }
        }

        return $pieces;
    }
}
