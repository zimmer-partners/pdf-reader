<?php

declare(strict_types=1);

namespace PdfReader\Corpus;

/**
 * The printed result of the column measure: a line per reference page and a summary.
 *
 * @internal Part of the corpus tool, not part of the public API (use CorpusCommand, PdfSource and its loaders).
 */
final class ColumnMeasureReport
{
    private const string COLUMN_SEPARATOR = '  ';
    private const array HEADER = ['document', 'page', 'expected', 'measured', 'splitter'];
    private const string WRONG_MARK = ' *';

    /**
     * @param list<ColumnScore> $scores
     */
    public function render(array $scores): string
    {
        $rows = [self::HEADER];

        foreach ($scores as $score) {
            $rows[] = [
                $score->reference->documentId,
                (string) $score->reference->pdfPage,
                $score->reference->label,
                $score->measured . ($score->analysisRight ? '' : self::WRONG_MARK),
                $score->splitterColumns . ($score->splitterRight ? '' : self::WRONG_MARK),
            ];
        }

        return $this->alignedLines($rows) . 'summary: ' . $this->summary($scores) . "\n";
    }

    /**
     * @param array<string, int> $unclearByDocument document id => number of unclear regions of the snapshot
     */
    public function renderUnclearRegions(array $unclearByDocument): string
    {
        $parts = [];

        foreach ($unclearByDocument as $document => $count) {
            if ($count > 0) {
                $parts[] = $document . ' ' . $count;
            }
        }

        return sprintf("unclear regions: %d%s\n", array_sum($unclearByDocument), $parts === [] ? '' : ' (' . implode(', ', $parts) . ')');
    }

    /**
     * @param list<ColumnScore> $scores
     */
    private function summary(array $scores): string
    {
        $total = count($scores);
        $analysis = count(array_filter($scores, static fn(ColumnScore $score): bool => $score->analysisRight));
        $splitter = count(array_filter($scores, static fn(ColumnScore $score): bool => $score->splitterRight));

        return sprintf('pages right: analysis %d/%d, splitter %d/%d', $analysis, $total, $splitter, $total);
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
