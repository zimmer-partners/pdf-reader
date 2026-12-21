<?php

declare(strict_types=1);

namespace PdfReader\Completeness;

/**
 * Compares the words of an earlier state of a document (the words of pdftotext, pages from 1) with those of a later one
 * (the result; page 0 is the unknown page, the blocks of the plain path) page by page, so a word only counts as arrived
 * when it arrived on its page or near it. `WordComparison` compares the whole documents as multisets: a word lost on
 * page 3 is matched by the same word anywhere else, and short pieces reconcile words across the whole document.
 *
 * A word missing on page n of the earlier state is taken, in this order:
 *
 * 1. from the same page of the later state;
 * 2. from the page before or the page after (a paragraph that runs over a page break stands on its first page; a
 *    heading carried to the next page), also where the neighbour holds the word for its own page and that page takes
 *    one of its own neighbour instead (`NearPageMatching` finds, for each word, the matching of steps 1 and 2 that matches
 *    the most words with the fewest on a neighbour, and says why a greedy order of taking does not do);
 * 3. from page 0 of the later state (a block without page; on the plain path every word);
 * 4. then, page by page in ascending order, the reshaped words, with `WordComparison::compare()` so that a word only
 *    meets the later words of its own page, of its neighbours and of page 0: first the open missing words of page n
 *    alone against the open later words of the pages n, n-1 and n+1 and of page 0; then, where both still miss words,
 *    the open missing words of pages n and n+1 together against the later pages n and n+1 and page 0 (both are within
 *    one page of both, so a word hyphenated over a page break, "Aus-" on n and "schuss" on n+1, is joined with a
 *    "Ausschuss" on n or n+1). The later words of page 0 are put on page n, so the letters of a word spaced out on the
 *    plain path spell a word missing on page n. Its `lostByPage` are the open missing words afterwards; the surplus it
 *    used (its input less its `surplusWords`) is taken from the later pages in the order given, page 0 last. Its
 *    `joined` and `split` add up.
 *
 * 5. last, the words of a long block (`WordBag::wordsOfLongBlocks()`: a block that runs over two or more page breaks,
 *    up to the page of the next block) that are still open on its start page: a word still missing on a page two or
 *    more pages after the start, up to the page of the next block and at most MAX_PAGES_A_BLOCK_RUNS_ON pages after
 *    the start, is taken from them, as often as the block holds it. The pages go in ascending order, and a page takes
 *    first from the block that can serve no page after it soonest (the smallest of its start plus the bound and the
 *    page of its next block, then the earlier start), so a block that a later page can still use is kept for it. Only
 *    whole words are taken, and only after step 4, so this step finds words that would be lost otherwise and never
 *    takes a word that another step used: no word is lost that was not lost without it.
 *
 *    What a block allows is a count per word, not its own instances: the later words of the start page are one count
 *    per word, so a word put back on the start page (the account puts back removed text) or the same word of another
 *    block of that page can be taken as long as the long block holds the word as often. A block followed by a gap of
 *    pages without blocks (pages of images) runs on to the next block although it may end before the gap, and the
 *    bound does not stop a chance match two pages away. These are the limits of a span told by the next block.
 *
 * Steps 1 to 3 run for every page before the next step starts.
 *
 * An earlier word on page 0 (only in tests) may be taken from any page in step 3, and in step 4 it is compared with all
 * open later words, put on page 0.
 *
 * `found` counts the words taken in steps 1 to 3 and 5; `found + joined + split + lost` is the total of the earlier bag (a
 * `\LogicException` otherwise, so a fault of the matcher never shifts the numbers silently).
 *
 * Uses no other class of the library but its own namespace: the corpus tool loads it against old git states.
 *
 * @internal Used by the word account of the conversion and the corpus tool.
 */
