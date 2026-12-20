<?php

declare(strict_types=1);

namespace PdfReader\Corpus;

/**
 * A running header or footer left in the text: a block that stands first or last on many pages with the same text but
 * its numbers ("Drucksache 20/6300 – 12 –"). It counts once on every page it stands on.
 *
 * Only paragraphs, headings and own kinds are page lines (a table or a footnote that ends many pages is no running
 * line); blocks without a page are skipped. The texts are compared with every run of digits as one sign and the spaces
 * collapsed, so the page number in the line does not make it unique.
 *
 * @internal Part of the corpus tool, not part of the public API (use CorpusCommand, PdfSource and its loaders).
 */
final class RepeatedPageLines implements SuspiciousForm
{
    /** The fewest pages a line must stand on to be a running line. */
    public const MIN_PAGES = 3;

    /** The smallest share of the pages of the document (pages with blocks) a line must stand on. */
    public const MIN_SHARE_OF_PAGES = 0.2;

    /** The fewest letters of a running line: a bare page number "– 12 –" is no line of text. */
    public const MIN_LETTERS = 3;

    private const KINDS_OF_PAGE_LINES = ['paragraph', 'heading', 'custom'];
    private const DIGITS_PATTERN = '/\p{N}+/u';
    private const SPACES_PATTERN = '/\s+/u';
    private const LETTER_PATTERN = '/\p{L}/u';
    private const SIGN_OF_A_NUMBER = '#';

    public function name(): string
    {
        return 'repeated-page-lines';
    }

    public function placesIn(array $blocks): array
    {
        $linesByPage = $this->findFirstAndLastLinesByPage($blocks);
        $pagesByLine = [];

        foreach ($linesByPage as $page => $lines) {
            foreach (array_keys($lines) as $line) {
                $pagesByLine[$line][] = $page;
            }
        }

        $numberOfPages = count(array_unique(array_filter(array_column($blocks, 'page'), static fn(int $page): bool => $page > 0)));
        $places = [];

        foreach ($linesByPage as $page => $lines) {
            foreach ($lines as $line => $text) {
                if ($this->isARunningLine((string) $line, count($pagesByLine[$line]), $numberOfPages)) {
                    $places[] = SuspiciousForms::placeOf($page, $text);
                }
            }
        }

        return $places;
    }

    /**
     * @param list<array{page: int, kind: string, text: string}> $blocks
     *
     * @return array<int, array<array-key, string>> page => normalised line => its text, the first and the last page line
     *                                              of every page, by page number
     */
    private function findFirstAndLastLinesByPage(array $blocks): array
    {
        $blocksByPage = [];

        foreach ($blocks as $block) {
            if ($block['page'] > 0 && in_array($block['kind'], self::KINDS_OF_PAGE_LINES, true)) {
                $blocksByPage[$block['page']][] = $block['text'];
            }
        }

        ksort($blocksByPage);
        $linesByPage = [];

        foreach ($blocksByPage as $page => $texts) {
            foreach ([$texts[0], $texts[count($texts) - 1]] as $text) {
                $linesByPage[$page][$this->normalise($text)] ??= $text;
            }
        }

        return $linesByPage;
    }

    private function isARunningLine(string $line, int $pagesOfTheLine, int $numberOfPages): bool
    {
        return count(SuspiciousForms::findMatches(self::LETTER_PATTERN, $line)) >= self::MIN_LETTERS
            && $pagesOfTheLine >= self::MIN_PAGES
            && $pagesOfTheLine >= self::MIN_SHARE_OF_PAGES * $numberOfPages;
    }

    /** The text with every run of digits as one sign and the spaces collapsed. */
    private function normalise(string $text): string
    {
        $withoutNumbers = SuspiciousForms::replaceMatches(self::DIGITS_PATTERN, self::SIGN_OF_A_NUMBER, $text);

        return trim(SuspiciousForms::replaceMatches(self::SPACES_PATTERN, ' ', $withoutNumbers));
    }
}
