<?php

declare(strict_types=1);

namespace PdfReader\Corpus;

/**
 * One drawn grid that a reader looked at: where it stands on its page, what it is (the verdict, one of
 * GridReferenceSet::VERDICTS) and the rows and columns the reader counts in the whole table, its header rows included;
 * null where nothing is counted.
 *
 * @internal Part of the corpus tool, not part of the public API (use CorpusCommand, PdfSource and its loaders).
 */
final readonly class GridReference
{
    /**
     * @param array{float, float, float, float} $boxInPoints left, top, right and bottom on the sheet
     */
    public function __construct(
        public string $documentId,
        public int $pdfPage,
        public array $boxInPoints,
        public string $verdict,
        public ?int $rows,
        public ?int $columns,
        public string $note,
    ) {}

    /**
     * Whether the table has the rows and columns that the reader counts; null when the reader counts neither.
     *
     * @param array{rows: int, columns: int, ...} $table
     */
    public function hasShape(array $table): ?bool
    {
        if ($this->rows === null && $this->columns === null) {
            return null;
        }

        return ($this->rows === null || $this->rows === $table['rows']) && ($this->columns === null || $this->columns === $table['columns']);
    }
}
