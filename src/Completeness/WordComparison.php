<?php

declare(strict_types=1);

namespace PdfReader\Completeness;

/**
 * Compares the words of an earlier state of a document with those of a later one: which arrive, which are lost, which
 * are new. A word that the later state joined with its neighbours ("Aus-" and "schuss" to "Ausschuss") or cut into
 * pieces ("für" to "f" and "ur" by a loose accent) is not lost: the pieces are matched by their base form (without
 * accents and marks), as long as the whole is cut into at most `MAX_PARTS_OF_A_RESHAPED_WORD` parts. Case counts.
 *
 * A cut never lies between two digits: numbers are short and many, so a number cut or glued at a digit ("120 000",
 * "2024") matches unrelated numbers of the document by chance and would hide a lost word (on unrelated documents most
 * of the words reconciled by chance were such numbers). A cut between a digit and a letter ("Statistik" and "3") is
 * kept. A whole word longer than `MAX_LENGTH_OF_A_RESHAPED_WORD` characters is not reconciled (it counts as lost or
 * surplus), because the search for its cuts grows with the square of its length.
 *
 * A cut has at most one part of a single character ("f" and "ur", "Statistik" and "3", "1" and "er"; not "z" and "u"):
 * stray single letters and digits are many in a document, and cuts made of them matched unrelated words by chance.
 * Measured on four pairs of unrelated documents (the words of one against those of the other): the share of the
 * unmatched words that counted as joined or split fell from 12.5 % to 2.3 % on the worst pair and is at most 3.7 % on
 * all four (it was 3.2 % to 12.5 %).
 *
 * A letter-spaced word ("u n v e r ä n d e r t" for "unverändert") is cut into more parts than the rule allows: after
 * the cuts are matched, a missing word of at least `MIN_LENGTH_OF_A_SPACED_WORD` letters whose base form is made up,
 * letter by letter, of open surplus words of a single letter counts as split, and those letters are taken (each letter
 * of the word needs an open one; "Rente" twice needs two "e" per word). Without it a heading set in spaced capitals or
 * a spaced word of a table counted every time as lost and its letters as surplus (161 of the 193 lost words of one
 * document of the general corpus). Only words of letters are matched so, for the reason of the digits above; shorter
 * words are lost. The letters must stand on a page where the word is missing (the earlier state holds it there more
 * often than the later one) and be surplus on that same page, so the letters of a signature block on page 5 do not
 * explain a word missing on page 1 (page 0, unknown, matches only page 0). The longest missing words take their letters
 * first, so a short word missing on the page (of a running header) does not take the letters of a long spaced one.
 *
 * Words are matched in the order of the words (byte order), never in the order the document holds them, so the same two
 * bags give the same difference however they were filled.
 *
 * A lost word is put on the pages of the earlier state where the later state holds it less often, less the words that
 * the spaced letters of a page reconciled.
 *
 * Uses no other class of the library but its own namespace: the corpus tool loads it against old git states.
 *
 * @internal Used by the corpus tool; becomes part of the conversion in part 8b.
 */
final class WordComparison
{
    public const MAX_PARTS_OF_A_RESHAPED_WORD = 3;

    public const MAX_LENGTH_OF_A_RESHAPED_WORD = 100;

    public const MIN_LENGTH_OF_A_SPACED_WORD = 4;

    private const LETTERS_PATTERN = '/^\p{L}+$/u';

    private const DIGIT_PATTERN = '/^\p{N}$/u';

    private const MAX_SINGLE_CHARACTER_PARTS_OF_A_CUT = 1;

    public function compare(WordBag $earlier, WordBag $later): WordDifference
    {
        // In the order of the words, not of the document: which whole takes which pieces, and which spaced word takes
        // the letters of a page, must not depend on the order the document holds them in.
        $missing = self::inWordOrder($this->countWordsMoreOftenIn($earlier, $later));
        $extra = self::inWordOrder($this->countWordsMoreOftenIn($later, $earlier));
        $found = $earlier->total() - array_sum($missing);

        // A longer later word is the whole, the missing earlier words are its pieces; a split is the other way round.
        $joined = $this->matchWholeWordsToTheirPieces($extra, $missing)['pieces'];
        $split = $this->matchWholeWordsToTheirPieces($missing, $extra)['wholes'];
        $reconciledByPage = $this->matchLetterSpacedWordsToTheirLetters($missing, $extra, $earlier, $later);
        $split += array_sum(array_map(array_sum(...), $reconciledByPage));

        $lostWords = array_filter($missing, static fn(int $count): bool => $count > 0);
        $surplusWords = array_filter($extra, static fn(int $count): bool => $count > 0);

        return new WordDifference(
            $found,
            $joined,
            $split,
            array_sum($lostWords),
            array_sum($surplusWords),
            $lostWords,
            $surplusWords,
            $this->assignLostWordsToPages($lostWords, $earlier, $later, $reconciledByPage),
        );
    }

