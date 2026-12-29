<?php

declare(strict_types=1);

namespace PdfReader\Corpus;

/**
 * The result of the measure of drawn grids for one reference grid: the grid the library found at its box, null when it
 * found none or the document of the page was not measured (then nothing is found). A found grid may not be comparable with
 * the text of its page; then nothing is known about its table.
 *
 * @phpstan-type TableOfToday array{stage: string, rows: int, columns: int}
 * @phpstan-type TableOfTheGrid array{rows: int, columns: int, spannedCells: int}
 *
 * @internal Part of the corpus tool, not part of the public API (use CorpusCommand, PdfSource and its loaders).
 */
final readonly class GridScore
{
    /**
     * @param TableOfToday|null   $tableOfToday   the table that the other stages make over the grid, null when they make none
     * @param TableOfTheGrid|null $tableOfTheGrid the table that the stage of the drawn grids makes of it, null when it leaves it
     * @param string|null         $refusal        why that stage leaves the grid (a case of DrawnGridRefusal)
     */
    private function __construct(
        public GridReference $reference,
        public bool $isMeasured,
        public bool $isComparable,
        private bool $isAGridFound,
        public ?array $tableOfToday,
        public ?array $tableOfTheGrid = null,
        public ?string $refusal = null,
    ) {}

    /**
     * @param TableOfToday|null   $tableOfToday
     * @param TableOfTheGrid|null $tableOfTheGrid
     */
    public static function found(GridReference $reference, ?array $tableOfToday, ?array $tableOfTheGrid = null, ?string $refusal = null): self
    {
        return new self($reference, true, true, true, $tableOfToday, $tableOfTheGrid, $refusal);
    }

    public static function notComparable(GridReference $reference): self
    {
        return new self($reference, true, false, true, null);
    }

    public static function notFound(GridReference $reference): self
    {
        return new self($reference, true, true, false, null);
    }

    public static function notMeasured(GridReference $reference): self
    {
        return new self($reference, false, true, false, null);
    }

    public function isFound(): bool
    {
        return $this->isAGridFound;
    }

    /**
     * Whether the table, of today or of the grid, has the rows and columns that the reference counts; null without a table
     * or when the reference counts neither.
     */
    public function hasRightShape(): ?bool
    {
        $table = $this->tableOfToday ?? $this->tableOfTheGrid;
        $rows = $this->reference->rows;
        $columns = $this->reference->columns;

        if ($table === null || ($rows === null && $columns === null)) {
            return null;
        }

        return ($rows === null || $rows === $table['rows']) && ($columns === null || $columns === $table['columns']);
    }
}
