<?php

declare(strict_types=1);

namespace PdfReader\Completeness;

/**
 * What became of the words of an earlier state in a later one. Every earlier word is counted in exactly one of
 * `found`, `joined`, `split` and `lost`, so their sum is the number of earlier words.
 *
 * The word keys of the arrays are ints for words of digits (PHP turns numeric string keys into ints): cast a key with
 * (string).
 *
 * @internal Used by the corpus tool; becomes part of the conversion in part 8b.
 */
final readonly class WordDifference
{
    /**
     * @param int                                   $found        earlier words that the later state holds as they are
     * @param int                                   $joined       earlier words that are part of a longer word of the later state
     * @param int                                   $split        earlier words that the later state holds cut into pieces (two or three parts, or single letters of a spaced word)
     * @param int                                   $lost         earlier words that the later state does not hold
     * @param int                                   $surplus      later words that the earlier state does not hold
     * @param array<array-key, int>                 $lostWords    word => how often it is lost
     * @param array<array-key, int>                 $surplusWords word => how often it is surplus
     * @param array<int, array<array-key, int>>     $lostByPage   page of the earlier state => word => count
     */
    public function __construct(
        public int $found,
        public int $joined,
        public int $split,
        public int $lost,
        public int $surplus,
        public array $lostWords,
        public array $surplusWords,
        public array $lostByPage,
    ) {}
}
