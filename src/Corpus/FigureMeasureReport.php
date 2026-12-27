<?php

declare(strict_types=1);

namespace PdfReader\Corpus;

/**
 * The printed result of the measure of figures: a line per reference page that is wrong (its figure hint does not count
 * what the reference says) or was not measured, and a summary per case and in all. The summary counts measured pages
 * only; the pages not measured are named in a line at its end.
 *
 * @internal Part of the corpus tool, not part of the public API (use CorpusCommand, PdfSource and its loaders).
 */
final class FigureMeasureReport
{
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

        return AlignedLines::of($rows) . $this->summaryOf($scores);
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

        return $text . $this->totalsOf(self::ALL, $measured) . $this->pagesNotMeasured($scores);
    }

    /**
     * @param list<FigureScore> $scores
     */
    private function pagesNotMeasured(array $scores): string
    {
        $notMeasured = array_values(array_filter($scores, static fn(FigureScore $score): bool => !$score->isMeasured));

        if ($notMeasured === []) {
            return '';
        }

        $pages = array_map(static fn(FigureScore $score): string => sprintf('%s %d', $score->reference->documentId, $score->reference->pdfPage), $notMeasured);

        return sprintf("%s: %d (%s)\n", self::NOT_MEASURED, count($notMeasured), implode(', ', $pages));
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
}
