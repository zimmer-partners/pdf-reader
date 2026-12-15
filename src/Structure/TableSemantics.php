<?php

declare(strict_types=1);

namespace PdfReader\Structure;

use PdfReader\Document\BlockKind;
use PdfReader\Document\ColumnKind;
use PdfReader\Document\Document;
use PdfReader\Document\TableCell;
use PdfReader\Document\TableRow;
use PdfReader\Document\TextBlock;
use PdfReader\Profile\Conventions;

/**
 * The last step of the structuring for tables: reads every finished table once and returns it with what the renderers
 * used to guess, the row header column, the kind of every column, the colspan of the spanning labels of a header and the
 * number value of the amount cells. The table readers stay as they are; this works on the plain cell texts.
 *
 * A label of a header row that is followed by empty cells gets a colspan over them when the next header row has a label
 * in every one of those columns. The covered cells stay in the row, empty, so no cell moves and the table stays
 * rectangular.
 *
 * @internal Helper of the structuring, not part of the public API.
 */
final readonly class TableSemantics
{
    private CellValueReader $values;

    public function __construct(private Conventions $conventions = new Conventions())
    {
        $this->values = new CellValueReader($conventions);
    }

    public function document(Document $document): Document
    {
        return new Document($document->title, array_map($this->block(...), $document->blocks));
    }

    public function block(TextBlock $block): TextBlock
    {
        if ($block->kind !== BlockKind::Table) {
            return $block;
        }

        $kinds = ColumnKinds::of($block->rows, $this->conventions);
        $pointIsDecimal = $this->hasDecimalPoint($block->rows, $kinds);
        $rows = [];

        foreach ($block->rows as $index => $row) {
            $rows[] = new TableRow(
                array_map(
                    fn(TableCell $cell, int $column): TableCell => $row->header
                        ? $cell->withSemantics($this->colspanOf($block->rows, $index, $column), null)
                        : $cell->withSemantics(1, $this->isValueColumn($kinds[$column]) ? $this->values->read($cell->text, $pointIsDecimal) : null),
                    $row->cells,
                    array_keys($row->cells),
                ),
                $row->header,
            );
        }

        return $block->withTableSemantics(RowHeaderColumn::of($rows), $kinds, $rows);
    }

    /**
     * One cell that can only be written with a decimal point decides for the whole table: its other points are decimal
     * signs, too.
     *
     * @param list<TableRow>   $rows
     * @param list<ColumnKind> $kinds
     */
    private function hasDecimalPoint(array $rows, array $kinds): bool
    {
        foreach ($rows as $row) {
            foreach ($row->header ? [] : $row->cells as $column => $cell) {
                if ($this->isValueColumn($kinds[$column]) && CellValueReader::hasDecimalPoint($cell->text)) {
                    return true;
                }
            }
        }

        return false;
    }

    private function isValueColumn(ColumnKind $kind): bool
    {
        return $kind === ColumnKind::Amount || $kind === ColumnKind::Percent || $kind === ColumnKind::Year;
    }

    /**
     * @param list<TableRow> $rows
     */
    private function colspanOf(array $rows, int $rowIndex, int $column): int
    {
        $cells = $rows[$rowIndex]->cells;
        $below = $rows[$rowIndex + 1] ?? null;

        if ($below === null || !$below->header || $cells[$column]->isEmpty()) {
            return 1;
        }

        $covered = 0;
        while (isset($cells[$column + $covered + 1]) && $cells[$column + $covered + 1]->isEmpty()) {
            $covered++;
        }

        for ($position = $column; $position <= $column + $covered; $position++) {
            if ($below->cells[$position]->isEmpty()) {
                return 1;
            }
        }

        return $covered + 1;
    }
}
