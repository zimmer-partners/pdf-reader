<?php

declare(strict_types=1);

namespace PdfReader\Completeness;

/**
 * The words of one state of a document as a multiset: how often each word occurs and on which pages. The order of the
 * words is not kept; the word measure only asks how many of each arrive.
 *
 * PHP turns a numeric string key into an int: a word of digits ("2024") is an int key in the arrays this class
 * returns, so callers cast a key with (string). Lookups by a string work either way.
 *
 * Uses no other class of the library but `WordSplitter`: the corpus tool loads it against old git states.
 *
 * @internal Used by the corpus tool; becomes part of the conversion in part 8b.
 */
final readonly class WordBag
{
    /**
     * @param array<array-key, int>            $countByWord word => how often it occurs (a word of digits is an int key)
     * @param array<array-key, array<int, int>> $pagesByWord word => page => how often it occurs on that page
     * @param int                              $total       number of words
     */
    private function __construct(
        private array $countByWord,
        private array $pagesByWord,
        private int $total,
    ) {}

    /** @param array<int, list<string>> $wordsByPage page number (1-based; 0 when unknown) => its words */
    public static function fromPages(array $wordsByPage): self
    {
        ksort($wordsByPage);
        $countByWord = [];
        $pagesByWord = [];
        $total = 0;

        foreach ($wordsByPage as $page => $words) {
            foreach ($words as $word) {
                $countByWord[$word] = ($countByWord[$word] ?? 0) + 1;
                $pagesByWord[$word][$page] = ($pagesByWord[$word][$page] ?? 0) + 1;
                ++$total;
            }
        }

        return new self($countByWord, $pagesByWord, $total);
    }

    /** @param array<int, string> $textByPage page number (1-based; 0 when unknown) => its text */
    public static function fromTexts(array $textByPage): self
    {
        return self::fromPages(array_map(WordSplitter::wordsOf(...), $textByPage));
    }

    /**
     * @param array<int, array<array-key, int>> $countsByPage page number => word => how often it occurs there (the shape
     *                                                        of `WordDifference::$lostByPage`; counts below 1 are none)
     */
    public static function fromCountsByPage(array $countsByPage): self
    {
        $wordsByPage = [];

        foreach ($countsByPage as $page => $counts) {
            foreach ($counts as $word => $count) {
                for ($i = 0; $i < $count; ++$i) {
                    $wordsByPage[$page][] = (string) $word;
                }
            }
        }

        return self::fromPages($wordsByPage);
    }

    /** A bag of the words of this bag and the other one, each on its pages. */
    public function mergedWith(self $other): self
    {
        $countByWord = $this->countByWord;
        $pagesByWord = $this->pagesByWord;

        foreach ($other->pagesByWord as $word => $pages) {
            $countByWord[$word] = ($countByWord[$word] ?? 0) + $other->countByWord[$word];

            foreach ($pages as $page => $count) {
                $pagesByWord[$word][$page] = ($pagesByWord[$word][$page] ?? 0) + $count;
            }

            ksort($pagesByWord[$word]);
        }

        return new self($countByWord, $pagesByWord, $this->total + $other->total);
    }

    public function countOf(string $word): int
    {
        return $this->countByWord[$word] ?? 0;
    }

    public function total(): int
    {
        return $this->total;
    }

    /** @return array<array-key, int> word => count, in the order of their first occurrence (a word of digits is an int key) */
    public function counts(): array
    {
        return $this->countByWord;
    }

    /** @return array<int, int> page => count of the word on it, by page number */
    public function pagesOf(string $word): array
    {
        return $this->pagesByWord[$word] ?? [];
    }
}
