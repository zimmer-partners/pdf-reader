<?php

declare(strict_types=1);

namespace PdfReader\Structure;

use PdfReader\Document\TableCell;
use PdfReader\Document\TableRow;
use PdfReader\Layout\DrawnGrid;
use PdfReader\Layout\DrawnGridCell;
use PdfReader\Layout\LayoutLine;
use PdfReader\Layout\LayoutRun;

/**
 * Cuts the lines in a drawn grid into the rows and cells that the drawing shows, and into the rows and columns that the
 * text shows where the drawing leaves them out (RowsOfTheText, ColumnsOfTheText). The lines of a cell are joined as in
 * every table of text cells (TextCellRows), with a line break where a paragraph starts (ParagraphsInCells); those that stand
 * beside each other are one line, written from left to right.
 * A cell over several rows or columns is one cell with a rowspan or a colspan; the cells it covers stay in their rows,
 * empty.
 *
 * Rows and columns without text of their own are left out, and the spans across them get shorter: the bars of a project
 * plan and the empty rows of a form draw such ones. Where only cells over several of them have text, one stays for them.
 *
 * The first row is the header row by the rule of the text cells (TextCellHeaderRow). A header cell over several rows
 * makes them header rows too when each of them fulfils that rule; else its span ends with the header row.
 *
 * The numbers of notes beside the grid are a last column of their own (ReferenceColumn) and change nothing else: each stands
 * in the row of the text on its line.
 *
 * @internal Helper of DrawnGridTableDetector, not part of the public API.
 */
final class DrawnGridRows
{
    /** Pieces of one line of a cell share their whole height, lines that stand under each other up to 0.3 of it (0.6 on p. 136 of jorf). */
    private const MIN_COMMON_SHARE_OF_HEIGHT = 0.5;

    /**
     * @param DrawnGrid             $grid       in the positions of the lines
     * @param list<LayoutLine>      $lines      those with a piece of text in a cell of the grid
     * @param list<list<LayoutRun>> $references the numbers of notes beside the grid by the index of their line, which has text
     *                                          in a cell of one row
     *
     * @return non-empty-list<TableRow>|null null when no line has text in a cell
     */
    public static function of(DrawnGrid $grid, array $lines, array $references = []): ?array
    {
        $grid = ColumnsOfTheText::addTo(RowsOfTheText::addTo($grid, $lines), $lines);
        $partedLines = self::partLinesByCell($grid, $lines);

        if ($partedLines === []) {
            return null;
        }

        $cells = self::buildCells($grid, $partedLines);
        $rowStretches = [];
        $columnStretches = [];

        foreach (array_keys($cells) as $position) {
            $gridCell = $grid->cells[$position];
            $rowStretches[] = [$gridCell->firstRow, $gridCell->rowCount];
            $columnStretches[] = [$gridCell->firstColumn, $gridCell->columnCount];
        }

        $gridRows = self::findPlacesWithText($rowStretches);
        $rows = self::markHeaderRows(self::placeCells($grid, $cells, $gridRows, self::findPlacesWithText($columnStretches)));

        return ReferenceColumn::appendReferenceColumn($rows, self::collectReferencesByRow($grid, $gridRows, $lines, $references), []);
    }

    /**
     * @param non-empty-list<int>   $gridRows   the rows of the grid that the table keeps
     * @param list<LayoutLine>      $lines
     * @param list<list<LayoutRun>> $references by the index of their line
     *
     * @return array<int, non-empty-list<string>> by the row of the table
     */
    private static function collectReferencesByRow(DrawnGrid $grid, array $gridRows, array $lines, array $references): array
    {
        $text = new DrawnGridText($grid);
        $referencesByRow = [];

        foreach (array_filter($references) as $index => $runs) {
            $cells = array_intersect_key($grid->cells, $text->partByCell($lines[$index])['cells']);
            $cell = array_find($cells, static fn(DrawnGridCell $cell): bool => $cell->rowCount === 1);
            $row = $cell === null ? false : array_search($cell->firstRow, $gridRows, true);

            if ($row === false) {
                throw new \LogicException('A number of a note stands beside no row of the grid.');
            }

            $referencesByRow[$row] = [...$referencesByRow[$row] ?? [], ...array_column($runs, 'text')];
        }

        return $referencesByRow;
    }

    /**
     * @param list<LayoutLine> $lines
     *
     * @return list<array{top: float, height: float, columns: non-empty-array<int, non-empty-list<LayoutRun>>}> the pieces
     *         of each line by the position of their cell; without the lines outside every cell
     */
    private static function partLinesByCell(DrawnGrid $grid, array $lines): array
    {
        $text = new DrawnGridText($grid);
        $partedLines = [];

        foreach ($lines as $line) {
            $pieces = $text->partByCell($line)['cells'];

            if ($pieces !== []) {
                $partedLines[] = ['top' => $line->top, 'height' => $line->height, 'columns' => $pieces];
            }
        }

        return $partedLines;
    }

