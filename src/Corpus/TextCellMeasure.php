<?php

declare(strict_types=1);

namespace PdfReader\Corpus;

/**
 * Scores a reference page against the tables of its document (`<id>.tables.json`, see TableJsonFormatter). The table of a
 * reference is the table of the document that has most of the reference's cells as a start of one of its cells, wherever
 * they are; it is right when it has the rows and columns of the reference and every cell starts with the words of the
 * reference (a cell of the reference without words must be empty). A page without a table is right when no cell of any
 * table starts with an anchor of the reference. Whitespace and footnote markers `{^3}` do not matter.
 *
 * @internal Part of the corpus tool, not part of the public API (use CorpusCommand, PdfSource and its loaders).
 */
final class TextCellMeasure
{
    private const string NO_TABLE = 'no table';
    private const string TABLE_FOUND = 'table found';
    private const string FOOTNOTE_MARKER_PATTERN = '/\{\^\d+\}/';
    private const string WHITESPACE_PATTERN = '/\s+/u';

    /**
     * @param list<list<list<string>>> $tables the tables of the document as grids of cell texts
     */
    public function score(TextCellReference $reference, array $tables): TextCellScore
    {
        if ($reference->rowCount === null || $reference->columnCount === null) {
            return $this->scoreWithoutTable($reference, $tables);
        }

        $grid = $this->tableOfMostCells($reference, $tables);

        if ($grid === null) {
            return new TextCellScore($reference, self::NO_TABLE, false, false, false, 0, $reference->rowCount * $reference->columnCount);
        }

        $rowCount = count($grid);
        $columnCount = count($grid[0] ?? []);
        $totalCells = $reference->rowCount * $reference->columnCount;
        $rightCells = $this->countRightCells($reference, $grid);
        $isShapeRight = $rowCount === $reference->rowCount && $columnCount === $reference->columnCount;

        return new TextCellScore(
            $reference,
            sprintf('%dx%d cells %d/%d', $rowCount, $columnCount, $rightCells, $totalCells),
            $isShapeRight && $rightCells === $totalCells,
            true,
            $isShapeRight,
            $rightCells,
            $totalCells,
        );
    }

    /**
     * @param list<list<list<string>>> $tables
     */
    private function scoreWithoutTable(TextCellReference $reference, array $tables): TextCellScore
    {
        $isAnchorStartingACell = false;

        foreach ($tables as $grid) {
            if ($this->countAnchorsStartingACell($reference, $grid) > 0) {
                $isAnchorStartingACell = true;
            }
        }

        return new TextCellScore($reference, $isAnchorStartingACell ? self::TABLE_FOUND : self::NO_TABLE, !$isAnchorStartingACell, false, false, 0, 0);
    }

    /**
     * @param list<list<list<string>>> $tables
     *
     * @return list<list<string>>|null null when no table has a cell that starts with a word group of the reference
     */
    private function tableOfMostCells(TextCellReference $reference, array $tables): ?array
    {
        $best = null;
        $bestCount = 0;

        foreach ($tables as $grid) {
            $count = $this->countAnchorsStartingACell($reference, $grid);

            if ($count > $bestCount) {
                $best = $grid;
                $bestCount = $count;
            }
        }

        return $best;
    }

    /**
     * @param list<list<string>> $grid
     */
    private function countAnchorsStartingACell(TextCellReference $reference, array $grid): int
    {
        $cells = array_map($this->normalise(...), array_merge(...$grid ?: [[]]));
        $count = 0;

        foreach ($reference->anchors() as $anchor) {
            foreach ($cells as $cell) {
                if (str_starts_with($cell, $this->normalise($anchor))) {
                    ++$count;

                    break;
                }
            }
        }

        return $count;
    }

    /**
     * @param list<list<string>> $grid
     */
    private function countRightCells(TextCellReference $reference, array $grid): int
    {
        $count = 0;

        foreach ($reference->rows as $rowIndex => $anchors) {
            foreach ($anchors as $columnIndex => $anchor) {
                $cell = isset($grid[$rowIndex][$columnIndex]) ? $this->normalise($grid[$rowIndex][$columnIndex]) : null;
                $isRight = $cell !== null && ($anchor === '' ? $cell === '' : str_starts_with($cell, $this->normalise($anchor)));

                if ($isRight) {
                    ++$count;
                }
            }
        }

        return $count;
    }

    private function normalise(string $text): string
    {
        $withoutMarkers = (string) preg_replace(self::FOOTNOTE_MARKER_PATTERN, '', $text);

        return trim((string) preg_replace(self::WHITESPACE_PATTERN, ' ', $withoutMarkers));
    }
}
