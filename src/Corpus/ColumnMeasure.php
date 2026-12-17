<?php

declare(strict_types=1);

namespace PdfReader\Corpus;

/**
 * Scores a reference page against its entry in `<id>.columns.json` (see ColumnJsonFormatter): the column analysis
 * against the expectation.
 *
 * A measured page reads as the number of its text columns (the most columns of a `text-columns` region; per half on a
 * spread), else as `table` when it has table regions, else as `1`. An expectation of `1` or `table` holds for `1` and
 * `table` (no text columns, whether the page is plain text or tables; an unclear region does not matter here, the report
 * counts them apart); an expectation of a number holds only for that number.
 *
 * @internal Part of the corpus tool, not part of the public API (use CorpusCommand, PdfSource and its loaders).
 */
final class ColumnMeasure
{
    private const string TEXT_COLUMNS = 'text-columns';
    private const string TABLE_KIND = 'table';
    private const string TEXT_CELLS_KIND = 'text-cells';
    private const string AMOUNT_GRID_KIND = 'amount-grid';
    private const string LEFT = 'left';
    private const string RIGHT = 'right';
    private const string ONE = '1';
    private const string PAGE_MISSING = 'page missing';

    /**
     * @param array{regions: list<array{kind: string, half: string|null, columns: list<mixed>}>}|null $page the entry of the page, null when the file has none
     */
    public function score(ColumnReference $reference, ?array $page): ColumnScore
    {
        if ($page === null) {
            return new ColumnScore($reference, self::PAGE_MISSING, false);
        }

        $regions = $page['regions'];
        $spread = $this->hasHalves($regions);
        $measuredHalves = $spread
            ? [$this->label($this->inHalf($regions, self::LEFT)), $this->label($this->inHalf($regions, self::RIGHT))]
            : [$this->label($regions)];
        $measured = $spread ? 'spread ' . implode('+', $measuredHalves) : $measuredHalves[0];

        return new ColumnScore($reference, $measured, $this->analysisRight($reference, $spread, $measuredHalves));
    }

    /**
     * @param list<string> $measuredHalves one label, or the labels of the left and the right half
     */
    private function analysisRight(ColumnReference $reference, bool $spread, array $measuredHalves): bool
    {
        if ($reference->kind === ColumnReference::SPREAD) {
            return $spread && $this->holds($reference->halves[0], $measuredHalves[0]) && $this->holds($reference->halves[1], $measuredHalves[1]);
        }

        $expected = $reference->kind === ColumnReference::TABLE ? ColumnReference::TABLE : $reference->count;

        return !$spread && $this->holds($expected, $measuredHalves[0]);
    }

    /**
     * @param int|'table' $expected
     */
    private function holds(int|string $expected, string $measured): bool
    {
        return $expected === ColumnReference::TABLE || $expected === 1
            ? $measured === self::ONE || $measured === self::TABLE_KIND
            : (string) $expected === $measured;
    }

    /**
     * @param list<array{kind: string, half: string|null, columns: list<mixed>}> $regions
     */
    private function hasHalves(array $regions): bool
    {
        foreach ($regions as $region) {
            if ($region['half'] !== null) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param list<array{kind: string, half: string|null, columns: list<mixed>}> $regions
     *
     * @return list<array{kind: string, half: string|null, columns: list<mixed>}>
     */
    private function inHalf(array $regions, string $half): array
    {
        return array_values(array_filter($regions, static fn(array $region): bool => $region['half'] === $half));
    }

    /**
     * @param list<array{kind: string, half: string|null, columns: list<mixed>}> $regions
     */
    private function label(array $regions): string
    {
        $textColumns = array_map(
            static fn(array $region): int => count($region['columns']),
            array_filter($regions, static fn(array $region): bool => $region['kind'] === self::TEXT_COLUMNS),
        );

        if ($textColumns !== []) {
            return (string) max($textColumns);
        }

        $kinds = array_column($regions, 'kind');

        return array_intersect($kinds, [self::TABLE_KIND, self::TEXT_CELLS_KIND, self::AMOUNT_GRID_KIND]) === [] ? self::ONE : self::TABLE_KIND;
    }
}