    /**
     * @param array<array-key, int> $counts word => count
     *
     * @return array<array-key, int> the same counts, ordered by the word (byte order; a word of digits is an int key)
     */
    private static function inWordOrder(array $counts): array
    {
        uksort($counts, static fn(int|string $one, int|string $other): int => strcmp((string) $one, (string) $other));

        return $counts;
    }

    /** @return array<array-key, int> word => how much more often it occurs in the first bag than in the second */
    private function countWordsMoreOftenIn(WordBag $bag, WordBag $other): array
    {
        $surplus = [];

        foreach ($bag->counts() as $word => $count) {
            $otherCount = $other->countOf((string) $word);

            if ($count > $otherCount) {
                $surplus[$word] = $count - $otherCount;
            }
        }

        return $surplus;
    }

    /**
     * Takes every whole word that is open pieces cut apart off both counts.
     *
     * @param array<array-key, int> $wholes word => open count, lowered for each match
     * @param array<array-key, int> $pieces word => open count, lowered for each piece of a match
     *
     * @return array{wholes: int, pieces: int} how many wholes and pieces were matched
     */
    private function matchWholeWordsToTheirPieces(array &$wholes, array &$pieces): array
    {
        $piecesByBaseForm = $this->indexWordsByBaseForm($pieces);
        $matchedWholes = 0;
        $matchedPieces = 0;

        foreach (array_keys($wholes) as $word) {
            $baseForm = WordSplitter::baseFormOf((string) $word);

            if (mb_strlen($baseForm) > self::MAX_LENGTH_OF_A_RESHAPED_WORD) {
                continue;
            }

            while ($wholes[$word] > 0) {
                $cut = $this->findCutIntoOpenPieces($baseForm, $piecesByBaseForm, $pieces);

                if ($cut === null) {
                    break;
                }

                $this->takePiecesOfTheCut($cut, $piecesByBaseForm, $pieces);
                --$wholes[$word];
                ++$matchedWholes;
                $matchedPieces += \count($cut);
            }
        }

        return ['wholes' => $matchedWholes, 'pieces' => $matchedPieces];
    }

    /**
     * Takes every missing word that open surplus letters of a page where it is missing spell, letter by letter, off both
     * counts.
     *
     * @param array<array-key, int> $missing word => open count, lowered for each match
     * @param array<array-key, int> $extra   word => open count, lowered for each letter of a match
     *
     * @return array<array-key, array<int, int>> word => page => how often it was matched there
     */
    private function matchLetterSpacedWordsToTheirLetters(array &$missing, array &$extra, WordBag $earlier, WordBag $later): array
    {
        $pool = SingleLetterPool::ofSurplusWords($extra, $earlier, $later);
        $reconciledByPage = [];

        foreach ($this->collectSpaceableWordsLongestFirst($missing) as $word => $letters) {
            foreach ($this->shortfallsByPage((string) $word, $earlier, $later) as $page => $shortfall) {
                for ($i = 0; $i < $shortfall && $missing[$word] > 0 && $pool->canSpellOnPage($letters, $page); ++$i) {
                    $pool->takeOnPage($letters, $page);
                    --$missing[$word];
                    $reconciledByPage[$word][$page] = ($reconciledByPage[$word][$page] ?? 0) + 1;
                }
            }
        }

        $extra = array_replace($extra, $pool->openCounts());

        return $reconciledByPage;
    }