final class PageWordMatching
{
    /**
     * The most pages after its start page that a word of a long block may stand on. Measured on the four corpora
     * (2026-12-21; 74 words of 6 documents were lost because of it, e.g. a caption glued into a paragraph two pages
     * before, the last page of a bill paragraph over two page breaks): every such word stood two pages after the start.
     * The longer blocks (up to seven pages before the next block) were all followed by pages without text of the layout
     * (images, rotated tables, empty pages), where a word found would be found by chance. Three pages allow a paragraph
     * over three page breaks and keep a contents list or a paragraph glued over many pages from taking the words of
     * pages far from it.
     */
    public const MAX_PAGES_A_BLOCK_RUNS_ON = 3;

    private const UNKNOWN_PAGE = 0;

    /** @var array<int, array<array-key, int>> page of the earlier state => word => open count */
    private array $missing = [];

    /** @var array<int, array<array-key, int>> page of the later state => word => open count */
    private array $open = [];

    /**
     * @var array<int, array<int, array<array-key, int>>> start page => page of the next block => word => count step 5 may
     *                                                    still take
     */
    private array $openWordsOfLongBlocks = [];

    /** @var array<array-key, int> the open later words of page 0 that step 4 may use (ReshapeCandidates) */
    private array $candidatesOfTheUnknownPage = [];

    private int $joined = 0;

    private int $split = 0;

    public function compare(WordBag $earlier, WordBag $later): WordDifference
    {
        $this->missing = self::countsByPageOf($earlier);
        $this->open = self::countsByPageOf($later);
        $this->openWordsOfLongBlocks = $later->wordsOfLongBlocks();
        $this->joined = 0;
        $this->split = 0;

        $found = $this->takeFromTheNearPages($earlier, $later) + $this->takeFromTheUnknownPage();
        $this->candidatesOfTheUnknownPage = ReshapeCandidates::among($this->wordsStillMissing(), $this->open[self::UNKNOWN_PAGE] ?? []);
        $this->reconcileReshapedWordsPageByPage();
        $this->reconcileReshapedWordsOfTheUnknownPage();
        $found += $this->takeFromTheLongBlocks();

        return $this->differenceWith($found, $earlier->total());
    }

    /** @return list<array-key> the words that any earlier page still misses */
    private function wordsStillMissing(): array
    {
        $words = [];

        foreach ($this->missing as $counts) {
            foreach ($counts as $word => $count) {
                if ($count > 0) {
                    $words[$word] = true;
                }
            }
        }

        return array_keys($words);
    }

    /** @return array<int, array<array-key, int>> page => word => count, by page number */
    private static function countsByPageOf(WordBag $bag): array
    {
        $countsByPage = [];

        foreach (array_keys($bag->counts()) as $word) {
            foreach ($bag->pagesOf((string) $word) as $page => $count) {
                $countsByPage[$page][$word] = $count;
            }
        }

        ksort($countsByPage);

        return $countsByPage;
    }

    /**
     * Steps 1 and 2: every word that the earlier state holds on pages from 1 is matched with the later pages from 1 by
     * `NearPageMatching`; an earlier word without page takes from the unknown later page.
     *
     * The pages of a word are read from the bags, not from a copy of the open counts by word: taking from the unknown
     * page touches only page 0, so the counts from page 1 are still those of the bags, and a second copy of both bags
     * cost a large document (bl-afp) many megabytes at the peak of the check.
     */
    private function takeFromTheNearPages(WordBag $earlier, WordBag $later): int
    {
        $taken = $this->take(self::UNKNOWN_PAGE, self::UNKNOWN_PAGE);

        foreach (array_keys($earlier->counts()) as $word) {
            $earlierPages = self::pagesFromTheFirst($earlier->pagesOf((string) $word));
            $laterPages = self::pagesFromTheFirst($later->pagesOf((string) $word));

            if ($earlierPages === [] || $laterPages === []) {
                continue;
            }

            $matching = NearPageMatching::match($earlierPages, $laterPages);
            $taken += $matching['found'];

            foreach ($earlierPages as $page => $count) {
                $this->missing[$page][$word] = $matching['missing'][$page] ?? 0;
            }

            foreach ($laterPages as $page => $count) {
                $this->open[$page][$word] = $matching['open'][$page] ?? 0;
            }
        }

        return $taken;
    }

