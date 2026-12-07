<?php

declare(strict_types=1);

namespace PdfReader\Corpus;

/**
 * The printed result of the page number measure: a line per reference page and a summary.
 *
 * @internal Part of the corpus tool, not part of the public API (use CorpusCommand, PdfSource and its loaders).
 */
final class PageMeasureReport
{
    private const string COLUMN_SEPARATOR = '  ';
    private const array HEADER = ['document', 'page', 'expected', 'measured'];
    private const string WRONG_MARK = ' *';

    /**
     * @param list<PageScore> $scores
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

        $right = count(array_filter($scores, static fn(PageScore $score): bool => $score->isRight));

        return $this->alignedLines($rows) . sprintf("summary: pages right: scheme %d/%d\n", $right, count($scores));
    }

    /**
     * @param array<string, int> $linesByDocument document id => number of header and footer lines left in the text
     */
    public function renderLinesLeft(array $linesByDocument): string
    {
        $parts = [];

        foreach ($linesByDocument as $document => $count) {
            if ($count > 0) {
                $parts[] = $document . ' ' . $count;
            }
        }

        return sprintf("header/footer lines left: %d%s\n", array_sum($linesByDocument), $parts === [] ? '' : ' (' . implode(', ', $parts) . ')');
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
