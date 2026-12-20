<?php

declare(strict_types=1);

namespace PdfReader\Corpus;

/**
 * A guardrail that a change breaks: its kind (tables, hints, text, broken, words), the document and what changed.
 *
 * @internal Part of the corpus tool, not part of the public API (use CorpusCommand, PdfSource and its loaders).
 */
final readonly class Violation
{
    public function __construct(
        public string $kind,
        public string $id,
        public string $detail,
    ) {}
}
