<?php

declare(strict_types=1);

namespace PdfReader\Corpus;

/**
 * What a page should show in the column measure: a number of text columns, a table (no text columns) or a double-page
 * spread with an expectation for each half.
 *
 * @internal Part of the corpus tool, not part of the public API (use CorpusCommand, PdfSource and its loaders).
 */
final readonly class ColumnReference
{
    public const string COLUMNS = 'columns';
    public const string TABLE = 'table';
    public const string SPREAD = 'spread';

    /**
     * @param self::COLUMNS|self::TABLE|self::SPREAD $kind
     * @param int                                    $count  the number of text columns, for kind COLUMNS
     * @param list<int|'table'>                      $halves the expectation of the left and the right half, for kind SPREAD
     */
    public function __construct(
        public string $documentId,
        public int $pdfPage,
        public string $kind,
        public int $count,
        public array $halves,
        public string $label,
        public string $note,
    ) {}
}
