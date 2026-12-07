<?php

declare(strict_types=1);

namespace PdfReader\Corpus;

/**
 * Scores a reference page against its entry in `<id>.pages.json` (see PagesJsonFormatter): the page numbers the scheme
 * found must be the expected ones. A page without a number reads as `-`, a spread as `a+b`.
 *
 * @internal Part of the corpus tool, not part of the public API (use CorpusCommand, PdfSource and its loaders).
 */
final class PageMeasure
{
    private const string PAGE_MISSING = 'page missing';
    private const string NO_NUMBER = '-';

    /**
     * @param array{numbers: list<int>, linesLeft: list<array{zone: string, text: string}>}|null $page the entry of the page, null when the file has none
     */
    public function score(PageReference $reference, ?array $page): PageScore
    {
        if ($page === null) {
            return new PageScore($reference, self::PAGE_MISSING, false);
        }

        $measured = $page['numbers'] === [] ? self::NO_NUMBER : implode('+', $page['numbers']);

        return new PageScore($reference, $measured, $measured === $reference->label);
    }
}