    /**
     * @param array<int, int> $countByPage page => count of a word, by page number
     *
     * @return array<int, int> the pages from 1 with a count above 0
     */
    private static function pagesFromTheFirst(array $countByPage): array
    {
        unset($countByPage[self::UNKNOWN_PAGE]);

        return array_filter($countByPage, static fn(int $count): bool => $count > 0);
    }

    /** Takes from the unknown later page; an earlier word without page also from any later page, ascending. */
    private function takeFromTheUnknownPage(): int
    {
        $taken = 0;

        foreach (array_keys($this->missing) as $page) {
            $taken += $this->take($page, self::UNKNOWN_PAGE);
        }

        if (isset($this->missing[self::UNKNOWN_PAGE])) {
            foreach (array_keys($this->open) as $laterPage) {
                $taken += $this->take(self::UNKNOWN_PAGE, $laterPage);
            }
        }

        return $taken;
    }

    /** Step 5: takes the missing words of every page from the long blocks that run on to it; returns how many. */
    private function takeFromTheLongBlocks(): int
    {
        $taken = 0;

        foreach (array_keys($this->missing) as $page) {
            if ($page === self::UNKNOWN_PAGE) {
                continue;
            }

            foreach ($this->longBlocksReaching($page) as [$start, $pageOfTheNextBlock]) {
                $taken += $this->takeFromALongBlock($page, $start, $pageOfTheNextBlock);
            }
        }

        return $taken;
    }

    /**
     * The long blocks that run on to the page, two or more and at most MAX_PAGES_A_BLOCK_RUNS_ON pages after their start
     * (the neighbouring page is steps 1 and 2), the one that can serve no later page soonest first.
     *
     * @return list<array{int, int}> start page and page of the next block of each
     */
    private function longBlocksReaching(int $page): array
    {
        $blocks = [];

        for ($start = $page - self::MAX_PAGES_A_BLOCK_RUNS_ON; $start <= $page - 2; ++$start) {
            foreach (array_keys($this->openWordsOfLongBlocks[$start] ?? []) as $pageOfTheNextBlock) {
                if ($pageOfTheNextBlock >= $page) {
                    $blocks[] = [$start, $pageOfTheNextBlock];
                }
            }
        }

        usort($blocks, static fn(array $one, array $other): int => [min($one[0] + self::MAX_PAGES_A_BLOCK_RUNS_ON, $one[1]), $one[0]]
            <=> [min($other[0] + self::MAX_PAGES_A_BLOCK_RUNS_ON, $other[1]), $other[0]]);

        return $blocks;
    }

    /** Takes the words the page misses that the long block still holds open on its start page; returns how many. */
    private function takeFromALongBlock(int $earlierPage, int $start, int $pageOfTheNextBlock): int
    {
        $taken = 0;

        foreach ($this->missing[$earlierPage] as $word => $count) {
            $share = min($count, $this->open[$start][$word] ?? 0, $this->openWordsOfLongBlocks[$start][$pageOfTheNextBlock][$word] ?? 0);

            if ($share > 0) {
                $this->missing[$earlierPage][$word] -= $share;
                $this->open[$start][$word] -= $share;
                $this->openWordsOfLongBlocks[$start][$pageOfTheNextBlock][$word] -= $share;
                $taken += $share;
            }
        }

        return $taken;
    }

    /** Takes the open later words of a page that the earlier page misses; returns how many. */
    private function take(int $earlierPage, int $laterPage): int
    {
        $taken = 0;

        foreach ($this->missing[$earlierPage] ?? [] as $word => $count) {
            $share = min($count, $this->open[$laterPage][$word] ?? 0);

            if ($share > 0) {
                $this->missing[$earlierPage][$word] -= $share;
                $this->open[$laterPage][$word] -= $share;
                $taken += $share;
            }
        }

        return $taken;
    }

