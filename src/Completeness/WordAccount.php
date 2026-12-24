<?php

declare(strict_types=1);

namespace PdfReader\Completeness;

/**
 * The end-to-end account of the words of pdftotext in a result: found, joined, split, removed rightly, lost with a
 * reason (by reason and page) and lost without a reason (by page). The conversion and the corpus tool count with it,
 * page by page (`PageWordMatching`).
 *
 * First the words of the source are compared with the result; `found`, `joined`, `split` and `surplus` are those of this
 * comparison. Then the words of the text removed rightly are put back, each on its page: the fall of `lost` is
 * `removedRightly`. Then the words of each loss reason, in the byte order of the reason names, each on top of what was
 * put back before: the fall is that reason's count. Where putting words back loses more than the comparison before (a
 * removed word that the result glued to its neighbour no longer reconciles the glued word), the comparison before
 * stands and the fall is 0. What the last comparison still misses is lost without a reason, but for the letters of a
 * slanted watermark.
 *
 * pdftotext cuts a slanted watermark into pieces of one or two letters, more pieces than the comparison joins to one word
 * (`WordComparison::MAX_PARTS_OF_A_RESHAPED_WORD`). So last, the lost words of at most LONGEST_PIECE_OF_A_SLANTED_WORD
 * letters of a page count as removed rightly when all of them together have exactly the letters of the watermarks removed
 * on that page (without accents; case counts), all of them or none. A watermark whose word pdftotext writes whole on the
 * page (a level one) is accounted for already and takes no part: of each word only as many as the page has more often as
 * a watermark than in pdftotext. So the letters stay lost where the text of the page holds the same word. They also stay
 * lost where the comparison took some of them already, because it joined a few pieces to a word of the result or matched
 * one to a spare letter of the document: what is left no longer spells the watermark.
 *
 * The fall of a reason per page is the lost words of the page before less after. A page where it is negative (putting
 * the words back cost that page a word) counts 0; the words this adds to the other pages over the total fall are taken
 * off the pages with the largest fall first (then the lowest page number), so the pages of a reason add up to its count.
 *
 * `words = found + joined + split + removedRightly + sum(lostWithReason) + lostWithoutReason` (a `\LogicException`
 * otherwise).
 *
 * Uses no other class of the library but its own namespace: the corpus tool loads it against old git states.
 *
 * @internal Used by the reading report of the conversion and the corpus tool.
 */
