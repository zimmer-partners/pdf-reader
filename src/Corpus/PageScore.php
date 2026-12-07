<?php

declare(strict_types=1);

namespace PdfReader\Corpus;

/**
 * The result of the page number measure for one reference page.
 *
 * @internal Part of the corpus tool, not part of the public API (use CorpusCommand, PdfSource and its loaders).
 */
final readonly class PageScore
{
    public function __construct(
        public PageReference $reference,
        public string $measured,
        public bool $isRight,
    ) {}
}
