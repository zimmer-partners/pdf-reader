<?php

declare(strict_types=1);

namespace PdfReader\Render;

use PdfReader\Document\CellAlignment;
use PdfReader\Document\TableRow;
use PdfReader\Document\TextBlock;

/**
 * Writes a table as rows of aligned columns, two spaces between the columns: a cell is padded to the width of its
 * column, on the left where the cell is right-aligned. The line breaks of a cell become " / ". A line of hyphens
 * separates the header rows at the top from the rows below them. A cell with a colspan stands in its first column and
 * covers the columns after it; where its text is wider than the columns it covers, the last of them grows. A cell with a
 * rowspan stands in its first row, the cells below it are empty.
 *
 * @internal Helper of the plain text renderer, not part of the public API.
 */
final readonly class PlainTextTableWriter
{
    private const COLUMN_SEPARATOR = '  ';
    private const LINE_BREAK_IN_CELL = ' / ';

    public function buildAlignedRows(TextBlock $table, PlainTextInline $inline): string
    {
        $texts = $this->readCellTexts($table, $inline);
        $widths = $this->measureColumnWidths($table, $texts);
        $lines = [];

        foreach ($table->rows as $position => $row) {
            $lines[] = rtrim($this->buildLine($table, $position, $texts[$position], $widths));

            $isLastOfLeadingHeader = $row->header && isset($table->rows[$position + 1]) && !$table->rows[$position + 1]->header;
            if ($isLastOfLeadingHeader && $this->isLeadingHeader($table, $position)) {
                $lines[] = str_repeat('-', max(1, $this->measureSpan($widths, 0, count($widths) - 1)));
            }
        }

        return implode("\n", $lines);
    }

    /**
     * @return list<list<string>> the text of every cell, by row and column
     */
    private function readCellTexts(TextBlock $table, PlainTextInline $inline): array
    {
        $texts = [];

        foreach ($table->rows as $row) {
            $texts[] = array_map(
                static fn($cell): string => (string) preg_replace('/\s*\n\s*/u', self::LINE_BREAK_IN_CELL, trim(str_replace("\t", ' ', $inline->format($cell->text, $cell->spans)))),
                $row->cells,
            );
        }

        return $texts;
    }

    /**
     * @param list<list<string>> $texts
     *
     * @return array<int, int> the width of every column
     */
    private function measureColumnWidths(TextBlock $table, array $texts): array
    {
        $widths = array_fill(0, max([0, ...array_map(static fn(TableRow $row): int => count($row->cells), $table->rows)]), 0);

        foreach ($table->rows as $position => $row) {
            foreach ($row->cells as $column => $cell) {
                $widths[$column] = max($widths[$column], $cell->colspan === 1 ? DisplayWidth::of($texts[$position][$column]) : 0);
            }
        }

        foreach ($table->rows as $position => $row) {
            foreach ($row->cells as $column => $cell) {
                if ($cell->colspan > 1) {
                    $widths = $this->widenLastCoveredColumn($widths, $column, $cell->colspan, DisplayWidth::of($texts[$position][$column]));
                }
            }
        }

        return $widths;
    }

    /**
     * @param array<int, int> $widths
     *
     * @return array<int, int>
     */
    private function widenLastCoveredColumn(array $widths, int $firstColumn, int $colspan, int $textWidth): array
    {
        $lastColumn = min($firstColumn + $colspan - 1, count($widths) - 1);
        $widths[$lastColumn] += max(0, $textWidth - $this->measureSpan($widths, $firstColumn, $lastColumn));

        return $widths;
    }

    /**
     * @param array<int, int> $widths
     */
    private function measureSpan(array $widths, int $firstColumn, int $lastColumn): int
    {
        return array_sum(array_slice($widths, $firstColumn, $lastColumn - $firstColumn + 1)) + strlen(self::COLUMN_SEPARATOR) * ($lastColumn - $firstColumn);
    }

    /**
     * @param list<string> $texts
     * @param array<int, int> $widths
     */
    private function buildLine(TextBlock $table, int $rowPosition, array $texts, array $widths): string
    {
        $cells = [];
        $coveredCount = 0;

        foreach ($table->rows[$rowPosition]->cells as $column => $cell) {
            if ($coveredCount > 0) {
                --$coveredCount;

                continue;
            }

            $coveredCount = $cell->colspan - 1;
            $lastColumn = min($column + $cell->colspan - 1, count($widths) - 1);
            $padding = str_repeat(' ', max(0, $this->measureSpan($widths, $column, $lastColumn) - DisplayWidth::of($texts[$column])));
            $cells[] = $cell->alignment === CellAlignment::Right ? $padding . $texts[$column] : $texts[$column] . $padding;
        }

        return implode(self::COLUMN_SEPARATOR, $cells);
    }

    private function isLeadingHeader(TextBlock $table, int $position): bool
    {
        foreach (array_slice($table->rows, 0, $position + 1) as $row) {
            if (!$row->header) {
                return false;
            }
        }

        return true;
    }
}
