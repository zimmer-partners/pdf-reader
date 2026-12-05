<?php

declare(strict_types=1);

namespace PdfReader\Corpus;

/**
 * The printed result of the table measure: a table of the scores of one snapshot with a summary, or a line per table that
 * compares two snapshots.
 *
 * @internal Part of the corpus tool, not part of the public API (use CorpusCommand, PdfSource and its loaders).
 */
final class TableMeasureReport
{
    private const COLUMN_SEPARATOR = '  ';
    private const HEADER = ['table', 'found', 'shape', 'exact rows', 'missing numbers'];
    private const YES = 'yes';
    private const NO = 'no';
    private const ARROW = ' -> ';
    private const PERCENT = 100;

    /**
     * @param list<TableScore> $scores
     */
    public function render(array $scores): string
    {
        $rows = [self::HEADER];

        foreach ($scores as $score) {
            $rows[] = [
                $score->tableId,
                $this->yesNo($score->found),
                $this->yesNo($score->shapeMatches),
                $this->exactRows($score),
                (string) count($score->missingNumbers),
            ];
        }

        return $this->alignedLines($rows) . 'summary: ' . $this->summary($scores) . "\n";
    }

    /**
     * @param list<TableScore> $base the scores of the first snapshot
     * @param list<TableScore> $head the scores of the second snapshot, for the same tables in the same order
     */
    public function renderComparison(string $baseName, string $headName, array $base, array $head): string
    {
        $width = $this->idWidth([...$base, ...$head]);
        $text = '';

        foreach ($base as $index => $before) {
            $text .= $this->comparisonLine($before, $head[$index] ?? $before, $width) . "\n";
        }

        return $text
            . 'summary ' . $baseName . ': ' . $this->summary($base) . "\n"
            . 'summary ' . $headName . ': ' . $this->summary($head) . "\n";
    }

    private function comparisonLine(TableScore $before, TableScore $after, int $idWidth): string
    {
        $parts = [
            str_pad($before->tableId, $idWidth),
            'exact rows ' . $this->exactRows($before) . self::ARROW . $this->exactRows($after),
        ];

        if ($before->found !== $after->found) {
            $parts[] = 'found ' . $this->yesNo($before->found) . self::ARROW . $this->yesNo($after->found);
        }

        if ($before->shapeMatches !== $after->shapeMatches) {
            $parts[] = 'shape ' . $this->yesNo($before->shapeMatches) . self::ARROW . $this->yesNo($after->shapeMatches);
        }

        return implode(self::COLUMN_SEPARATOR, $parts);
    }

    /**
     * @param list<TableScore> $scores
     */
    private function summary(array $scores): string
    {
        $total = count($scores);
        $found = count(array_filter($scores, static fn(TableScore $score): bool => $score->found));
        $shapes = count(array_filter($scores, static fn(TableScore $score): bool => $score->shapeMatches));
        $exact = array_sum(array_map(static fn(TableScore $score): int => $score->exactRowCount, $scores));
        $reference = array_sum(array_map(static fn(TableScore $score): int => $score->referenceRowCount, $scores));
        $missing = array_sum(array_map(static fn(TableScore $score): int => count($score->missingNumbers), $scores));

        return sprintf(
            '%d/%d found, %d/%d shapes, exact rows %d/%d (%s %%), %d missing numbers',
            $found,
            $total,
            $shapes,
            $total,
            $exact,
            $reference,
            $this->percent($exact, $reference),
            $missing,
        );
    }

    private function percent(int $part, int $whole): string
    {
        return number_format($whole === 0 ? 0.0 : self::PERCENT * $part / $whole, 1, '.', '');
    }

    private function exactRows(TableScore $score): string
    {
        return $score->exactRowCount . '/' . $score->referenceRowCount;
    }

    private function yesNo(bool $value): string
    {
        return $value ? self::YES : self::NO;
    }

    /**
     * @param list<TableScore> $scores
     */
    private function idWidth(array $scores): int
    {
        return $scores === [] ? 0 : max(array_map(static fn(TableScore $score): int => strlen($score->tableId), $scores));
    }

    /**
     * Lines of cells, every column but the last padded to its widest cell, columns separated by two spaces.
     *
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
