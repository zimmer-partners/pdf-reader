<?php

declare(strict_types=1);

namespace PdfReader\Corpus;

/**
 * What a page should show in the measure of figures: `figures` is what the figure hint of the page must count,
 * `pictures` is how many pictures a reader sees. The case names what makes the page hard; the check does not depend
 * on it.
 *
 * @internal Part of the corpus tool, not part of the public API (use CorpusCommand, PdfSource and its loaders).
 */
final readonly class FigureReference
{
    public function __construct(
        public string $documentId,
        public int $pdfPage,
        public string $case,
        public int $figures,
        public int $pictures,
        public string $note,
    ) {}
}