    /**
     * @param non-empty-list<array{top: float, height: float, columns: non-empty-array<int, non-empty-list<LayoutRun>>}> $partedLines
     *
     * @return non-empty-array<int, TableCell> by the position of the cell in the grid
     */
    private static function buildCells(DrawnGrid $grid, array $partedLines): array
    {
        $textCells = new TextCellRows(new LineJoiner());
        $pitch = $textCells->findLinePitch($partedLines);
        $linesByCell = [];

        foreach ($partedLines as $line) {
            foreach ($line['columns'] as $position => $runs) {
                $cellLine = ['top' => $line['top'], 'height' => $line['height'], 'runs' => $runs];
                $linesBefore = $linesByCell[$position] ?? [];
                $lineBefore = array_pop($linesBefore);
                $linesByCell[$position] = $lineBefore === null ? [$cellLine] : [...$linesBefore, ...self::joinIfSideBySide($lineBefore, $cellLine)];
            }
        }

        $starts = self::findParagraphStarts($grid, $linesByCell);
        $cells = [];

        foreach ($linesByCell as $position => $cellLines) {
            $cells[$position] = $textCells->buildCell($cellLines, $pitch, $starts[$position]);
        }

        return $cells;
    }

    /**
     * @param non-empty-array<int, non-empty-list<array{top: float, height: float, runs: non-empty-list<LayoutRun>}>> $linesByCell
     *
     * @return array<int, array<int, true>> see ParagraphsInCells::findStarts()
     */
    private static function findParagraphStarts(DrawnGrid $grid, array $linesByCell): array
    {
        $gridCells = array_intersect_key($grid->cells, $linesByCell);
        $columnsOfCell = array_map(static fn(DrawnGridCell $cell): string => $cell->firstColumn . '+' . $cell->columnCount, $gridCells);
        $firstColumns = array_column($gridCells, 'firstColumn');
        $namesOfRows = array_keys(array_filter($gridCells, static fn(DrawnGridCell $cell): bool => array_all($firstColumns, static fn(int $column): bool => $column >= $cell->firstColumn)));
        $asLine = static fn(array $cellLine): LayoutLine => RestOfALine::of(new LayoutLine('', $cellLine['runs'][0]->fontSize, $cellLine['runs'][0]->bold, $cellLine['top'], 0.0, 0.0, $cellLine['height'], []), $cellLine['runs']);

        return ParagraphsInCells::findStarts(array_map(static fn(array $cellLines): array => array_map($asLine, $cellLines), $linesByCell), $columnsOfCell, $namesOfRows);
    }

    /**
     * pdftohtml gives a sign of another font a place of its own, a pixel lower than the text around it, and the layout then
     * has two lines: "5  h < 7" and "≤". The heights of lines that are set close to each other overlap a little too, but
     * those stand one under the other. A piece beside the text and not in a gap of it is the next line, unless both have
     * most of their height in common.
     *
     * @param array{top: float, height: float, runs: non-empty-list<LayoutRun>} $line
     * @param array{top: float, height: float, runs: non-empty-list<LayoutRun>} $next
     *
     * @return non-empty-list<array{top: float, height: float, runs: non-empty-list<LayoutRun>}>
     */
    private static function joinIfSideBySide(array $line, array $next): array
    {
        $commonHeight = min($line['top'] + $line['height'], $next['top'] + $next['height']) - max($line['top'], $next['top']);
        $isAtTheSameHeight = $commonHeight >= self::MIN_COMMON_SHARE_OF_HEIGHT * min($line['height'], $next['height'])
            || ($commonHeight > 0.0 && self::standsBetweenRunsOf($line['runs'], $next['runs']));

        if (!$isAtTheSameHeight || self::isOneOverTheOther($line['runs'], $next['runs'])) {
            return [$line, $next];
        }

        $runs = [...$line['runs'], ...$next['runs']];
        usort($runs, static fn(LayoutRun $a, LayoutRun $b): int => $a->left <=> $b->left);

        return [['top' => $line['top'], 'height' => $line['height'], 'runs' => $runs]];
    }

    /**
     * @param non-empty-list<LayoutRun> $runs   from left to right
     * @param non-empty-list<LayoutRun> $pieces from left to right
     */
    private static function standsBetweenRunsOf(array $runs, array $pieces): bool
    {
        return $runs[0]->left < $pieces[0]->left && $runs[array_key_last($runs)]->right > $pieces[array_key_last($pieces)]->right;
    }

