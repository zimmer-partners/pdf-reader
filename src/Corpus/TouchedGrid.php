<?php

declare(strict_types=1);

namespace PdfReader\Corpus;

/**
 * A drawn grid of a snapshot that a table of today touches, with the reference grid at its box when a reader judged it:
 * the table of today and the one the stage of the drawn grids would make of it (TouchedGridMeasure).
 *
 * @phpstan-import-type TableOfToday from GridScore
 *
 * @phpstan-type WouldBe array{rows: int, columns: int, spannedCells: int, sameWords: bool, wordsOnlyInTheGrid: list<string>, wordsOnlyInTheTables: list<string>}
 *
 * @internal Part of the corpus tool, not part of the public API (use CorpusCommand, PdfSource and its loaders).
 */
final readonly class TouchedGrid
{
    /** The verdicts for which the counts of the reference are those of the grid; a part of a table has those of the whole. */
    private const array VERDICTS_OF_WHOLE_TABLES = ['table', 'table-graphic'];

    /**
     * @param array{float, float, float, float} $boxInPoints  left, top, right and bottom on the sheet
     * @param TableOfToday                      $tableOfToday
     * @param bool                              $isHalfATable whether text of the grid stands in no table of today
     * @param WouldBe|null                      $wouldBe      null for a grid that the rule of the stage leaves
     * @param string|null                       $refusal      why it does (a case of DrawnGridRefusal)
     */
    public function __construct(
        public string $documentId,
        public int $pdfPage,
        public array $boxInPoints,
        public ?GridReference $reference,
        public array $tableOfToday,
        public bool $isHalfATable,
        public ?array $wouldBe,
        public ?string $refusal,
    ) {}

    /**
     * Whether a reader counted the rows or the columns of the table that is this grid.
     */
    public function isJudgedTable(): bool
    {
        return in_array($this->reference?->verdict, self::VERDICTS_OF_WHOLE_TABLES, true)
            && ($this->reference->rows !== null || $this->reference->columns !== null);
    }

    public function isRightToday(): bool
    {
        return $this->reference?->hasShape($this->tableOfToday) === true;
    }

    public function wouldBeRight(): bool
    {
        return $this->wouldBe !== null && $this->reference?->hasShape($this->wouldBe) === true;
    }

    public function wouldHaveSameShape(): bool
    {
        return $this->wouldBe !== null && [$this->wouldBe['rows'], $this->wouldBe['columns']] === [$this->tableOfToday['rows'], $this->tableOfToday['columns']];
    }
}
