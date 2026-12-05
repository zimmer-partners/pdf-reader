<?php

declare(strict_types=1);

namespace PdfReader\Corpus;

/**
 * How one reference table was read: found among the tables of the document, its shape, the rows that are exact and the
 * numbers that are nowhere in the document.
 *
 * @internal Part of the corpus tool, not part of the public API (use CorpusCommand, PdfSource and its loaders).
 */
final readonly class TableScore
{
    /**
     * @param int          $referenceRowCount rows of the reference after dropping empty rows and columns
     * @param list<string> $missingNumbers
     */
    public function __construct(
        public string $tableId,
        public bool $found,
        public bool $shapeMatches,
        public int $exactRowCount,
        public int $referenceRowCount,
        public array $missingNumbers,
    ) {}
}
