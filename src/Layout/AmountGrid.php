<?php

declare(strict_types=1);

namespace PdfReader\Layout;

/**
 * The drawn grid of a table of amounts.
 *
 * @internal Helper of the layout reader and the table stages, not part of the public API.
 */
final readonly class AmountGrid
{
    /**
     * @param non-empty-list<array{left: float, right: float}> $columns  from left to right, empty columns included
     * @param list<array{height: float, firstColumn: int}>     $rowRules from top to bottom: the rule runs from the left of
     *                                                                   column firstColumn to the right edge of the grid
     * @param list<list<array{float, float}>>                  $borders  the drawn stretches (top, bottom) of the border right
     *                                                                   of column i, for i from 0 to the last but one
     * @param list<int>                                    $gutterBorders the borders that no rule draws but a gap between texts
     *                                                                   makes (GridGutters): a title may stand across them
     */
    public function __construct(
        public array $columns,
        public array $rowRules,
        public array $borders,
        public array $gutterBorders = [],
    ) {}

    /**
     * Whether the border right of the column is drawn at this height: where it is not, a title spans both columns.
     */
    public function isBorderDrawn(int $column, float $height): bool
    {
        return array_any($this->borders[$column] ?? [], static fn(array $stretch): bool => $stretch[0] <= $height && $stretch[1] >= $height);
    }

    /**
     * The column that holds the middle of the run; a run right of the last column belongs to the last.
     */
    public function columnOf(LayoutRun $run): int
    {
        $middle = ($run->left + $run->right) / 2;

        return array_find_key($this->columns, static fn(array $column): bool => $middle <= $column['right']) ?? count($this->columns) - 1;
    }
}