    private function reconcileReshapedWordsPageByPage(): void
    {
        $pages = array_filter(array_keys($this->missing), static fn(int $page): bool => $page !== self::UNKNOWN_PAGE);

        if ($pages === []) {
            return;
        }

        for ($page = min($pages); $page <= max($pages); ++$page) {
            if ($this->countMissingOn([$page]) > 0) {
                $this->reconcile([$page], $this->offers([$page, $page - 1, $page + 1], [$page]), $page);
            }

            if ($this->countMissingOn([$page]) > 0 && $this->countMissingOn([$page + 1]) > 0) {
                $this->reconcile([$page, $page + 1], $this->offers([$page, $page + 1], [$page, $page + 1]), $page);
            }
        }
    }

    private function reconcileReshapedWordsOfTheUnknownPage(): void
    {
        if ($this->countMissingOn([self::UNKNOWN_PAGE]) > 0) {
            $this->reconcile([self::UNKNOWN_PAGE], $this->open, self::UNKNOWN_PAGE);
        }
    }

    /**
     * The open later words of the given pages and of page 0, in the order the used ones are taken (page 0 last), each
     * without the words that the earlier pages still miss as they are (all of their count: one left would be found as
     * it is by `WordComparison`, which steps 1 to 3 did not do on purpose).
     *
     * @param list<int> $laterPages
     * @param list<int> $earlierPages
     *
     * @return array<int, array<array-key, int>> later page => word => count
     */
    private function offers(array $laterPages, array $earlierPages): array
    {
        $offers = [];

        foreach ([...$laterPages, self::UNKNOWN_PAGE] as $laterPage) {
            if ($laterPage >= self::UNKNOWN_PAGE && !isset($offers[$laterPage])) {
                $open = $this->open[$laterPage] ?? [];
                $usable = $laterPage === self::UNKNOWN_PAGE ? array_intersect_key($open, $this->candidatesOfTheUnknownPage) : $open;
                $offers[$laterPage] = $this->withoutTheWordsMissingOn($usable, $earlierPages);
            }
        }

        return $offers;
    }

    /**
     * Compares the open missing words of the earlier pages with the later words offered and takes the result over: the
     * lost words stay open on their pages, the used surplus is taken from the offered pages in their order.
     *
     * @param list<int>                         $earlierPages
     * @param array<int, array<array-key, int>> $contributions later page => word => count, in the order of taking
     * @param int                               $page          the page the words of page 0 are put on
     */
    private function reconcile(array $earlierPages, array $contributions, int $page): void
    {
        $missing = [];

        foreach ($earlierPages as $earlierPage) {
            $missing[$earlierPage] = $this->missing[$earlierPage] ?? [];
        }

        $later = self::bagOfTheContributions($contributions, $page);
        $difference = (new WordComparison())->compare(WordBag::fromCountsByPage($missing), $later);
        $this->joined += $difference->joined;
        $this->split += $difference->split;

        foreach ($earlierPages as $earlierPage) {
            if (isset($this->missing[$earlierPage])) {
                $this->missing[$earlierPage] = $difference->lostByPage[$earlierPage] ?? [];
            }
        }

        $this->takeUsedSurplus($later->counts(), $difference->surplusWords, $contributions);
    }

    /**
     * The later bag of the offered words: each on its page, the words of page 0 on the given page (on the unknown page
     * itself every offered word stands on page 0).
     *
     * @param array<int, array<array-key, int>> $contributions
     */
    private static function bagOfTheContributions(array $contributions, int $page): WordBag
    {
        $countsByPage = [];

        foreach ($contributions as $laterPage => $counts) {
            $onPage = $laterPage === self::UNKNOWN_PAGE || $page === self::UNKNOWN_PAGE ? $page : $laterPage;

            foreach ($counts as $word => $count) {
                $countsByPage[$onPage][$word] = ($countsByPage[$onPage][$word] ?? 0) + $count;
            }
        }

        return WordBag::fromCountsByPage($countsByPage);
    }

