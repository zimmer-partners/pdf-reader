<?php

declare(strict_types=1);

namespace PdfReader\Layout;

/**
 * What the readers of drawn grids share: the columns between the edges of a grid, the text beside them and the graphics
 * that make a grid a dashboard or a layout of boxes.
 *
 * @internal Helper of the layout reader, not part of the public API.
 */
final class GridGeometry
{
    /** A rule may lie this far outside the gutter that the text leaves, and text this far beyond a rule. */
    public const float RULE_TOLERANCE_IN_PIXELS = 3.0;

    /** An empty stretch this narrow between two rules is a double line, no column. */
    private const float MIN_WIDTH_OF_AN_EMPTY_COLUMN_IN_PIXELS = 20.0;
    /** A space is at most about this share of the height of its text. */
    private const float SHARE_OF_THE_HEIGHT_OF_A_TRAILING_SPACE = 0.5;
    /** A graphic as large as this share of the grid is a background or a frame, not a picture in a cell. */
    private const float MIN_SHARE_OF_THE_GRID_COVERED_BY_A_BACKGROUND = 0.9;
    /** A graphic belongs to the grid that holds at least this share of its area. */
    private const float MIN_SHARE_OF_A_GRAPHIC_INSIDE_ITS_GRID = 0.5;

    /**
     * The columns between the edges; an empty one stays a column (a cell that is empty in every row), unless it is so
     * narrow that two lines of one border made it. A piece of text belongs to the column that holds its middle; where a
     * column starts is measured on the pieces within it only (one that spans a rule starts in the column left of it).
     *
     * @param non-empty-list<float>        $edges
     * @param non-empty-list<TextFragment> $fragments
     *
     * @return list<array{left: float, right: float}>
     */
    public static function buildColumns(array $edges, array $fragments): array
    {
        $leftsOfText = [];

        foreach ($fragments as $fragment) {
            $column = self::findColumnAt(($fragment->left + $fragment->right) / 2, $edges);

            if ($column !== null && $fragment->left >= $edges[$column] - self::RULE_TOLERANCE_IN_PIXELS) {
                $leftsOfText[$column] = min($leftsOfText[$column] ?? INF, $fragment->left);
            }
        }

        $columns = [];

        for ($column = 0; $column < count($edges) - 1; ++$column) {
            if (!isset($leftsOfText[$column]) && $edges[$column + 1] - $edges[$column] < self::MIN_WIDTH_OF_AN_EMPTY_COLUMN_IN_PIXELS) {
                continue;
            }

            $columns[] = ['left' => $leftsOfText[$column] ?? $edges[$column], 'right' => $edges[$column + 1]];
        }

        return $columns;
    }

    /**
     * @param non-empty-list<float> $edges
     *
     * @return int|null the column between two edges that holds $x
     */
    public static function findColumnAt(float $x, array $edges): ?int
    {
        for ($column = 0; $column < count($edges) - 1; ++$column) {
            if ($x >= $edges[$column] && $x <= $edges[$column + 1]) {
                return $column;
            }
        }

        return null;
    }

    /**
     * Where the visible text ends: pdftohtml counts a space at the end of a fragment into its width; it may reach over a
     * rule.
     */
    public static function findRightEndOfText(TextFragment $fragment): float
    {
        $trailingSpace = $fragment->spaceAfter ? self::SHARE_OF_THE_HEIGHT_OF_A_TRAILING_SPACE * $fragment->height : 0.0;

        return $fragment->right - $trailingSpace;
    }

    /**
     * Whether a picture or a chart stands in a cell of the grid. A region of nothing but background shapes does not count:
     * the tint of a cell is no picture in it. Whether text stands on the shapes is not asked, because a tinted cell may be
     * empty. Known limit: a chart of nothing but filled rectangles is such a region too, and so is an image grouped with a
     * filled rectangle of an inch or more in one direction, or a small image among filled rectangles; they do not refuse
     * the grid either. An image of an inch or more with nothing but small marks is raster-only and does.
     *
     * @param list<VectorRegion>    $graphics
     * @param non-empty-list<float> $edges    of the columns of the grid, from left to right
     */
    public static function holdsAGraphic(array $graphics, array $edges, float $top, float $bottom): bool
    {
        $left = $edges[0];
        $right = $edges[count($edges) - 1];
        $gridArea = ($right - $left) * ($bottom - $top);

        return array_any($graphics, static fn(VectorRegion $graphic): bool => $graphic->backgroundBoxes === []
            && $graphic->area() < self::MIN_SHARE_OF_THE_GRID_COVERED_BY_A_BACKGROUND * $gridArea
            && $graphic->overlapWith($top, $left, $bottom, $right) >= self::MIN_SHARE_OF_A_GRAPHIC_INSIDE_ITS_GRID * $graphic->area());
    }
}
