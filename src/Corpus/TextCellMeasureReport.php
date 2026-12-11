<?php

declare(strict_types=1);

namespace PdfReader\Corpus;

/**
 * The printed result of the text cell measure: a line per reference page and a summary.
 *
 * @internal Part of the corpus tool, not part of the public API (use CorpusCommand, PdfSource and its loaders).
 */
final class TextCellMeasureReport
{
    private const string COLUMN_SEPARATOR = '  ';
    private const array HEADER = ['document', 'page', 'expected', 'measured'];
    private const string WRONG_MARK = ' *';

    /**
     * @param list<TextCellScore> $scores
     */
    public function render(array $scores): string
    {
        $rows = [self::HEADER];

        foreach ($scores as $score) {
            $rows[] = [
                $score->reference->documentId,
                (string) $score->reference->pdfPage,
                $score->reference->label,
                $score->measured . ($score->isRight ? '' : self::WRONG_MARK),
            ];
        }

        $withTable = array_filter($scores, static fn(TextCellScore $score): bool => $score->reference->rowCount !== null);

        return $this->alignedLines($rows) . sprintf(
            "summary: pages right: %d/%d; tables found %d/%d, shapes %d/%d, cells right %d/%d\n",
            count(array_filter($scores, static fn(TextCellScore $score): bool => $score->isRight)),
            count($scores),
            count(array_filter($withTable, static fn(TextCellScore $score): bool => $score->isTableFound)),
            count($withTable),
            count(array_filter($withTable, static fn(TextCellScore $score): bool => $score->isShapeRight)),
            count($withTable),
            array_sum(array_map(static fn(TextCellScore $score): int => $score->rightCells, $scores)),
            array_sum(array_map(static fn(TextCellScore $score): int => $score->totalCells, $scores)),
        );
    }

    /**
     * @param non-empty-list<list<string>> $rows
     */
    private function alignedLines(array $rows): string
    {
        $last = count($rows[0]) - 1;
        $widths = [];

        foreach (array_keys($rows[0]) as $column) {
            $widths[$column] = max(array_map(static fn(array $row): int => strlen($row[$column]), $rows));
        }

        $text = '';

        foreach ($rows as $row) {
            $cells = [];

            foreach ($row as $column => $cell) {
                $cells[] = $column === $last ? $cell : str_pad($cell, $widths[$column]);
            }

            $text .= implode(self::COLUMN_SEPARATOR, $cells) . "\n";
        }

        return $text;
    }
}
