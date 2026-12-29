<?php

declare(strict_types=1);

namespace PdfReader\Layout;

/**
 * Cells drawn apart that share their rows and columns (CellsDrawnApartFinder). A place without a cell, like the corner
 * above the labels of the rows, stays open in the grid. The positions are points.
 *
 * @internal Helper of the drawn grid finder, not part of the public API.
 */
final readonly class CellsInRowsAndColumns
{
    private const MIN_ROWS = 2;
    private const MIN_COLUMNS = 2;

    /**
     * @param non-empty-list<array{float, float}> $rows           top and bottom of each, ascending
     * @param non-empty-list<array{float, float}> $columns        left and right side of each, ascending
     * @param array<int, array<int, true>>        $isACellDrawnAt by row and column
     */
    private function __construct(private array $rows, private array $columns, private array $isACellDrawnAt) {}

    /**
     * @param non-empty-list<array{box: DrawingBox, row: string, column: string}> $cells with the names of their row and column
     */
    public static function of(array $cells): self
    {
        $rows = $columns = [];

        foreach ($cells as ['box' => $box, 'row' => $row, 'column' => $column]) {
            $rows[$row] = [min($rows[$row][0] ?? INF, $box->top), max($rows[$row][1] ?? -INF, $box->bottom)];
            $columns[$column] = [min($columns[$column][0] ?? INF, $box->left), max($columns[$column][1] ?? -INF, $box->right)];
        }

        asort($rows);
        asort($columns);
        $rowIndexes = array_flip(array_keys($rows));
        $columnIndexes = array_flip(array_keys($columns));
        $isACellDrawnAt = [];

        foreach ($cells as ['row' => $row, 'column' => $column]) {
            $isACellDrawnAt[$rowIndexes[$row]][$columnIndexes[$column]] = true;
        }

        return new self(array_values($rows), array_values($columns), $isACellDrawnAt);
    }

    /**
     * Whether there are two rows and two columns or more, and none reaches into the next one.
     *
     * @param int $maxPlaces rows times columns
     */
    public function isInRowsAndColumns(int $maxPlaces): bool
    {
        return count($this->rows) >= self::MIN_ROWS && count($this->columns) >= self::MIN_COLUMNS
            && count($this->rows) * count($this->columns) <= $maxPlaces
            && self::isOneAfterTheOther($this->rows) && self::isOneAfterTheOther($this->columns);
    }

    public function top(): float
    {
        return $this->rows[0][0];
    }

    public function bottom(): float
    {
        return $this->rows[count($this->rows) - 1][1];
    }

    /**
     * Whether the shape, or a part of it, is drawn between the cells: not in one of them, beside them all or around them
     * all. One from side to side of a column is no line or arrow either: Word fills the gap under a cell like that, in a
     * tint that fades to white.
     */
    public function isBetweenTheCells(DrawingBox $shape, float $tolerance): bool
    {
        return !$this->isBesideOrAroundAll($shape, $tolerance)
            && !$this->isInARowAndAColumn($shape, $tolerance)
            && !$this->hasTheSidesOfAColumn($shape, $tolerance);
    }

    public function buildGrid(int $pageIndex, float $pageWidth, float $pageHeight): DrawnGrid
    {
        $cells = [];

        foreach (array_keys($this->rows) as $row) {
            foreach (array_keys($this->columns) as $column) {
                $cells[] = new DrawnGridCell($row, $column, 1, 1, isset($this->isACellDrawnAt[$row][$column]));
            }
        }

        return new DrawnGrid(
            $pageIndex,
            self::edgesAround($this->columns),
            self::edgesAround($this->rows),
            $cells,
            false,
            false,
            $pageWidth * SvgDrawingReader::PIXELS_PER_POINT,
            $pageHeight * SvgDrawingReader::PIXELS_PER_POINT,
            self::gapsBetween($this->columns),
            self::gapsBetween($this->rows),
        );
    }

    /**
     * @param non-empty-list<array{float, float}> $stretches
     */
    private static function isOneAfterTheOther(array $stretches): bool
    {
        return array_all($stretches, static fn(array $stretch, int $index): bool => $index === 0 || $stretch[0] >= $stretches[$index - 1][1]);
    }

    private function isBesideOrAroundAll(DrawingBox $shape, float $tolerance): bool
    {
        [$left, $right] = [$this->columns[0][0], $this->columns[count($this->columns) - 1][1]];
        [$top, $bottom] = [$this->top(), $this->bottom()];
        $isBeside = $shape->right <= $left + $tolerance || $shape->left >= $right - $tolerance || $shape->bottom <= $top + $tolerance || $shape->top >= $bottom - $tolerance;
        $isAround = $shape->left <= $left + $tolerance && $shape->right >= $right - $tolerance && $shape->top <= $top + $tolerance && $shape->bottom >= $bottom - $tolerance;

        return $isBeside || $isAround;
    }

    private function isInARowAndAColumn(DrawingBox $shape, float $tolerance): bool
    {
        return array_any($this->rows, static fn(array $row): bool => $shape->top >= $row[0] - $tolerance && $shape->bottom <= $row[1] + $tolerance)
            && array_any($this->columns, static fn(array $column): bool => $shape->left >= $column[0] - $tolerance && $shape->right <= $column[1] + $tolerance);
    }

    private function hasTheSidesOfAColumn(DrawingBox $shape, float $tolerance): bool
    {
        return array_any($this->columns, static fn(array $column): bool => abs($shape->left - $column[0]) <= $tolerance && abs($shape->right - $column[1]) <= $tolerance);
    }

    /**
     * @param non-empty-list<array{float, float}> $stretches in points
     *
     * @return list<array{float, float}> in pixels
     */
    private static function gapsBetween(array $stretches): array
    {
        return array_map(
            static fn(array $stretch, array $next): array => [$stretch[1] * SvgDrawingReader::PIXELS_PER_POINT, $next[0] * SvgDrawingReader::PIXELS_PER_POINT],
            array_slice($stretches, 0, -1),
            array_slice($stretches, 1),
        );
    }

    /**
     * @param non-empty-list<array{float, float}> $stretches in points
     *
     * @return non-empty-list<float> in pixels: the outer sides, and the middle of every gap
     */
    private static function edgesAround(array $stretches): array
    {
        return [
            $stretches[0][0] * SvgDrawingReader::PIXELS_PER_POINT,
            ...array_map(static fn(array $gap): float => ($gap[0] + $gap[1]) / 2, self::gapsBetween($stretches)),
            $stretches[count($stretches) - 1][1] * SvgDrawingReader::PIXELS_PER_POINT,
        ];
    }
}
