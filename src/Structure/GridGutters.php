<?php

declare(strict_types=1);

namespace PdfReader\Structure;

use PdfReader\Layout\AmountGrid;
use PdfReader\Layout\LayoutLine;

/**
 * Splits a column of a drawn grid where the texts of its cells leave a gap at the same place in every row: a column of
 * units or of margin references that no rule separates from its neighbour. The header above the first full rule is left
 * out, because a title over several columns is written across the gap.
 *
 * Both parts are columns of their own; the border between them counts as drawn at every height, so a text alone in a
 * part never spreads over the other. A title in the header that starts in the first part and reaches into the next
 * stands across the border (AmountGrid::$gutterBorders) and spans both.
 *
 * @internal Helper of the structure stages, not part of the public API.
 */
final readonly class GridGutters
{
    /** A gap is a gutter when it is wider than this share of the line height (a word space is about a third of it). */
    private const float MIN_SHARE_OF_THE_LINE_HEIGHT_FOR_A_GUTTER = 0.7;

    /**
     * @param list<LayoutLine> $lines of the grid, from top to bottom
     */
    public static function split(AmountGrid $grid, array $lines): AmountGrid
    {
        $bodyLines = self::findLinesBelowTheHeader($grid, $lines);

        if ($bodyLines === []) {
            return $grid;
        }

        $minGap = self::MIN_SHARE_OF_THE_LINE_HEIGHT_FOR_A_GUTTER * max(array_map(static fn(LayoutLine $line): float => $line->height, $bodyLines));
        $columns = [];
        $borders = [];
        $gutterBorders = [];
        $firstNewColumnOf = [];
        $left = $grid->columns[0]['left'];

        foreach ($grid->columns as $index => $column) {
            $firstNewColumnOf[$index] = count($columns);
            $gaps = self::findGapsInColumn($bodyLines, $grid, $index, $left, $minGap);
            $partLeft = $column['left'];

            foreach ($gaps as [$from, $to]) {
                $columns[] = ['left' => $partLeft, 'right' => ($from + $to) / 2];
                $gutterBorders[] = count($borders);
                $borders[] = [[-INF, INF]];
                $partLeft = $to;
            }

            $columns[] = ['left' => $partLeft, 'right' => $column['right']];

            if ($index < count($grid->columns) - 1) {
                $borders[] = $grid->borders[$index] ?? [];
            }

            $left = $column['right'];
        }

        if (count($columns) === count($grid->columns)) {
            return $grid;
        }

        $rowRules = array_map(static fn(array $rule): array => ['height' => $rule['height'], 'firstColumn' => $firstNewColumnOf[$rule['firstColumn']] ?? $rule['firstColumn']], $grid->rowRules);

        return new AmountGrid($columns, $rowRules, $borders, $gutterBorders);
    }

    /**
     * @param list<LayoutLine> $lines
     *
     * @return list<LayoutLine>
     */
    private static function findLinesBelowTheHeader(AmountGrid $grid, array $lines): array
    {
        $fullRules = array_column(array_filter($grid->rowRules, static fn(array $rule): bool => $rule['firstColumn'] === 0), 'height');

        if ($fullRules === []) {
            return $lines;
        }

        return array_values(array_filter($lines, static fn(LayoutLine $line): bool => $line->top + $line->height / 2 > min($fullRules)));
    }

    /**
     * @param list<LayoutLine> $lines
     *
     * @return list<array{float, float}> the gaps wider than $minGap between the texts of the column
     */
    private static function findGapsInColumn(array $lines, AmountGrid $grid, int $column, float $left, float $minGap): array
    {
        $right = $grid->columns[$column]['right'];
        $isLast = $column === count($grid->columns) - 1;
        $stretches = [];

        foreach ($lines as $line) {
            foreach ($line->runs as $run) {
                $middle = ($run->left + $run->right) / 2;

                if ($middle > $left && ($isLast || $middle <= $right)) {
                    $stretches[] = [max($run->left, $left), $isLast ? $run->right : min($run->right, $right)];
                }
            }
        }

        usort($stretches, static fn(array $a, array $b): int => $a[0] <=> $b[0]);
        $gaps = [];
        $end = null;
        $columnLeft = $grid->columns[$column]['left'];
        $partHoldsAText = false;

        foreach ($stretches as [$from, $to]) {
            // A part that no text stands in (a text set over the margin before the column does not) is no column.
            if ($end !== null && $from - $end >= $minGap && $partHoldsAText) {
                $gaps[] = [$end, $from];
                $partHoldsAText = false;
            }

            $partHoldsAText = $partHoldsAText || ($from + $to) / 2 >= $columnLeft;
            $end = max($end ?? $to, $to);
        }

        return $gaps;
    }
}
