<?php

declare(strict_types=1);

namespace PdfReader\Corpus;

/**
 * The printed result of the measure of figures: a line per reference page that is wrong (its figure hint does not count
 * what the reference says) or was not measured, and a summary per case and in all. The summary counts measured pages
 * only.
 *
 * @internal Part of the corpus tool, not part of the public API (use CorpusCommand, PdfSource and its loaders).
 */
final class FigureMeasureReport
{
    private const string COLUMN_SEPARATOR = '  ';
    private const array HEADER = ['document', 'page', 'case', 'expected', 'measured'];
    private const string NOT_MEASURED = 'not measured';
    private const string ALL = 'all';

    /**
     * @param list<FigureScore> $scores
     */
    public function render(array $scores): string
    {
        $rows = [self::HEADER];

        foreach ($scores as $score) {
            if ($score->hasRightCount()) {
                continue;
            }

            $rows[] = [
                $score->reference->documentId,
                (string) $score->reference->pdfPage,
                $score->reference->case,
                sprintf('figures %d', $score->reference->figures),
                $this->describeMeasured($score),
            ];
        }

        return $this->alignedLines($rows) . $this->summaryOf($scores);
    }

    private function describeMeasured(FigureScore $score): string
    {
        if (!$score->isMeasured) {
            return self::NOT_MEASURED;
        }

        $figures = sprintf('figures %d', $score->figuresHinted);

        return $score->graphicsHinted > 0 ? sprintf('%s, graphics %d', $figures, $score->graphicsHinted) : $figures;
    }

    /**
     * @param list<FigureScore> $scores
     */
    private function summaryOf(array $scores): string
    {
        $measured = array_values(array_filter($scores, static fn(FigureScore $score): bool => $score->isMeasured));
        $text = "summary:\n";

        foreach (FigureReferenceSet::CASES as $case) {
            $ofTheCase = array_values(array_filter($measured, static fn(FigureScore $score): bool => $score->reference->case === $case));

            if ($ofTheCase !== []) {
                $text .= $this->totalsOf($case, $ofTheCase);
            }
        }

        return $text . $this->totalsOf(self::ALL, $measured);
    }

    /**
     * @param list<FigureScore> $scores measured pages only
     */
    private function totalsOf(string $name, array $scores): string
    {
        $count = static fn(\Closure $condition): int => count(array_filter($scores, $condition));
        $isMissed = static fn(FigureScore $score): bool => $score->reference->figures > 0 && $score->figuresHinted === 0;

        return sprintf(
            "%s: pages %d, presence right %d, count right %d, figure without a figure hint %d, a graphic hint instead %d, figure hint without a figure %d\n",
            $name,
            count($scores),
            $count(static fn(FigureScore $score): bool => $score->hasRightPresence()),
            $count(static fn(FigureScore $score): bool => $score->hasRightCount()),
            $count($isMissed),
            $count(static fn(FigureScore $score): bool => $isMissed($score) && $score->graphicsHinted > 0),
            $count(static fn(FigureScore $score): bool => $score->reference->figures === 0 && $score->figuresHinted > 0),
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
