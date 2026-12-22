<?php

declare(strict_types=1);

namespace PdfReader\Corpus;

/**
 * What a page should show in the measure of losses: how many of its words rightly stay out of the document as rotated
 * text or text of a graphic and how many may be lost without a reason (the known blur of the measure on that page, or
 * labels of a graphic that need not be read). The case names what stands on the page; the check does not depend on it.
 *
 * @internal Part of the corpus tool, not part of the public API (use CorpusCommand, PdfSource and its loaders).
 */
final readonly class LossReference
{
    public function __construct(
        public string $documentId,
        public int $pdfPage,
        public string $case,
        public int $wordsOut,
        public int $wordsLost,
        public string $note,
    ) {}
}