    /**
     * The missing words that may be spaced out with their letters, the longest first (then by the word): a long word
     * spelled by the letters of a page is less likely chance than a short one, so a short missing word of the page
     * ("Bonn" of a running header) does not take the letters of a long spaced one ("B u n d e s m i n i s t e r").
     *
     * @param array<array-key, int> $missing word => open count
     *
     * @return array<array-key, list<string>> word => the base forms of its letters
     */
    private function collectSpaceableWordsLongestFirst(array $missing): array
    {
        $lettersByWord = [];

        foreach ($missing as $word => $count) {
            $letters = $count > 0 ? $this->lettersOfASpacedWord(WordSplitter::baseFormOf((string) $word)) : null;

            if ($letters !== null) {
                $lettersByWord[$word] = $letters;
            }
        }

        uksort(
            $lettersByWord,
            static fn(int|string $one, int|string $other): int => \count($lettersByWord[$other]) <=> \count($lettersByWord[$one])
                ?: strcmp((string) $one, (string) $other),
        );

        return $lettersByWord;
    }

    /** @return list<string>|null the letters of a base form that may be spaced out, null for one that may not */
    private function lettersOfASpacedWord(string $baseForm): ?array
    {
        $length = mb_strlen($baseForm);
        $isSpaceable = $length >= self::MIN_LENGTH_OF_A_SPACED_WORD
            && $length <= self::MAX_LENGTH_OF_A_RESHAPED_WORD
            && preg_match(self::LETTERS_PATTERN, $baseForm) === 1;

        return $isSpaceable ? mb_str_split($baseForm) : null;
    }

    /**
     * @param array<array-key, int> $counts word => count
     *
     * @return array<array-key, list<string>> base form => the words with it (a base form of digits is an int key)
     */
    private function indexWordsByBaseForm(array $counts): array
    {
        $index = [];

        foreach (array_keys($counts) as $word) {
            $index[WordSplitter::baseFormOf((string) $word)][] = (string) $word;
        }

        return $index;
    }

    /**
     * The first cut of the base form into two, else three (up to the maximum) parts that are all open pieces, with at
     * most one part of a single character.
     *
     * @param array<array-key, list<string>> $piecesByBaseForm
     * @param array<array-key, int>       $pieces           word => open count
     *
     * @return list<string>|null the base forms of the parts
     */
    private function findCutIntoOpenPieces(string $baseForm, array $piecesByBaseForm, array $pieces): ?array
    {
        for ($numberOfParts = 2; $numberOfParts <= self::MAX_PARTS_OF_A_RESHAPED_WORD; ++$numberOfParts) {
            foreach ($this->cutsIntoOpenPieces($baseForm, $numberOfParts, $piecesByBaseForm, $pieces) as $cut) {
                if ($this->hasFewSingleCharacterParts($cut) && $this->hasEnoughOpenPiecesFor($cut, $piecesByBaseForm, $pieces)) {
                    return $cut;
                }
            }
        }

        return null;
    }

    /**
     * The cuts of a text into the given number of non-empty parts of which each is an open piece (a part that occurs
     * twice in a cut is checked for two open counts later), none of them between two digits.
     *
     * @param array<array-key, list<string>> $piecesByBaseForm
     * @param array<array-key, int>       $pieces           word => open count
     *
     * @return \Generator<list<string>>
     */
    private function cutsIntoOpenPieces(string $text, int $numberOfParts, array $piecesByBaseForm, array $pieces): \Generator
    {
        $length = mb_strlen($text);

        if ($numberOfParts === 1) {
            if ($length > 0 && $this->countOpenPieces($text, $piecesByBaseForm, $pieces) > 0) {
                yield [$text];
            }

            return;
        }

        for ($headLength = 1; $headLength <= $length - ($numberOfParts - 1); ++$headLength) {
            if ($this->isBetweenTwoDigits($text, $headLength)) {
                continue;
            }

            $head = mb_substr($text, 0, $headLength);

            if ($this->countOpenPieces($head, $piecesByBaseForm, $pieces) === 0) {
                continue;
            }

            foreach ($this->cutsIntoOpenPieces(mb_substr($text, $headLength), $numberOfParts - 1, $piecesByBaseForm, $pieces) as $rest) {
                yield [$head, ...$rest];
            }
        }
    }

    /** @param list<string> $cut */
    private function hasFewSingleCharacterParts(array $cut): bool
    {
        $singleCharacterParts = array_filter($cut, static fn(string $part): bool => mb_strlen($part) === 1);

        return \count($singleCharacterParts) <= self::MAX_SINGLE_CHARACTER_PARTS_OF_A_CUT;
    }

