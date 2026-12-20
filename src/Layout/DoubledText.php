<?php

declare(strict_types=1);

namespace PdfReader\Layout;

/**
 * Some documents set a text bolder by writing every character twice, a hair apart ("ZZwwiisscchheennssuummmmee"), so
 * pdftohtml delivers each character twice, and cuts the text into pieces that overlap. A text of which every word is made
 * of pairs of equal characters, with at least three different characters and three pairs, is such a text, written once.
 * Digits alone are no evidence ("1100" is a number): there must be a letter or a punctuation mark in a pair.
 *
 * @internal Helper of the layout reader, not part of the public API.
 */
final class DoubledText
{
    private const int MIN_PAIRS = 3;
    private const int MIN_DIFFERENT_CHARACTERS = 3;
    /** A piece of a text starts at most this far right of the end of the piece before it. */
    private const float MAX_GAP_BETWEEN_PIECES_IN_PIXELS = 1.5;
    /** The pieces of a text are at most this far apart in height. */
    private const float MAX_SHIFT_BETWEEN_PIECES_IN_PIXELS = 2.0;
    /** Pieces as short as this belong to a chain whatever they are made of: the cut can fall inside a pair. */
    private const int MAX_CHARACTERS_OF_A_SHORT_PIECE = 2;
    /** A piece that may belong to a doubled text has at least this share of its characters in pairs. */
    private const float MIN_SHARE_OF_CHARACTERS_IN_PAIRS = 0.5;

    /**
     * @param list<TextFragment> $fragments
     * @param list<string>       $rawTexts  their texts as written, with the spaces
     *
     * @return array{list<TextFragment>, list<string>, list<string>} the fragments with every doubled text written once,
     *                                                                their texts, and the doubled texts as they were drawn
     *                                                                (the pieces of a chain joined, white space runs as one
     *                                                                space, trimmed)
     */
    public static function writeOnce(array $fragments, array $rawTexts): array
    {
        $indexes = array_keys(array_filter($fragments, static fn(TextFragment $fragment): bool => self::hasPairs($fragment->text)));

        if ($indexes === []) {
            return [$fragments, $rawTexts, []];
        }

        usort($indexes, static fn(int $first, int $second): int => [round($fragments[$first]->top), $fragments[$first]->left] <=> [round($fragments[$second]->top), $fragments[$second]->left]);

        $replaced = [];
        $dropped = [];
        $doubledTexts = [];

        foreach (self::groupIntoChains($indexes, $fragments) as $chain) {
            $drawn = implode('', array_map(static fn(int $index): string => $rawTexts[$index], $chain));
            $once = self::halve($drawn);

            if ($once === null) {
                continue;
            }

            $doubledTexts[] = self::withSingleSpaces($drawn);

            $first = $fragments[$chain[0]];
            $last = $fragments[$chain[count($chain) - 1]];
            $replaced[$chain[0]] = [
                new TextFragment(self::withSingleSpaces($once), $first->spaceBefore, $last->spaceAfter, $first->top, min(array_map(static fn(int $index): float => $fragments[$index]->left, $chain)), max(array_map(static fn(int $index): float => $fragments[$index]->right, $chain)), $first->height, $first->fontSize, $first->bold, $first->italic, $first->isMarginReference, $first->isDrawnTwice),
                $once,
            ];
            array_push($dropped, ...array_slice($chain, 1));
        }

        $outFragments = [];
        $outTexts = [];

        foreach ($fragments as $index => $fragment) {
            if (in_array($index, $dropped, true)) {
                continue;
            }

            [$outFragments[], $outTexts[]] = $replaced[$index] ?? [$fragment, $rawTexts[$index]];
        }

        return [$outFragments, $outTexts, $doubledTexts];
    }

    private static function withSingleSpaces(string $text): string
    {
        return trim((string) preg_replace('/[\s\x{00A0}]+/u', ' ', $text));
    }

    /**
     * @param list<int>          $indexes   sorted by line, then from left to right
     * @param list<TextFragment> $fragments
     *
     * @return list<non-empty-list<int>> the pieces that overlap or touch, on one line and in one size
     */
    private static function groupIntoChains(array $indexes, array $fragments): array
    {
        $chains = [];
        $current = [];

        foreach ($indexes as $index) {
            $fragment = $fragments[$index];
            $previous = $current === [] ? null : $fragments[$current[count($current) - 1]];

            if ($previous !== null && (abs($fragment->top - $previous->top) > self::MAX_SHIFT_BETWEEN_PIECES_IN_PIXELS
                || $fragment->fontSize !== $previous->fontSize
                || $fragment->left > max(array_map(static fn(int $member): float => $fragments[$member]->right, $current)) + self::MAX_GAP_BETWEEN_PIECES_IN_PIXELS)) {
                $chains[] = $current;
                $current = [];
            }

            $current[] = $index;
        }

        if ($current !== []) {
            $chains[] = $current;
        }

        return $chains;
    }

    private static function hasPairs(string $text): bool
    {
        $characters = preg_replace('/\s+/u', '', $text) ?? '';
        $length = mb_strlen($characters);

        // A piece of one or two characters can be half of a pair ("B" beside "Beess...").
        if ($length <= self::MAX_CHARACTERS_OF_A_SHORT_PIECE) {
            return true;
        }

        $inPairs = preg_match_all('/(.)\1/u', $characters);

        return $inPairs >= 1 && 2 * $inPairs >= self::MIN_SHARE_OF_CHARACTERS_IN_PAIRS * $length;
    }

    /**
     * @return string|null the text with every word halved, the spaces as they are; null when it is no doubled text
     */
    private static function halve(string $raw): ?string
    {
        $pairs = 0;
        $different = [];
        $hasNonDigitPair = false;
        $halved = preg_replace_callback('/[^\s\x{00A0}]+/u', static function (array $word) use (&$pairs, &$different, &$hasNonDigitPair): string {
            $characters = mb_str_split($word[0]);
            $once = '';

            if (count($characters) % 2 !== 0) {
                $pairs = -PHP_INT_MAX;

                return $word[0];
            }

            for ($index = 0; $index < count($characters); $index += 2) {
                if ($characters[$index] !== $characters[$index + 1]) {
                    $pairs = -PHP_INT_MAX;

                    return $word[0];
                }

                ++$pairs;
                $different[$characters[$index]] = true;
                $hasNonDigitPair = $hasNonDigitPair || preg_match('/\d/', $characters[$index]) !== 1;
                $once .= $characters[$index];
            }

            return $once;
        }, $raw);

        return $halved !== null && $pairs >= self::MIN_PAIRS && count($different) >= self::MIN_DIFFERENT_CHARACTERS && $hasNonDigitPair ? $halved : null;
    }
}
