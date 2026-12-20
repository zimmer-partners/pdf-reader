<?php

declare(strict_types=1);

namespace PdfReader\Completeness;

/**
 * The open surplus words of a single character of a later state, page by page: the letters that a letter-spaced word
 * may take. A word is open on a page as often as the later state holds it there more often than the earlier one, less
 * what was taken there, and never more often than it is open in the whole comparison (the cuts may have taken some).
 *
 * Uses no other class of the library but its own namespace: the corpus tool loads it against old git states.
 *
 * @internal Used by WordComparison.
 */
final class SingleLetterPool
{
    /**
     * @param array<array-key, list<string>>    $wordsByBaseForm base form of a single character => the words with it
     * @param array<array-key, int>             $open            word => open count in the whole comparison
     * @param array<int, array<array-key, int>> $openByPage      page => word => open count on that page
     */
    private function __construct(
        private readonly array $wordsByBaseForm,
        private array $open,
        private array $openByPage,
    ) {}

    /**
     * @param array<array-key, int> $surplus word => how much more often the later state holds it, less what the cuts took
     */
    public static function ofSurplusWords(array $surplus, WordBag $earlier, WordBag $later): self
    {
        $wordsByBaseForm = [];
        $open = [];
        $openByPage = [];

        foreach ($surplus as $word => $count) {
            $baseForm = WordSplitter::baseFormOf((string) $word);

            if ($count <= 0 || mb_strlen($baseForm) !== 1) {
                continue;
            }

            $wordsByBaseForm[$baseForm][] = (string) $word;
            $open[$word] = $count;
            $earlierPages = $earlier->pagesOf((string) $word);

            foreach ($later->pagesOf((string) $word) as $page => $laterCount) {
                $surplusOnPage = $laterCount - ($earlierPages[$page] ?? 0);

                if ($surplusOnPage > 0) {
                    $openByPage[$page][$word] = $surplusOnPage;
                }
            }
        }

        return new self($wordsByBaseForm, $open, $openByPage);
    }

    /** @param list<string> $baseForms the letters of a word, one base form each */
    public function canSpellOnPage(array $baseForms, int $page): bool
    {
        foreach (array_count_values($baseForms) as $baseForm => $needed) {
            $available = 0;

            foreach ($this->wordsByBaseForm[$baseForm] ?? [] as $word) {
                $available += $this->openCountOnPage($word, $page);
            }

            if ($available < $needed) {
                return false;
            }
        }

        return true;
    }

    /**
     * Takes one open word for each letter on the page; call it only after canSpellOnPage.
     *
     * @param list<string> $baseForms
     */
    public function takeOnPage(array $baseForms, int $page): void
    {
        foreach ($baseForms as $baseForm) {
            foreach ($this->wordsByBaseForm[$baseForm] as $word) {
                if ($this->openCountOnPage($word, $page) > 0) {
                    --$this->open[$word];
                    --$this->openByPage[$page][$word];

                    break;
                }
            }
        }
    }

    /** @return array<array-key, int> word => open count in the whole comparison, for every word of a single character */
    public function openCounts(): array
    {
        return $this->open;
    }

    private function openCountOnPage(string $word, int $page): int
    {
        return min($this->open[$word], $this->openByPage[$page][$word] ?? 0);
    }
}
