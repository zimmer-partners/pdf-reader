<?php

declare(strict_types=1);

namespace PdfReader\Render;

use PdfReader\Document\CellAlignment;
use PdfReader\Document\TableCell;
use PdfReader\Document\TextBlock;

/**
 * Writes a table block as an HTML table in a region that scrolls sideways when the table is wider than the text column
 * (the page itself never does); the region is focusable, so it scrolls with the keyboard, too, and named by its number
 * ("Tabelle 2"). The header rows go into <thead>; the cell at the row header column of every other row labels its row
 * (a row header), unless it is empty. A table of texts (a synopsis, parallel texts in two languages, a box of challenges
 * and measures) has no row headers (the model says so: rowHeaderColumn is null); a header cell with a colspan covers the
 * cells after it. Line breaks in a cell become <br>. Alignment, emphasis and indentation are classes, the look lives in
 * the stylesheet.
 *
 * @internal Helper of the HTML renderer, not part of the public API.
 */
final readonly class HtmlTableWriter
{
    public function __construct(
        private string $classPrefix,
        private Labels $labels,
    ) {}

    /**
     * @param int $tableNumber the number of the table in the document, from 1
     */
    public function buildScrollableTable(TextBlock $table, int $tableNumber, InlineTextFormatter $formatter): string
    {
        $head = '';
        $body = '';

        foreach (array_keys($table->rows) as $rowPosition) {
            $rowHtml = '<tr>' . $this->buildCellsOfRow($table, $rowPosition, $formatter) . '</tr>';

            if ($table->rows[$rowPosition]->header) {
                $head .= $rowHtml;
            } else {
                $body .= $rowHtml;
            }
        }

        return '<div class="' . $this->classPrefix . 'table-scroll" role="region" tabindex="0" aria-label="' . Html::escape($this->labels->nameTable($tableNumber)) . '"><table class="' . $this->classPrefix . 'data-table">'
            . ($head === '' ? '' : '<thead>' . $head . '</thead>')
            . '<tbody>' . $body . '</tbody></table></div>';
    }

    /**
     * The cells of one row; a cell that a colspan covers is not written, but still counts as a column.
     */
    private function buildCellsOfRow(TextBlock $table, int $rowPosition, InlineTextFormatter $formatter): string
    {
        $cells = '';
        $coveredCount = 0;

        foreach ($table->rows[$rowPosition]->cells as $column => $cell) {
            if ($coveredCount > 0) {
                --$coveredCount;

                continue;
            }

            $coveredCount = $cell->colspan - 1;
            $cells .= $this->buildCell($table, $rowPosition, $column, $formatter);
        }

        return $cells;
    }

    private function buildCell(TextBlock $table, int $rowPosition, int $column, InlineTextFormatter $formatter): string
    {
        $row = $table->rows[$rowPosition];
        $cell = $row->cells[$column];
        $content = str_replace("\n", '<br>', $formatter->format($cell->text, $cell->spans));
        $span = $cell->colspan > 1 ? ' colspan="' . $cell->colspan . '"' : '';

        return match (true) {
            $row->header && $cell->colspan > 1 => '<th scope="colgroup"' . $span . $this->buildClassAttribute($cell) . '>' . $content . '</th>',
            $row->header => '<th scope="col"' . $this->buildClassAttribute($cell, $this->isHeaderOverValues($table, $column)) . '>' . $content . '</th>',
            $column === $table->rowHeaderColumn && !$cell->isEmpty() => '<th scope="row"' . $this->buildClassAttribute($cell) . '>' . $content . '</th>',
            default => '<td' . $span . $this->buildClassAttribute($cell) . '>' . $content . '</td>',
        };
    }

    /**
     * Amounts, percentages and years stand right-aligned in their cells, so their header does, too.
     */
    private function isHeaderOverValues(TextBlock $table, int $column): bool
    {
        return ($table->columnKinds[$column] ?? null)?->holdsValues() === true;
    }

    private function buildClassAttribute(TableCell $cell, bool $shouldAlignRight = false): string
    {
        $classes = array_filter([
            $cell->indent > 0 ? $this->classPrefix . 'indent-' . $cell->indent : '',
            $shouldAlignRight || $cell->alignment === CellAlignment::Right ? $this->classPrefix . 'cell-right' : '',
            $cell->bold ? $this->classPrefix . 'cell-bold' : '',
            $cell->italic ? $this->classPrefix . 'cell-italic' : '',
        ], static fn(string $class): bool => $class !== '');

        return $classes === [] ? '' : ' class="' . implode(' ', $classes) . '"';
    }
}
