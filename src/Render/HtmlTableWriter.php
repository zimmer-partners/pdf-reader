<?php

declare(strict_types=1);

namespace PdfReader\Render;

use PdfReader\Document\CellAlignment;
use PdfReader\Document\TableCell;
use PdfReader\Document\TableRow;
use PdfReader\Document\TableSpans;
use PdfReader\Document\TextBlock;

/**
 * Writes a table block as an HTML table in a region that scrolls sideways when the table is wider than the text column
 * (the page itself never does); the region is focusable, so it scrolls with the keyboard, too, and named by its number
 * ("Tabelle 2"). The header rows go into <thead>; the cell at the row header column of every other row labels its row
 * (a row header), unless it is empty. A table of texts (a synopsis, parallel texts in two languages, a box of challenges
 * and measures) has no row headers (the model says so: rowHeaderColumn is null); a cell with a colspan or a rowspan is
 * written with it, and the cells it covers are left out. Line breaks in a cell become <br>. Alignment, emphasis and
 * indentation are classes, the look lives in the stylesheet.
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

        foreach ($this->splitIntoRowGroups($table->rows) as $rowGroup) {
            $rowsHtml = $this->buildRowsOfGroup($table, $rowGroup, $formatter);

            if ($rowGroup[0]->header) {
                $head .= $rowsHtml;
            } else {
                $body .= $rowsHtml;
            }
        }

        return '<div class="' . $this->classPrefix . 'table-scroll" role="region" tabindex="0" aria-label="' . Html::escape($this->labels->nameTable($tableNumber)) . '"><table class="' . $this->classPrefix . 'data-table">'
            . ($head === '' ? '' : '<thead>' . $head . '</thead>')
            . '<tbody>' . $body . '</tbody></table></div>';
    }

    /**
     * The header rows and the rows below them apart: HTML ends a rowspan with its <thead> or <tbody>.
     *
     * @param list<TableRow> $rows
     *
     * @return list<non-empty-list<TableRow>>
     */
    private function splitIntoRowGroups(array $rows): array
    {
        $groups = [];
        $group = [];

        foreach ($rows as $row) {
            if ($group !== [] && $row->header !== $group[0]->header) {
                $groups[] = $group;
                $group = [];
            }

            $group[] = $row;
        }

        return $group === [] ? $groups : [...$groups, $group];
    }

    /**
     * A cell that a span covers is not written, but still counts as a column.
     *
     * @param non-empty-list<TableRow> $rowGroup
     */
    private function buildRowsOfGroup(TextBlock $table, array $rowGroup, InlineTextFormatter $formatter): string
    {
        $coveredCells = TableSpans::findCoveredCells($rowGroup);
        $html = '';

        foreach ($rowGroup as $position => $row) {
            $html .= '<tr>';

            foreach (array_diff_key($row->cells, $coveredCells[$position] ?? []) as $column => $cell) {
                $spanAttributes = $this->buildSpanAttributes($cell, count($rowGroup) - $position);
                $html .= $this->buildCell($table, $row, $column, $spanAttributes, $formatter);
            }

            $html .= '</tr>';
        }

        return $html;
    }

    private function buildSpanAttributes(TableCell $cell, int $rowsLeftInGroup): string
    {
        $rowspan = min($cell->rowspan, $rowsLeftInGroup);

        return ($cell->colspan > 1 ? ' colspan="' . $cell->colspan . '"' : '') . ($rowspan > 1 ? ' rowspan="' . $rowspan . '"' : '');
    }

    private function buildCell(TextBlock $table, TableRow $row, int $column, string $spanAttributes, InlineTextFormatter $formatter): string
    {
        $cell = $row->cells[$column];
        $content = str_replace("\n", '<br>', $formatter->format($cell->text, $cell->spans));

        return match (true) {
            $row->header && $cell->colspan > 1 => '<th scope="colgroup"' . $spanAttributes . $this->buildClassAttribute($cell) . '>' . $content . '</th>',
            $row->header => '<th scope="col"' . $spanAttributes . $this->buildClassAttribute($cell, $this->isHeaderOverValues($table, $column)) . '>' . $content . '</th>',
            $column === $table->rowHeaderColumn && !$cell->isEmpty() => '<th scope="row"' . $spanAttributes . $this->buildClassAttribute($cell) . '>' . $content . '</th>',
            default => '<td' . $spanAttributes . $this->buildClassAttribute($cell) . '>' . $content . '</td>',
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
