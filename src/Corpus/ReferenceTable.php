<?php

declare(strict_types=1);

namespace PdfReader\Corpus;

/**
 * One hand-checked reference table of the corpus: where it is (document and PDF page), how many of its first rows are
 * header rows, a description of what is hard about it, and its rows as clean cell texts.
 *
 * @internal Part of the corpus tool, not part of the public API (use CorpusCommand, PdfSource and its loaders).
 */
final readonly class ReferenceTable
{
    /**
     * @param list<list<string>> $rows
     */
    public function __construct(
        public string $id,
        public string $documentId,
        public int $pdfPage,
        public int $headerRowCount,
        public string $description,
        public array $rows,
    ) {}
}
