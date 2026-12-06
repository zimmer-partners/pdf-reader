<?php

declare(strict_types=1);

namespace PdfReader\Corpus;

/**
 * The result of the column measure for one reference page.
 *
 * @internal Part of the corpus tool, not part of the public API (use CorpusCommand, PdfSource and its loaders).
 */
final readonly class ColumnScore
{
    public function __construct(
        public ColumnReference $reference,
        public string $measured,
        public bool $analysisRight,
        public int $splitterColumns,
        public bool $splitterRight,
    ) {}
}
