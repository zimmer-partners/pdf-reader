<?php

declare(strict_types=1);

namespace PdfReader\Corpus;

/**
 * The printed result of the frame measure: a line per reference page and a summary.
 *
 * @internal Part of the corpus tool, not part of the public API (use CorpusCommand, PdfSource and its loaders).
 */
final class FrameMeasureReport
{
    private const string COLUMN_SEPARATOR = '  ';
    private const array HEADER = ['document', 'page', 'expected', 'measured'];
    private const string WRONG_MARK = ' *';

    /**
     * @param list<FrameScore> $scores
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

        $total = count($scores);

        return $this->alignedLines($rows) . sprintf(
            "summary: pages right: %d/%d; frames %d/%d, headers %d/%d, footers %d/%d, footnotes %d/%d\n",
            $this->count($scores, static fn(FrameScore $score): bool => $score->isRight),
            $total,
            $this->count($scores, static fn(FrameScore $score): bool => $score->isFrameRight),
            $total,
            $this->count($scores, static fn(FrameScore $score): bool => $score->isHeaderRight),
            $total,
            $this->count($scores, static fn(FrameScore $score): bool => $score->isFooterRight),
            $total,
            $this->count($scores, static fn(FrameScore $score): bool => $score->isFootnotesRight),
            $total,
        );
    }

    /**
     * @param list<FrameScore>                $scores
     * @param \Closure(FrameScore): bool      $isCounted
     */
    private function count(array $scores, \Closure $isCounted): int
    {
        return count(array_filter($scores, $isCounted));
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
