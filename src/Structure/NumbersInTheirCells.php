<?php

declare(strict_types=1);

namespace PdfReader\Structure;

use PdfReader\Layout\DrawnGrid;
use PdfReader\Layout\LayoutLine;
use PdfReader\Layout\LayoutRun;

/**
 * Puts a number into the column it belongs to. The place of a number that pdftohtml wrote as one piece with the number before
 * it is estimated (FusedCells), and blanks behind it move it to the right, up to the centre of the next cell (405350,
 * page 9). So the first of two numbers in a cell belongs to the cell at its left where it clearly reaches over the side
 * between them and that cell, which lies in one drawn row, has no text on any line.
 *
 * The number ends at this side then. So everything that reads the line finds it in the same cell: the rule for the grid, and
 * the rows and columns of the table.
 *
 * @internal Helper of DrawnGridRule and DrawnGridPage, not part of the public API.
 */
final class NumbersInTheirCells
{
    /**
     * @template TKey of array-key
     *
     * @param DrawnGrid               $grid  in the positions of the lines
     * @param array<TKey, LayoutLine> $lines all of its page that no table has taken
     *
     * @return array<TKey, LayoutLine>
     */
    public static function place(DrawnGrid $grid, array $lines): array
    {
        $text = new DrawnGridText($grid);
        $cellsOfLines = array_map(static fn(LayoutLine $line): array => $text->partByCell($line)['cells'], $lines);
        $cellsWithText = array_replace([], ...array_values($cellsOfLines));
        $placed = $lines;

        foreach ($cellsOfLines as $key => $cells) {
            foreach ($cells as $position => $pieces) {
                $cellAtTheLeft = $text->findCellAtTheLeft($position, $lines[$key]);
                $isFree = $cellAtTheLeft !== null && !isset($cellsWithText[$cellAtTheLeft]) && $grid->cells[$cellAtTheLeft]->rowCount === 1;

                if ($isFree && self::reachesOut($pieces, $grid->boxOf($grid->cells[$position])['left'])) {
                    $placed[$key] = self::endAt($grid->boxOf($grid->cells[$position])['left'], $pieces[0], $placed[$key]);
                }
            }
        }

        return $placed;
    }

    /**
     * @param non-empty-list<LayoutRun> $pieces of a line in a cell
     */
    private static function reachesOut(array $pieces, float $side): bool
    {
        return count($pieces) > 1
            && $side - $pieces[0]->left > RunAcrossCells::MIN_TOLERANCE_IN_PIXELS
            && AmountText::isNumberWithoutLetters($pieces[0]->text) && AmountText::isNumberWithoutLetters($pieces[1]->text);
    }

    private static function endAt(float $side, LayoutRun $number, LayoutLine $line): LayoutLine
    {
        $runs = array_map(static fn(LayoutRun $run): LayoutRun => $run === $number
            ? new LayoutRun($run->text, $run->left, $side, $run->bold, $run->italic, $run->isMarginReference, $run->parts, $run->fontSize)
            : $run, $line->runs);

        return new LayoutLine($line->text, $line->fontSize, $line->bold, $line->top, $line->left, $line->right, $line->height, $runs);
    }
}
