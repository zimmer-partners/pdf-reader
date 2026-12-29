<?php

declare(strict_types=1);

namespace PdfReader\Corpus;

/**
 * The printed result of the measure of drawn grids: the reference grids that the library did not find, the found tables
 * that are no table today or one of another size, and a summary per verdict and in all. A found grid that could not be
 * compared with the text of its page is counted apart, as neither table nor text. The summary counts measured
 * grids only; those not measured are named in a line at its end.
 *
 * @internal Part of the corpus tool, not part of the public API (use CorpusCommand, PdfSource and its loaders).
 */
final class GridMeasureReport
{
    /** The verdicts for which a table is what the reading should give. */
    private const array TABLE_VERDICTS = ['table', 'table-part', 'table-graphic'];

    private const array NOT_FOUND_HEADER = ['document', 'page', 'verdict', 'box'];
    private const array TABLES_HEADER = ['document', 'page', 'verdict', 'box', 'reference', 'today'];
    private const string NOT_FOUND_TITLE = 'not found';
    private const string TABLES_TITLE = 'tables today that are none or of another size';
    private const string AS_TEXT = 'text';
    private const string NOT_COUNTED = '-';
    private const string NOT_MEASURED = 'not measured';
    private const string ALL = 'all';

    /**
     * @param list<GridScore> $scores
     */
    public function render(array $scores): string
    {
        $measured = array_values(array_filter($scores, static fn(GridScore $score): bool => $score->isMeasured));

        return $this->listGridsNotFound($measured)
            . $this->listTablesToLookAt($measured)
            . $this->summaryOf($measured)
            . $this->gridsNotMeasured($scores);
    }

    /**
     * @param list<GridScore> $scores
     */
    private function listGridsNotFound(array $scores): string
    {
        $rows = [];

        foreach ($scores as $score) {
            if (!$score->isFound()) {
                $rows[] = $this->placeOf($score);
            }
        }

        return $this->listUnder(self::NOT_FOUND_TITLE, self::NOT_FOUND_HEADER, $rows);
    }

    /**
     * @param list<GridScore> $scores
     */
    private function listTablesToLookAt(array $scores): string
    {
        $rows = [];

        foreach ($scores as $score) {
            $table = $score->tableOfToday();
            $isTableExpected = $score->isFound() && $score->isComparable && in_array($score->reference->verdict, self::TABLE_VERDICTS, true);

            if ($isTableExpected && ($table === null || $score->hasRightShapeToday() === false)) {
                $rows[] = [
                    ...$this->placeOf($score),
                    $this->describeSize($score->reference->rows, $score->reference->columns),
                    $table === null ? self::AS_TEXT : sprintf('%s %s', $table['stage'], $this->describeSize($table['rows'], $table['columns'])),
                ];
            }
        }

        return $this->listUnder(self::TABLES_TITLE, self::TABLES_HEADER, $rows);
    }

    /**
     * @return list<string> document, page, verdict and box
     */
    private function placeOf(GridScore $score): array
    {
        $reference = $score->reference;

        return [$reference->documentId, (string) $reference->pdfPage, $reference->verdict, implode(' ', $reference->boxInPoints)];
    }

    private function describeSize(?int $rows, ?int $columns): string
    {
        return ($rows ?? self::NOT_COUNTED) . 'x' . ($columns ?? self::NOT_COUNTED);
    }

    /**
     * @param list<string>       $header
     * @param list<list<string>> $rows
     */
    private function listUnder(string $title, array $header, array $rows): string
    {
        return $rows === [] ? '' : $title . ":\n" . AlignedLines::of([$header, ...$rows]);
    }

    /**
     * @param list<GridScore> $scores measured ones
     */
    private function summaryOf(array $scores): string
    {
        $text = "summary:\n";

        foreach (GridReferenceSet::VERDICTS as $verdict) {
            $ofTheVerdict = array_values(array_filter($scores, static fn(GridScore $score): bool => $score->reference->verdict === $verdict));

            if ($ofTheVerdict === []) {
                continue;
            }

            $tables = in_array($verdict, self::TABLE_VERDICTS, true) ? $this->describeTablesOfToday($ofTheVerdict) : '';
            $text .= $this->totalsOf($verdict, $ofTheVerdict) . $tables . "\n";
        }

        return $text . $this->totalsOf(self::ALL, $scores) . "\n";
    }

    /**
     * @param list<GridScore> $scores
     */
    private function totalsOf(string $name, array $scores): string
    {
        $found = count(array_filter($scores, static fn(GridScore $score): bool => $score->isFound()));

        $notCompared = count(array_filter($scores, static fn(GridScore $score): bool => !$score->isComparable));
        $apart = $notCompared === 0 ? '' : sprintf(', not compared %d', $notCompared);

        return sprintf('%s: grids %d, found %d%s', $name, count($scores), $found, $apart);
    }

    /**
     * @param list<GridScore> $scores of one verdict
     */
    private function describeTablesOfToday(array $scores): string
    {
        $found = array_values(array_filter($scores, static fn(GridScore $score): bool => $score->isFound() && $score->isComparable));

        if ($found === []) {
            return '';
        }

        $stages = [];
        $shapes = [];

        foreach ($found as $score) {
            $table = $score->tableOfToday();

            if ($table !== null) {
                $stages[$table['stage']] = ($stages[$table['stage']] ?? 0) + 1;
                $shapes[] = $score->hasRightShapeToday();
            }
        }

        return sprintf(
            '; a table today %d%s, text today %d; rows and columns as the reference %d, other %d, not counted %d',
            count($shapes),
            $this->describeStages($stages),
            count($found) - count($shapes),
            count(array_keys($shapes, true, true)),
            count(array_keys($shapes, false, true)),
            count(array_keys($shapes, null, true)),
        );
    }

    /**
     * @param array<string, int> $tablesByStage
     */
    private function describeStages(array $tablesByStage): string
    {
        $stages = array_map(static fn(string $stage, int $count): string => sprintf('%s %d', $stage, $count), array_keys($tablesByStage), $tablesByStage);

        return $stages === [] ? '' : ' (' . implode(', ', $stages) . ')';
    }

    /**
     * @param list<GridScore> $scores
     */
    private function gridsNotMeasured(array $scores): string
    {
        $notMeasured = array_values(array_filter($scores, static fn(GridScore $score): bool => !$score->isMeasured));

        if ($notMeasured === []) {
            return '';
        }

        $grids = array_map(static fn(GridScore $score): string => sprintf('%s %d', $score->reference->documentId, $score->reference->pdfPage), $notMeasured);

        return sprintf("%s: %d (%s)\n", self::NOT_MEASURED, count($notMeasured), implode(', ', $grids));
    }
}
