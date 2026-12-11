<?php

declare(strict_types=1);

namespace PdfReader\Corpus;

/**
 * What a page should show in the measure of text cell tables: a table of rowCount x columnCount whose cells start with the
 * given words (an empty string for an empty cell), or no table (rowCount and columnCount null) whose cells must not start
 * with any of the given anchors (the first words of text that flows from one column to the next).
 *
 * @internal Part of the corpus tool, not part of the public API (use CorpusCommand, PdfSource and its loaders).
 */
final readonly class TextCellReference
{
    /**
     * @param list<list<string>> $rows  the first words of each cell by row; for a page without a table one row of anchors
     * @param string             $label the expectation as written: "9x2" or "no table"
     */
    public function __construct(
        public string $documentId,
        public int $pdfPage,
        public ?int $rowCount,
        public ?int $columnCount,
        public array $rows,
        public string $label,
        public string $note,
    ) {}

    /**
     * @return list<string> the first words of every cell that is not empty, row by row
     */
    public function anchors(): array
    {
        return array_values(array_filter(array_merge(...$this->rows), static fn(string $anchor): bool => $anchor !== ''));
    }
}
