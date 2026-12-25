<?php

declare(strict_types=1);

namespace PdfReader\Corpus;

/**
 * The printed result of the measure of losses: a line per reference page and a summary with the pages right in total
 * and per case. The pages of an observed case (LossReferenceSet::OBSERVED_CASES) stand apart in the summary and count
 * for no figure of the pages right. A page that was not measured counts for no figure and is named at the end.
 *
 * @internal Part of the corpus tool, not part of the public API (use CorpusCommand, PdfSource and its loaders).
 */
final class LossMeasureReport
{
    private const string COLUMN_SEPARATOR = '  ';
    private const array HEADER = ['document', 'page', 'case', 'expected', 'measured'];
    private const string WRONG_MARK = ' *';
    private const string NOT_MEASURED = 'not measured';
    private const string OBSERVED = 'observed, no target';

    /**
     * @param list<LossScore> $scores
     */
    public function render(array $scores): string
    {
        $rows = [self::HEADER];

        foreach ($scores as $score) {
            $rows[] = [
                $score->reference->documentId,
                (string) $score->reference->pdfPage,
                $score->reference->case,
                $this->describe($score->reference->wordsOut, $score->reference->wordsLost),
                $this->describeMeasured($score),
            ];
        }

        return $this->alignedLines($rows) . $this->summaryOf($scores);
    }

    private function describeMeasured(LossScore $score): string
    {
        if ($score->measuredWordsOut === null || $score->measuredWordsLost === null) {
            return self::NOT_MEASURED;
        }

        return $this->describe($score->measuredWordsOut, $score->measuredWordsLost) . ($score->isRight ? '' : self::WRONG_MARK);
    }

    private function describe(int $wordsOut, int $wordsLost): string
    {
        return $wordsLost === 0 ? sprintf('out %d', $wordsOut) : sprintf('out %d, lost %d', $wordsOut, $wordsLost);
    }

    /**
     * @param list<LossScore> $scores
     */
    private function summaryOf(array $scores): string
    {
        $measured = array_values(array_filter($scores, static fn(LossScore $score): bool => $score->isMeasured));
        $targets = array_values(array_filter($measured, fn(LossScore $score): bool => !$this->isObserved($score)));
        $parts = [sprintf('pages right: %s', $this->rightOf($targets))];
        $cases = [];
        $observedCases = [];

        foreach (LossReferenceSet::CASES as $case) {
            $ofTheCase = array_values(array_filter($measured, static fn(LossScore $score): bool => $score->reference->case === $case));

            if ($ofTheCase === []) {
                continue;
            }

            if (in_array($case, LossReferenceSet::OBSERVED_CASES, true)) {
                $observedCases[] = sprintf('%s %s', $case, $this->rightOf($ofTheCase));
            } else {
                $cases[] = sprintf('%s %s', $case, $this->rightOf($ofTheCase));
            }
        }

        if ($cases !== []) {
            $parts[] = implode(', ', $cases);
        }

        if ($observedCases !== []) {
            $parts[] = sprintf('%s: %s', self::OBSERVED, implode(', ', $observedCases));
        }

        $notMeasured = array_values(array_filter($scores, static fn(LossScore $score): bool => !$score->isMeasured));

        if ($notMeasured !== []) {
            $pages = array_map(static fn(LossScore $score): string => sprintf('%s %d', $score->reference->documentId, $score->reference->pdfPage), $notMeasured);
            $parts[] = sprintf('not measured: %d (%s)', count($notMeasured), implode(', ', $pages));
        }

        return 'summary: ' . implode('; ', $parts) . "\n";
    }

    private function isObserved(LossScore $score): bool
    {
        return in_array($score->reference->case, LossReferenceSet::OBSERVED_CASES, true);
    }

    /**
     * @param list<LossScore> $scores
     */
    private function rightOf(array $scores): string
    {
        return sprintf('%d/%d', count(array_filter($scores, static fn(LossScore $score): bool => $score->isRight)), count($scores));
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
