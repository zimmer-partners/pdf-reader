<?php

declare(strict_types=1);

namespace PdfReader\Corpus;

/**
 * The printed result of the measure of drawn grids: the reference grids that the library did not find, the found tables
 * that are text or a table of another size, the grids with another verdict that the stage of the drawn grids made a table
 * (forms and panels apart), and a summary per verdict and in all. A found grid that could not be
 * compared with the text of its page is counted apart, as neither table nor text. The summary counts measured
 * grids only; those not measured are named in a line at its end.
 *
 * @internal Part of the corpus tool, not part of the public API (use CorpusCommand, PdfSource and its loaders).
 */
final class GridMeasureReport
{
    /** The verdicts for which a table is what the reading should give. */
    private const array TABLE_VERDICTS = ['table', 'table-part', 'table-graphic'];

    /** The verdicts for forms and panels: a table of one is shown, but is no fault. */
    private const array FORM_VERDICTS = ['form', 'box', 'boxes'];

    private const array NOT_FOUND_HEADER = ['document', 'page', 'verdict', 'box'];
    private const array TABLES_HEADER = ['document', 'page', 'verdict', 'box', 'reference', 'read as'];
    private const array TAKEN_HEADER = ['document', 'page', 'verdict', 'box', 'table'];
    private const string NOT_FOUND_TITLE = 'not found';
    private const string TABLES_TITLE = 'tables that are text or of another size';
    private const string TAKEN_TITLE = 'other grids that became tables';
    private const string TAKEN_FORMS_TITLE = 'forms and panels that became tables';
    private const string THE_GRID = 'drawn grid';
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
            . $this->listOtherGridsTaken($measured, areForms: false)
            . $this->listOtherGridsTaken($measured, areForms: true)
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
            $isTableExpected = $score->isFound() && $score->isComparable && $this->isTableVerdict($score);

            if ($isTableExpected && (!$this->isATable($score) || $score->hasRightShape() === false)) {
                $rows[] = [...$this->placeOf($score), $this->describeSize($score->reference->rows, $score->reference->columns), $this->describeReading($score)];
            }
        }

        return $this->listUnder(self::TABLES_TITLE, self::TABLES_HEADER, $rows);
    }

    /**
     * @param list<GridScore> $scores
     */
    private function listOtherGridsTaken(array $scores, bool $areForms): string
    {
        $rows = [];

        foreach ($scores as $score) {
            $isAsked = !$this->isTableVerdict($score) && in_array($score->reference->verdict, self::FORM_VERDICTS, true) === $areForms;

            if ($isAsked && $score->tableOfTheGrid !== null) {
                $rows[] = [...$this->placeOf($score), $this->describeSize($score->tableOfTheGrid['rows'], $score->tableOfTheGrid['columns'])];
            }
        }

        return $this->listUnder($areForms ? self::TAKEN_FORMS_TITLE : self::TAKEN_TITLE, self::TAKEN_HEADER, $rows);
    }

    private function isTableVerdict(GridScore $score): bool
    {
        return in_array($score->reference->verdict, self::TABLE_VERDICTS, true);
    }

    private function isATable(GridScore $score): bool
    {
        return $score->tableOfToday !== null || $score->tableOfTheGrid !== null;
    }

    /**
     * The table with the stage that makes it, or that the grid is text, with the reason of the stage of the drawn grids.
     */
    private function describeReading(GridScore $score): string
    {
        if ($score->tableOfToday !== null) {
            return sprintf('%s %s', $score->tableOfToday['stage'], $this->describeSize($score->tableOfToday['rows'], $score->tableOfToday['columns']));
        }

        if ($score->tableOfTheGrid !== null) {
            return sprintf('%s %s', self::THE_GRID, $this->describeSize($score->tableOfTheGrid['rows'], $score->tableOfTheGrid['columns']));
        }

        return self::AS_TEXT . ($score->refusal === null ? '' : ' (' . $score->refusal . ')');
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

            $tables = in_array($verdict, self::TABLE_VERDICTS, true) ? $this->describeTables($ofTheVerdict) : '';
            $text .= $this->totalsOf($verdict, $ofTheVerdict) . $tables . $this->describeStageOfTheGrids($ofTheVerdict) . "\n";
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
    private function describeTables(array $scores): string
    {
        $found = array_values(array_filter($scores, static fn(GridScore $score): bool => $score->isFound() && $score->isComparable));

        if ($found === []) {
            return '';
        }

        $tables = array_values(array_filter($found, $this->isATable(...)));
        $shapes = array_map(static fn(GridScore $score): ?bool => $score->hasRightShape(), $tables);
        $stages = array_count_values(array_map(static fn(GridScore $score): string => $score->tableOfToday['stage'] ?? self::THE_GRID, $tables));

        return sprintf(
            '; a table %d%s, text %d; rows and columns as the reference %d, other %d, not counted %d',
            count($tables),
            $this->describeCounts($stages),
            count($found) - count($tables),
            count(array_keys($shapes, true, true)),
            count(array_keys($shapes, false, true)),
            count(array_keys($shapes, null, true)),
        );
    }

    /**
     * What the stage of the drawn grids did with the grids that no other stage made a table: nothing to say for a snapshot
     * of a state without this stage.
     *
     * @param list<GridScore> $scores of one verdict
     */
    private function describeStageOfTheGrids(array $scores): string
    {
        $taken = count(array_filter($scores, static fn(GridScore $score): bool => $score->tableOfTheGrid !== null));
        $refusals = array_count_values(array_filter(array_map(
            static fn(GridScore $score): ?string => $score->tableOfToday === null ? $score->refusal : null,
            $scores,
        ), is_string(...)));

        return $taken === 0 && $refusals === [] ? '' : sprintf('; drawn grids taken %d, left %d%s', $taken, array_sum($refusals), $this->describeCounts($refusals));
    }

    /**
     * @param array<string, int> $counts by name
     */
    private function describeCounts(array $counts): string
    {
        $parts = array_map(static fn(string $name, int $count): string => sprintf('%s %d', $name, $count), array_keys($counts), $counts);

        return $parts === [] ? '' : ' (' . implode(', ', $parts) . ')';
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