    /**
     * @param non-empty-list<LayoutRun> $runs
     * @param non-empty-list<LayoutRun> $others
     */
    private static function isOneOverTheOther(array $runs, array $others): bool
    {
        $holdsTheMiddleOf = static fn(LayoutRun $run, LayoutRun $other): bool => $run->left < ($other->left + $other->right) / 2 && $run->right > ($other->left + $other->right) / 2;

        return array_any($runs, static fn(LayoutRun $run): bool => array_any(
            $others,
            static fn(LayoutRun $other): bool => $holdsTheMiddleOf($run, $other) || $holdsTheMiddleOf($other, $run),
        ));
    }

    /**
     * The rows (or the columns) that the table keeps: those with text in a cell of their own, and the last one of a cell
     * with text over several of them that no kept one lies under. In the order of their ends a cell comes after all those
     * that lie within its rows.
     *
     * @param non-empty-list<array{int, int}> $stretches first row and number of rows (or columns) of each cell with text
     *
     * @return non-empty-list<int> ascending
     */
    private static function findPlacesWithText(array $stretches): array
    {
        usort($stretches, static fn(array $a, array $b): int => $a[0] + $a[1] <=> $b[0] + $b[1]);
        $kept = [$stretches[0][0] + $stretches[0][1] - 1];

        foreach ($stretches as [$first, $count]) {
            if (!array_any($kept, static fn(int $place): bool => $place >= $first && $place < $first + $count)) {
                $kept[] = $first + $count - 1;
            }
        }

        return $kept;
    }

    /**
     * @param non-empty-array<int, TableCell> $cells   those with text, by their position in the grid
     * @param non-empty-list<int>             $rows    of the grid that the table keeps
     * @param non-empty-list<int>             $columns of the grid that the table keeps
     *
     * @return non-empty-list<non-empty-list<TableCell>>
     */
    private static function placeCells(DrawnGrid $grid, array $cells, array $rows, array $columns): array
    {
        $placed = [];

        foreach ($grid->cells as $position => $gridCell) {
            $ownRows = self::findKeptWithin($rows, $gridCell->firstRow, $gridCell->rowCount);
            $ownColumns = self::findKeptWithin($columns, $gridCell->firstColumn, $gridCell->columnCount);

            if ($ownRows !== [] && $ownColumns !== []) {
                $placed[$ownRows[0]][$ownColumns[0]] = self::withSpans($cells[$position] ?? new TableCell(''), count($ownRows), count($ownColumns));
            }
        }

        return array_map(
            static fn(int $row): array => array_map(static fn(int $column): TableCell => $placed[$row][$column] ?? new TableCell(''), $columns),
            $rows,
        );
    }

    /**
     * @param non-empty-list<int> $kept
     *
     * @return list<int> the kept rows (or columns) of a cell
     */
    private static function findKeptWithin(array $kept, int $first, int $count): array
    {
        return array_values(array_filter($kept, static fn(int $place): bool => $place >= $first && $place < $first + $count));
    }

    private static function withSpans(TableCell $cell, int $rowspan, int $colspan): TableCell
    {
        return new TableCell($cell->text, bold: $cell->bold, italic: $cell->italic, colspan: $colspan, rowspan: $rowspan);
    }

    /**
     * @param non-empty-list<non-empty-list<TableCell>> $rows
     *
     * @return non-empty-list<TableRow>
     */
    private static function markHeaderRows(array $rows): array
    {
        $headerRows = self::countHeaderRows($rows);
        $tableRows = [];

        foreach ($rows as $index => $cells) {
            if ($index < $headerRows) {
                $cells = array_map(static fn(TableCell $cell): TableCell => self::withSpans($cell, min($cell->rowspan, $headerRows - $index), $cell->colspan), $cells);
            }

            $tableRows[] = new TableRow($cells, $index < $headerRows);
        }

        return $tableRows;
    }

    /**
     * @param non-empty-list<non-empty-list<TableCell>> $rows
     */
    private static function countHeaderRows(array $rows): int
    {
        if (!TextCellHeaderRow::isHeaderRow($rows[0], $rows[1] ?? [])) {
            return 0;
        }

        $spanned = max(array_map(static fn(TableCell $cell): int => $cell->rowspan, $rows[0]));

        for ($index = 1; $index < $spanned; ++$index) {
            if (!TextCellHeaderRow::isHeaderRow($rows[$index], $rows[$index + 1] ?? [])) {
                return 1;
            }
        }

        return $spanned;
    }
}
