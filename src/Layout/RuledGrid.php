<?php

declare(strict_types=1);

namespace PdfReader\Layout;

/**
 * A grid of drawn rules that holds text in cells: the rows of the page half it covers, its columns (left at the text of
 * the column, right at the rule) and the heights of the rules that separate its rows.
 *
 * @internal Helper of the ruled grid refiner, not part of the public API.
 */
final readonly class RuledGrid
{
    /**
     * @param non-empty-list<array{left: float, right: float}> $columns
     * @param list<float>                                      $rowBoundaries from top to bottom
     */
    public function __construct(
        public int $firstRow,
        public int $lastRow,
        public float $top,
        public float $bottom,
        public array $columns,
        public array $rowBoundaries,
    ) {}
}