    /**
     * @param array<array-key, int>             $input         word => count of the later bag
     * @param array<array-key, int>             $surplus       word => count it left over
     * @param array<int, array<array-key, int>> $contributions later page => word => count offered, in the order of taking
     */
    private function takeUsedSurplus(array $input, array $surplus, array $contributions): void
    {
        foreach ($input as $word => $count) {
            $used = $count - ($surplus[$word] ?? 0);

            foreach ($contributions as $laterPage => $counts) {
                $share = min($used, $counts[$word] ?? 0);

                if ($share > 0) {
                    $this->open[$laterPage][$word] -= $share;
                    $used -= $share;
                }
            }
        }
    }

    /**
     * @param array<array-key, int> $counts word => count
     * @param list<int>             $pages
     *
     * @return array<array-key, int> the counts without every word the earlier pages still miss (all of its count: one
     *                               left would be found as it is by `WordComparison`)
     */
    private function withoutTheWordsMissingOn(array $counts, array $pages): array
    {
        foreach ($pages as $page) {
            foreach ($this->missing[$page] ?? [] as $word => $count) {
                if ($count > 0) {
                    unset($counts[$word]);
                }
            }
        }

        return $counts;
    }

    /** @param list<int> $pages */
    private function countMissingOn(array $pages): int
    {
        $count = 0;

        foreach ($pages as $page) {
            $count += array_sum($this->missing[$page] ?? []);
        }

        return $count;
    }

    private function differenceWith(int $found, int $total): WordDifference
    {
        // In the order of the words, as WordComparison gives them, not in the order the matching took them.
        $lostByPage = array_map(self::inWordOrder(...), self::withoutEmptyCounts($this->missing));
        $surplusByPage = self::withoutEmptyCounts($this->open);
        $lostWords = self::inWordOrder(self::summedOverPages($lostByPage));
        $surplusWords = self::inWordOrder(self::summedOverPages($surplusByPage));
        $lost = array_sum($lostWords);

        if ($found + $this->joined + $this->split + $lost !== $total) {
            throw new \LogicException(sprintf(
                'The page matching of words counted %d found, %d joined, %d split and %d lost of %d words.',
                $found,
                $this->joined,
                $this->split,
                $lost,
                $total,
            ));
        }

        return new WordDifference(
            $found,
            $this->joined,
            $this->split,
            $lost,
            array_sum($surplusWords),
            $lostWords,
            $surplusWords,
            $lostByPage,
        );
    }

    /**
     * @param array<array-key, int> $counts word => count
     *
     * @return array<array-key, int> the same counts, ordered by the word (byte order)
     */
    private static function inWordOrder(array $counts): array
    {
        ksort($counts, SORT_STRING);

        return $counts;
    }

    /**
     * @param array<int, array<array-key, int>> $countsByPage
     *
     * @return array<int, array<array-key, int>> without counts below 1 and without empty pages, by page number
     */
    private static function withoutEmptyCounts(array $countsByPage): array
    {
        $result = [];

        foreach ($countsByPage as $page => $counts) {
            $counts = array_filter($counts, static fn(int $count): bool => $count > 0);

            if ($counts !== []) {
                $result[$page] = $counts;
            }
        }

        ksort($result);

        return $result;
    }

    /**
     * @param array<int, array<array-key, int>> $countsByPage
     *
     * @return array<array-key, int> word => count over all pages
     */
    private static function summedOverPages(array $countsByPage): array
    {
        $sums = [];

        foreach ($countsByPage as $counts) {
            foreach ($counts as $word => $count) {
                $sums[$word] = ($sums[$word] ?? 0) + $count;
            }
        }

        return $sums;
    }
}
