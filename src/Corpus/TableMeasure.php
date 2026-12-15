<?php

declare(strict_types=1);

namespace PdfReader\Corpus;

/**
 * Scores a reference table against the tables of one document: found, shape, exact rows, missing numbers.
 *
 * @internal Part of the corpus tool, not part of the public API (use CorpusCommand, PdfSource and its loaders).
 */
final class TableMeasure
{
    /** A footnote marker of a cell as `TableJsonFormatter` writes it. */
    private const string MARKER_PATTERN = '/\{\^\d+\}/';

    private const string NUMBER_PATTERN = '/\d+(?:[’\'‘´.,\x{00A0}\x{202F} ]\d+)*/u';

    /**
     * @param list<list<list<string>>> $documentTables the tables of the document, each a grid of cell texts
     * @param string                   $documentText   the text of the snapshot; the cells of the tables are searched too
     */
    public function score(ReferenceTable $reference, array $documentTables, string $documentText): TableScore
    {
        $expected = $this->trimmed($reference->rows);
        $candidates = array_map($this->trimmed(...), $documentTables);
        $best = $this->bestCandidate($expected, $candidates);
        $found = $best !== null;

        return new TableScore(
            $reference->id,
            $found,
            $found && $this->sameShape($expected, $best),
            $found ? $this->commonRowCount($expected, $best) : 0,
            count($expected),
            $this->missingNumbers($reference->rows, $this->searchableText($documentTables, $documentText)),
        );
    }

    /**
     * @param list<list<string>> $grid
     *
     * @return list<list<string>>
     */
    private function trimmed(array $grid): array
    {
        $width = $grid === [] ? 0 : max(array_map(count(...), $grid));
        $padded = array_map(fn(array $row): array => array_pad(array_map($this->withoutMarkerNumber(...), $row), $width, ''), $grid);
        $padded = array_values(array_filter($padded, fn(array $row): bool => !$this->isRowEmpty($row)));
        $keep = [];
        for ($column = 0; $column < $width; ++$column) {
            if (!$this->isRowEmpty(array_column($padded, $column))) {
                $keep[] = $column;
            }
        }

        return array_map(static fn(array $row): array => array_map(static fn(int $column): string => $row[$column], $keep), $padded);
    }

    /**
     * The number of a marker counts the footnotes through the whole document, it is no property of the table.
     */
    private function withoutMarkerNumber(string $cell): string
    {
        return preg_replace(self::MARKER_PATTERN, '{^}', $cell) ?? $cell;
    }

    /**
     * @param array<int, string> $cells the cells of a row, or of a column
     */
    private function isRowEmpty(array $cells): bool
    {
        return array_filter($cells, static fn(string $cell): bool => $cell !== '') === [];
    }

    /**
     * @param list<list<string>>       $expected
     * @param list<list<list<string>>> $candidates
     *
     * @return list<list<string>>|null the candidate that shares the most cells, null when it shares less than half
     */
    private function bestCandidate(array $expected, array $candidates): ?array
    {
        $needed = count($this->nonEmptyCells($expected));
        $best = null;
        $bestShared = 0;
        foreach ($candidates as $candidate) {
            $shared = $this->sharedCellCount($expected, $candidate);
            if ($shared > $bestShared) {
                $best = $candidate;
                $bestShared = $shared;
            }
        }

        return $needed > 0 && 2 * $bestShared >= $needed ? $best : null;
    }

    /**
     * @param list<list<string>> $grid
     *
     * @return list<string>
     */
    private function nonEmptyCells(array $grid): array
    {
        return array_values(array_filter(array_merge(...$grid ?: [[]]), static fn(string $cell): bool => $cell !== ''));
    }

    /**
     * @param list<list<string>> $reference
     * @param list<list<string>> $candidate
     */
    private function sharedCellCount(array $reference, array $candidate): int
    {
        $available = array_count_values($this->nonEmptyCells($candidate));
        $shared = 0;
        foreach (array_count_values($this->nonEmptyCells($reference)) as $cell => $count) {
            $shared += min($count, $available[$cell] ?? 0);
        }

        return $shared;
    }

    /**
     * @param list<list<string>> $expected
     * @param list<list<string>> $actual
     */
    private function sameShape(array $expected, array $actual): bool
    {
        return count($expected) === count($actual)
            && count($expected[0] ?? []) === count($actual[0] ?? []);
    }

    /**
     * Length of the longest common subsequence of the rows.
     *
     * @param list<list<string>> $expected
     * @param list<list<string>> $actual
     */
    private function commonRowCount(array $expected, array $actual): int
    {
        $previous = array_fill(0, count($actual) + 1, 0);
        foreach ($expected as $expectedRow) {
            $current = [0];
            foreach ($actual as $index => $actualRow) {
                $current[$index + 1] = $expectedRow === $actualRow
                    ? $previous[$index] + 1
                    : max($previous[$index + 1], $current[$index]);
            }
            $previous = $current;
        }

        return $previous[count($actual)];
    }

    /**
     * The text of the snapshot and every cell text of its tables, joined with line breaks so that neighbouring cells never
     * merge into one digit group (`168` and `183` are not `168 183`).
     *
     * @param list<list<list<string>>> $documentTables
     */
    private function searchableText(array $documentTables, string $documentText): string
    {
        $parts = [$documentText];
        foreach ($documentTables as $table) {
            foreach ($table as $row) {
                array_push($parts, ...$row);
            }
        }

        return implode("\n", $parts);
    }

    /**
     * @param list<list<string>> $rows
     *
     * @return list<string>
     */
    private function missingNumbers(array $rows, string $documentText): array
    {
        $missing = [];
        foreach ($this->nonEmptyCells($rows) as $cell) {
            preg_match_all(self::NUMBER_PATTERN, $cell, $matches);
            foreach ($matches[0] as $number) {
                if (!$this->containsNumber($documentText, $number)) {
                    $missing[] = $number;
                }
            }
        }

        return $missing;
    }

    /**
     * Whether the number stands in the text with no digit directly before or after it and no digit group continuing it
     * (`2027` is not in `12027` or `2027.5`, but in `2027.` and `2025,2027`). A space, a no-break space or a narrow
     * no-break space followed by exactly three digits (not a decimal part) continues a number, so `234` is not in
     * `1 234 567`; a space before a number that no digit precedes does not.
     */
    private function containsNumber(string $text, string $number): bool
    {
        $space = '\x{0020}\x{00A0}\x{202F}';
        $afterDigit = preg_match('/^\d{3}$/', $number) === 1 ? '(?<!\d[' . $space . '])' : '';

        return preg_match('/(?<!\d)(?<!\d[’\'‘´.,])' . $afterDigit . preg_quote($number, '/') . '(?!\d|[’\'‘´.,]\d|[' . $space . ']\d{3}(?!\d|[’\'‘´.,]\d))/u', $text) === 1;
    }
}
