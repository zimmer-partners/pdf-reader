<?php

declare(strict_types=1);

namespace PdfReader\Corpus;

/**
 * The result of the frame measure for one reference page: the measure as a label and which of its parts are right.
 *
 * @internal Part of the corpus tool, not part of the public API (use CorpusCommand, PdfSource and its loaders).
 */
final readonly class FrameScore
{
    public function __construct(
        public FrameReference $reference,
        public string $measured,
        public bool $isRight,
        public bool $isFrameRight,
        public bool $isHeaderRight,
        public bool $isFooterRight,
        public bool $isFootnotesRight,
    ) {}
}
