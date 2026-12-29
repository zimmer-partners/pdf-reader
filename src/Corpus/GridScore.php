<?php

declare(strict_types=1);

namespace PdfReader\Corpus;

/**
 * The result of the measure of drawn grids for one reference grid: the grid the library found at its box, null when it
 * found none or the document of the page was not measured (then nothing is found). A found grid may not be comparable with
 * the text of its page; then nothing is known about its table.
 *
 * @phpstan-type TableOfToday array{stage: string, rows: int, columns: int}
 *
 * @internal Part of the corpus tool, not part of the public API (use CorpusCommand, PdfSource and its loaders).
 */
final readonly class GridScore
{
    /**
     * @param TableOfToday|null $table the table that the stages make over the grid, null when they make none
     */
    private function __construct(
        public GridReference $reference,
        public bool $isMeasured,
        public bool $isComparable,
        private bool $isAGridFound,
        private ?array $table,
    ) {}

    /**
     * @param TableOfToday|null $table
     */
    public static function found(GridReference $reference, ?array $table): self
    {
        return new self($reference, true, true, true, $table);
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
     * @return TableOfToday|null
     */
    public function tableOfToday(): ?array
    {
        return $this->table;
    }

    /**
     * Whether the table of today has the rows and columns that the reference counts; null without a table or when the
     * reference counts neither.
     */
    public function hasRightShapeToday(): ?bool
    {
        $rows = $this->reference->rows;
        $columns = $this->reference->columns;

        if ($this->table === null || ($rows === null && $columns === null)) {
            return null;
        }

        return ($rows === null || $rows === $this->table['rows']) && ($columns === null || $columns === $this->table['columns']);
    }
}
