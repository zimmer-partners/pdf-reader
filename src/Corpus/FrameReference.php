<?php

declare(strict_types=1);

namespace PdfReader\Corpus;

/**
 * What a page should show in the frame measure: the top and bottom edge of its text in per mille of the page height (both
 * null for a page without a text frame) and whether a running header, a running footer and footnotes are on the page.
 *
 * @internal Part of the corpus tool, not part of the public API (use CorpusCommand, PdfSource and its loaders).
 */
final readonly class FrameReference
{
    /**
     * @param string $label the expectation as written: "104-905 y y n" or "- n n n"
     */
    public function __construct(
        public string $documentId,
        public int $pdfPage,
        public ?int $top,
        public ?int $bottom,
        public bool $hasHeader,
        public bool $hasFooter,
        public bool $hasFootnotes,
        public string $label,
        public string $note,
    ) {}
}