final readonly class WordAccount
{
    /** Measured on the six pages with a slanted watermark: 36 + 39 pieces, 72 of one letter and 3 of two. */
    private const int LONGEST_PIECE_OF_A_SLANTED_WORD = 2;

    /**
     * @param array<int, array<array-key, int>> $lostWithoutReasonByPage page => word => count
     * @param array<string, int>                $lostWithReason          reason => words, reasons in byte order, only reasons above 0
     * @param array<int, array<string, int>>    $lostWithReasonByPage    page => reason => words, by page number
     */
    public function __construct(
        public int $words,
        public int $found,
        public int $joined,
        public int $split,
        public int $surplus,
        public int $removedRightly,
        public array $lostWithReason,
        public array $lostWithReasonByPage,
        public int $lostWithoutReason,
        public array $lostWithoutReasonByPage,
    ) {}

    /**
     * @param WordBag                $source       the words of pdftotext by page
     * @param WordBag                $document     the words of the result by page (page 0: unknown)
     * @param WordBag                $rightful     the words of the entries removed rightly, by page
     * @param array<string, WordBag> $lossByReason reason => the words of its loss entries, by page
     * @param WordBag|null           $watermarks   the words of the watermarks among the entries removed rightly, by page
     */
    public static function of(WordBag $source, WordBag $document, WordBag $rightful, array $lossByReason, ?WordBag $watermarks = null): self
    {
        $first = (new PageWordMatching())->compare($source, $document);
        $current = ['words' => $document, 'difference' => $first];
        $removedRightly = self::putBack($source, $current, $rightful);
        $lostWithReason = [];
        $lostWithReasonByPage = [];
        ksort($lossByReason, SORT_STRING);

        foreach ($lossByReason as $reason => $words) {
            $before = $current['difference']->lostByPage;
            $fall = self::putBack($source, $current, $words);

            if ($fall > 0) {
                $lostWithReason[$reason] = $fall;

                foreach (self::fallByPage($before, $current['difference']->lostByPage, $fall) as $page => $count) {
                    $lostWithReasonByPage[$page][$reason] = $count;
                }
            }
        }

        ksort($lostWithReasonByPage);
        $last = $current['difference'];
        $lostWithoutReasonByPage = $watermarks === null ? $last->lostByPage : self::withoutTheLettersOfWatermarks($last->lostByPage, $watermarks, $source);
        $lettersOfWatermarks = self::countWords($last->lostByPage) - self::countWords($lostWithoutReasonByPage);
        $account = new self(
            $source->total(),
            $first->found,
            $first->joined,
            $first->split,
            $first->surplus,
            $removedRightly + $lettersOfWatermarks,
            $lostWithReason,
            $lostWithReasonByPage,
            $last->lost - $lettersOfWatermarks,
            $lostWithoutReasonByPage,
        );
        $account->assertEveryWordIsCountedOnce();

        return $account;
    }

    /**
     * Compares the source with the words put back into the current words and takes the comparison over when it loses
     * no more than the current one.
     *
     * @param array{words: WordBag, difference: WordDifference} $current
     *
     * @return int how many lost words the words put back account for
     */
    private static function putBack(WordBag $source, array &$current, WordBag $wordsToPutBack): int
    {
        if ($wordsToPutBack->total() === 0) {
            return 0;
        }

        $withWordsPutBack = $current['words']->mergedWith($wordsToPutBack);
        $after = (new PageWordMatching())->compare($source, $withWordsPutBack);
        $fall = $current['difference']->lost - $after->lost;

        if ($fall < 0) {
            return 0;
        }

        $current = ['words' => $withWordsPutBack, 'difference' => $after];

        return $fall;
    }

    /**
     * @param array<int, array<array-key, int>> $lostByPage page => word => count
     *
     * @return array<int, array<array-key, int>> the same without the pieces that spell the watermarks of their page
     */
    private static function withoutTheLettersOfWatermarks(array $lostByPage, WordBag $watermarks, WordBag $source): array
    {
        $watermarksByPage = self::findWatermarksNotWrittenWhole($watermarks, $source);

        foreach (array_intersect_key($lostByPage, $watermarksByPage) as $page => $lostWords) {
            $pieces = array_filter(
                $lostWords,
                static fn(int|string $word): bool => mb_strlen(WordSplitter::baseFormOf((string) $word)) <= self::LONGEST_PIECE_OF_A_SLANTED_WORD,
                ARRAY_FILTER_USE_KEY,
            );

            if (self::countLetters($pieces) === self::countLetters($watermarksByPage[$page])) {
                $lostByPage[$page] = array_diff_key($lostWords, $pieces);
            }
        }

        return array_filter($lostByPage);
    }

    /**
     * @return array<int, array<array-key, int>> page => word => how much more often it is a watermark there than pdftotext
     *                                           writes it, only counts above 0
     */
    private static function findWatermarksNotWrittenWhole(WordBag $watermarks, WordBag $source): array
    {
        $wordsByPage = [];

        foreach (array_keys($watermarks->counts()) as $word) {
            $countsInTheSource = $source->pagesOf((string) $word);

            foreach ($watermarks->pagesOf((string) $word) as $page => $count) {
                $countNotWrittenWhole = $count - ($countsInTheSource[$page] ?? 0);

                if ($countNotWrittenWhole > 0) {
                    $wordsByPage[$page][$word] = $countNotWrittenWhole;
                }
            }
        }

        return $wordsByPage;
    }

    /**
     * @param array<array-key, int> $words word => count
     *
     * @return array<array-key, int> letter of the base forms => count, in byte order
     */
    private static function countLetters(array $words): array
    {
        $letters = [];

        foreach ($words as $word => $count) {
            foreach (mb_str_split(WordSplitter::baseFormOf((string) $word)) as $letter) {
                $letters[$letter] = ($letters[$letter] ?? 0) + $count;
            }
        }

        ksort($letters, SORT_STRING);

        return $letters;
    }

    /**
     * @param array<int, array<array-key, int>> $wordsByPage page => word => count
     */
    private static function countWords(array $wordsByPage): int
    {
        return array_sum(array_map(array_sum(...), $wordsByPage));
    }

    /**
     * @param array<int, array<array-key, int>> $before page => word => count
     * @param array<int, array<array-key, int>> $after  page => word => count
     *
     * @return array<int, int> page => fall, only pages above 0, adding up to the total fall
     */
    private static function fallByPage(array $before, array $after, int $total): array
    {
        $falls = [];

        foreach ($before as $page => $counts) {
            $fall = array_sum($counts) - array_sum($after[$page] ?? []);

            if ($fall > 0) {
                $falls[$page] = $fall;
            }
        }

        $pages = array_keys($falls);
        usort($pages, static fn(int $a, int $b): int => [$falls[$b], $a] <=> [$falls[$a], $b]);
        $excess = array_sum($falls) - $total;

        foreach ($pages as $page) {
            $cut = min($excess, $falls[$page]);
            $falls[$page] -= $cut;
            $excess -= $cut;
        }

        return array_filter($falls, static fn(int $fall): bool => $fall > 0);
    }

    private function assertEveryWordIsCountedOnce(): void
    {
        $counted = $this->found + $this->joined + $this->split + $this->removedRightly + array_sum($this->lostWithReason) + $this->lostWithoutReason;
        $byPage = array_sum(array_map(array_sum(...), $this->lostWithReasonByPage));

        if ($counted !== $this->words || $byPage !== array_sum($this->lostWithReason)) {
            throw new \LogicException(sprintf(
                'The word account counted %d of %d words, and %d of %d lost with a reason by page.',
                $counted,
                $this->words,
                $byPage,
                array_sum($this->lostWithReason),
            ));
        }
    }
}
