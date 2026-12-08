<?php

declare(strict_types=1);

namespace PdfReader\Corpus;

/**
 * Scores a reference page against its entry in `<id>.pages.json` (see PagesJsonFormatter): the page numbers the page numbering scheme
 * found must be the expected ones. A page without a number reads as `-`, a spread as `a+b`, where `-` stands for a half
 * on which the analysis found no number (the sides come from the `sides` of the entry: 0 left, 1 right).
 *
 * @internal Part of the corpus tool, not part of the public API (use CorpusCommand, PdfSource and its loaders).
 */
final class PageMeasure
{
    private const string PAGE_MISSING = 'page missing';
    private const string NO_NUMBER = '-';

    /**
     * @param array{numbers: list<int>, sides?: list<int>, linesLeft: list<array{zone: string, text: string}>}|null $page the entry of the page, null when the file has none
     */
    public function score(PageReference $reference, ?array $page): PageScore
    {
        if ($page === null) {
            return new PageScore($reference, self::PAGE_MISSING, false);
        }

        $measured = $reference->kind === PageReference::SPREAD ? $this->readSpread($page) : $this->readFlat($page['numbers']);

        return new PageScore($reference, $measured, $measured === $reference->label);
    }

    /**
     * @param list<int> $numbers
     */
    private function readFlat(array $numbers): string
    {
        return $numbers === [] ? self::NO_NUMBER : implode('+', $numbers);
    }

    /**
     * @param array{numbers: list<int>, sides?: list<int>, linesLeft: list<array{zone: string, text: string}>} $page
     */
    private function readSpread(array $page): string
    {
        $sides = $page['sides'] ?? null;

        if ($sides === null) {
            return $this->readFlat($page['numbers']);
        }

        $halves = [self::NO_NUMBER, self::NO_NUMBER];

        foreach ($page['numbers'] as $index => $number) {
            $halves[($sides[$index] ?? 0) === 1 ? 1 : 0] = (string) $number;
        }

        return implode('+', $halves);
    }
}
