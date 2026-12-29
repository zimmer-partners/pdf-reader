<?php

declare(strict_types=1);

namespace PdfReader\Structure;

use PdfReader\Layout\DrawnGrid;
use PdfReader\Layout\DrawnGridCell;
use PdfReader\Layout\EmphasisPart;
use PdfReader\Layout\GridCellFragments;
use PdfReader\Layout\LayoutLine;
use PdfReader\Layout\LayoutRun;
use PdfReader\Layout\TextFragment;

/**
 * Tells which cell of a drawn grid holds a piece of text: the one its centre lies in. The height of a piece is that of its
 * line (the runs do not keep their own). A run that reaches over the side of a cell is the text of two cells that pdftohtml
 * wrote as one piece; it is cut there first (GridCellFragments::cutAtPositions()).
 *
 * @internal Helper of the structure stages, not part of the public API.
 */
final readonly class DrawnGridText
{
    /** @var array<int, array<int, int>> by row and column of the grid, the position of the cell that lies there */
    private array $cellPositions;

    /**
     * @var array<int, list<float>> by row of the grid, the sides of its cells from left to right, without the frame: it parts
     *                              no two cells, so a label that begins on it is one piece of text
     */
    private array $sides;

    /**
     * @param DrawnGrid $grid in the positions of the page (turned with it)
     */
    public function __construct(private DrawnGrid $grid)
    {
        $cellPositions = [];
        $sideColumns = [];

        foreach ($grid->cells as $position => $cell) {
            for ($row = $cell->firstRow; $row < $cell->firstRow + $cell->rowCount; ++$row) {
                $sideColumns[$row][$cell->firstColumn] = true;
                $sideColumns[$row][$cell->firstColumn + $cell->columnCount] = true;

                for ($column = $cell->firstColumn; $column < $cell->firstColumn + $cell->columnCount; ++$column) {
                    $cellPositions[$row][$column] = $position;
                }
            }
        }

        $frame = [0 => true, array_key_last($grid->columnEdges) => true];
        $this->cellPositions = $cellPositions;
        $this->sides = array_map(static fn(array $columns): array => array_values(array_intersect_key($grid->columnEdges, array_diff_key($columns, $frame))), $sideColumns);
    }

    /**
     * @return array{cells: array<int, non-empty-list<LayoutRun>>, outside: list<LayoutRun>} the pieces of the line by the
     *         position of their cell in the grid, and those outside every cell; from left to right
     */
    public function partByCell(LayoutLine $line): array
    {
        $row = $this->findStretchAt($line->top + $line->height / 2, $this->grid->rowEdges);

        if ($row === null) {
            return ['cells' => [], 'outside' => $line->runs];
        }

        $parted = ['cells' => [], 'outside' => []];

        foreach ($line->runs as $run) {
            foreach ($this->cutAtTheSidesOfCells($run, $row, $line) as $piece) {
                $column = $this->findStretchAt(($piece->left + $piece->right) / 2, $this->grid->columnEdges);
                $position = $this->cellPositions[$row][$column ?? -1] ?? null;

                if ($position === null) {
                    $parted['outside'][] = $piece;
                } else {
                    $parted['cells'][$position][] = $piece;
                }
            }
        }

        return $parted;
    }

    /**
     * @return list<int> the positions of the cells that share the right side of the cell
     */
    public function findCellsRightOf(DrawnGridCell $cell): array
    {
        $positions = [];

        for ($row = $cell->firstRow; $row < $cell->firstRow + $cell->rowCount; ++$row) {
            $positions[] = $this->cellPositions[$row][$cell->firstColumn + $cell->columnCount] ?? null;
        }

        return array_values(array_unique(array_filter($positions, is_int(...))));
    }

    /**
     * @param non-empty-list<float> $edges ascending
     *
     * @return int|null the row or the column between two edges that holds the position
     */
    private function findStretchAt(float $position, array $edges): ?int
    {
        if ($position < $edges[0]) {
            return null;
        }

        foreach ($edges as $index => $edge) {
            if ($edge >= $position) {
                return max(0, $index - 1);
            }
        }

        return null;
    }

    /**
     * @return non-empty-list<LayoutRun>
     */
    private function cutAtTheSidesOfCells(LayoutRun $run, int $row, LayoutLine $line): array
    {
        $sides = array_values(array_filter($this->sides[$row] ?? [], static fn(float $side): bool => $side > $run->left && $side < $run->right));

        if ($sides === []) {
            return [$run];
        }

        $fragment = new TextFragment($run->text, false, false, $line->top, $run->left, $run->right, $line->height, $run->fontSize, $run->bold, $run->italic);

        return $this->buildRunsOf(GridCellFragments::cutAtPositions($fragment, $sides), $run);
    }

    /**
     * @param non-empty-list<TextFragment> $fragments that write the text of the run with a space between them
     *
     * @return non-empty-list<LayoutRun>
     */
    private function buildRunsOf(array $fragments, LayoutRun $run): array
    {
        $runs = [];
        $start = 0;

        foreach ($fragments as $fragment) {
            $length = mb_strlen($fragment->text);
            $parts = $run->parts === [] ? [] : EmphasisPart::cutOut($run->parts, $start, $length);
            $isBold = $parts === [] ? $run->bold : array_all($parts, static fn(EmphasisPart $part): bool => $part->bold);
            $isItalic = $parts === [] ? $run->italic : array_all($parts, static fn(EmphasisPart $part): bool => $part->italic);
            $runs[] = new LayoutRun($fragment->text, $fragment->left, $fragment->right, $isBold, $isItalic, $run->isMarginReference, EmphasisPart::mergedIfStyled($parts), $run->fontSize);
            $start += $length + 1;
        }

        return $runs;
    }
}
