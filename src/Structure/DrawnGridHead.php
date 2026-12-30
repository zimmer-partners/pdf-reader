<?php

declare(strict_types=1);

namespace PdfReader\Structure;

use PdfReader\Layout\DrawnGrid;
use PdfReader\Layout\LayoutLine;

/**
 * Tells whether a drawn grid is only the head of a table: a single row of titles, tinted or framed, below which the columns
 * go on as text without a border. Such a grid as a table would be a row of titles without anything under them, and the text
 * that belongs under them would stand behind it as one mixed paragraph (24.0790.01, page 115). Where a stage has made a table
 * of the rows below, none of their lines is left, and the row of titles stays a table.
 *
 * The columns go on where text follows directly below and two pieces of it stand side by side, each within a column of its
 * own. Running text below a row lies over the columns or stands in the first of them alone.
 *
 * @internal Helper of DrawnGridRule, not part of the public API.
 */
final readonly class DrawnGridHead
{
    /**
     * @param DrawnGrid        $grid       in the positions of the lines
     * @param list<LayoutLine> $lines      those of its page that no table has taken
     * @param list<DrawnGrid>  $otherGrids of its page
     */
    public static function isAboveItsColumns(DrawnGrid $grid, array $lines, array $otherGrids): bool
    {
        $textBelow = self::collectTextDirectlyBelow($grid, $lines, $otherGrids);

        return self::hasPiecesSideBySide($grid, $textBelow) && self::isASingleRow($grid, $lines);
    }

    /**
     * @param list<LayoutLine> $lines
     */
    private static function isASingleRow(DrawnGrid $grid, array $lines): bool
    {
        $text = new DrawnGridText($grid);
        $linesInCells = array_values(array_filter($lines, static fn(LayoutLine $line): bool => $text->partByCell($line)['cells'] !== []));

        return count(DrawnGridRows::of($grid, $linesInCells) ?? []) === 1;
    }

    /**
     * The lines below the grid down to the first gap as high as a line, or to the text of another grid.
     *
     * @param list<LayoutLine> $lines
     * @param list<DrawnGrid>  $otherGrids
     *
     * @return list<LayoutLine>
     */
    private static function collectTextDirectlyBelow(DrawnGrid $grid, array $lines, array $otherGrids): array
    {
        $linesBelow = array_filter($lines, static fn(LayoutLine $line): bool => $line->top + $line->height / 2 > $grid->bottom() && $line->right > $grid->left() && $line->left < $grid->right());
        usort($linesBelow, static fn(LayoutLine $a, LayoutLine $b): int => $a->top <=> $b->top);
        $textsOfOthers = array_map(static fn(DrawnGrid $other): DrawnGridText => new DrawnGridText($other), $otherGrids);
        $bottom = $grid->bottom();
        $text = [];

        foreach ($linesBelow as $line) {
            if ($line->top - $bottom >= $line->height || array_any($textsOfOthers, static fn(DrawnGridText $other): bool => $other->partByCell($line)['cells'] !== [])) {
                break;
            }

            $text[] = $line;
            $bottom = max($bottom, $line->top + $line->height);
        }

        return $text;
    }

    /**
     * @param list<LayoutLine> $lines
     */
    private static function hasPiecesSideBySide(DrawnGrid $grid, array $lines): bool
    {
        $columnsByLine = array_map(static fn(LayoutLine $line): array => self::findColumnsOfPieces($grid, $line), $lines);

        foreach ($lines as $index => $line) {
            foreach ($lines as $otherIndex => $other) {
                $middle = $other->top + $other->height / 2;
                $isBeside = $middle > $line->top && $middle < $line->top + $line->height;

                if ($isBeside && $columnsByLine[$index] !== [] && array_diff($columnsByLine[$otherIndex], [$columnsByLine[$index][0]]) !== []) {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * @return list<int> the columns of the grid that hold a piece of the line as a whole
     */
    private static function findColumnsOfPieces(DrawnGrid $grid, LayoutLine $line): array
    {
        $columns = [];

        foreach ($line->runs as $run) {
            for ($column = 0; $column < count($grid->columnEdges) - 1; ++$column) {
                if ($run->left >= $grid->columnEdges[$column] && $run->right <= $grid->columnEdges[$column + 1]) {
                    $columns[] = $column;
                }
            }
        }

        return $columns;
    }
}
