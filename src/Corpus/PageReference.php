<?php

declare(strict_types=1);

namespace PdfReader\Corpus;

/**
 * What a page should show in the page number measure: one printed number, no number, or the two numbers of a double-page
 * spread.
 *
 * @internal Part of the corpus tool, not part of the public API (use CorpusCommand, PdfSource and its loaders).
 */
final readonly class PageReference
{
    public const string NUMBER = 'number';
    public const string NONE = 'none';
    public const string SPREAD = 'spread';

    /**
     * @param self::NUMBER|self::NONE|self::SPREAD $kind
     * @param list<int|null>                       $numbers the printed numbers: one, none or two (left, right; null for a spread half without a number)
     * @param string                               $label   the expectation as written: "5", "-", "12+13" or "-+13"
     */
    public function __construct(
        public string $documentId,
        public int $pdfPage,
        public string $kind,
        public array $numbers,
        public string $label,
        public string $note,
    ) {}
}