    private function isBetweenTwoDigits(string $text, int $position): bool
    {
        return preg_match(self::DIGIT_PATTERN, mb_substr($text, $position - 1, 1)) === 1
            && preg_match(self::DIGIT_PATTERN, mb_substr($text, $position, 1)) === 1;
    }

    /**
     * @param list<string>                $cut
     * @param array<array-key, list<string>> $piecesByBaseForm
     * @param array<array-key, int>       $pieces           word => open count
     */
    private function hasEnoughOpenPiecesFor(array $cut, array $piecesByBaseForm, array $pieces): bool
    {
        foreach (array_count_values($cut) as $baseForm => $needed) {
            if ($this->countOpenPieces((string) $baseForm, $piecesByBaseForm, $pieces) < $needed) {
                return false;
            }
        }

        return true;
    }

    /**
     * @param array<array-key, list<string>> $piecesByBaseForm
     * @param array<array-key, int>       $pieces           word => open count
     */
    private function countOpenPieces(string $baseForm, array $piecesByBaseForm, array $pieces): int
    {
        $open = 0;

        foreach ($piecesByBaseForm[$baseForm] ?? [] as $word) {
            $open += $pieces[$word];
        }

        return $open;
    }

    /**
     * @param list<string>                $cut
     * @param array<array-key, list<string>> $piecesByBaseForm
     * @param array<array-key, int>       $pieces           word => open count, lowered by one per part
     */
    private function takePiecesOfTheCut(array $cut, array $piecesByBaseForm, array &$pieces): void
    {
        foreach ($cut as $baseForm) {
            foreach ($piecesByBaseForm[$baseForm] as $word) {
                if ($pieces[$word] > 0) {
                    --$pieces[$word];

                    break;
                }
            }
        }
    }

    /**
     * @param array<array-key, int>              $lostWords        word => how often it is lost
     * @param array<array-key, array<int, int>> $reconciledByPage word => page => how often its spaced letters were matched there
     *
     * @return array<int, array<array-key, int>> page => word => count
     */
    private function assignLostWordsToPages(array $lostWords, WordBag $earlier, WordBag $later, array $reconciledByPage): array
    {
        $lostByPage = [];

        foreach ($lostWords as $word => $count) {
            $shortfalls = $this->shortfallsByPage((string) $word, $earlier, $later);

            foreach ($reconciledByPage[$word] ?? [] as $page => $reconciled) {
                $shortfalls[$page] -= $reconciled;
            }

            foreach ($this->findPagesOfALostWord($shortfalls, $count) as $page => $countOnPage) {
                $lostByPage[$page][$word] = $countOnPage;
            }
        }

        ksort($lostByPage);

        return $lostByPage;
    }

    /**
     * @return array<int, int> page of the earlier state => its count there minus the later count there (below 1 where
     *                         the later state holds it as often or more), by page number
     */
    private function shortfallsByPage(string $word, WordBag $earlier, WordBag $later): array
    {
        $laterPages = $later->pagesOf($word);
        $shortfalls = [];

        foreach ($earlier->pagesOf($word) as $page => $earlierCount) {
            $shortfalls[$page] = $earlierCount - ($laterPages[$page] ?? 0);
        }

        return $shortfalls;
    }

    /**
     * The pages ordered by shortfall (largest first, then by page number) take the lost count, each up to its shortfall.
     *
     * @param array<int, int> $shortfalls page => shortfall
     *
     * @return array<int, int> page => count, by page number
     */
    private function findPagesOfALostWord(array $shortfalls, int $count): array
    {
        $order = array_keys($shortfalls);
        usort($order, static fn(int $a, int $b): int => [$shortfalls[$b], $a] <=> [$shortfalls[$a], $b]);

        $taken = array_fill_keys($order, 0);
        $remaining = $count;

        foreach ($order as $page) {
            $share = min($remaining, max(0, $shortfalls[$page]));
            $taken[$page] = $share;
            $remaining -= $share;
        }

        $taken = array_filter($taken, static fn(int $countOnPage): bool => $countOnPage > 0);
        ksort($taken);

        return $taken;
    }
}
