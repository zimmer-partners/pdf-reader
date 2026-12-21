<?php

declare(strict_types=1);

namespace PdfReader\Completeness;

/**
 * The later words that `WordComparison` could use to reconcile a reshaped word with some of the given missing words:
 * a piece or a letter of a missing word (its base form is part of the base form of a missing word), or a whole that
 * missing words joined make up (its base form cut into two or three base forms of missing words). Every other later
 * word can only stay surplus, so leaving it out of a comparison changes none of its numbers.
 *
 * `PageWordMatching` offers the words of the unknown page (page 0) to every page in step 4; on the plain path that is
 * every open word of the document, so comparing them page after page took most of the time (15 s for 1000 pages with
 * 10 000 open words). It offers only these candidates.
 *
 * Uses no other class of the library but its own namespace: the corpus tool loads it against old git states.
 *
 * @internal Used by PageWordMatching.
 */
final class ReshapeCandidates
{
    /**
     * @param list<array-key>       $missingWords the words that are still missing on any page
     * @param array<array-key, int> $laterCounts  word => count of the later words to choose from
     *
     * @return array<array-key, int> the later words that may take part in a reconciliation, with their counts
     */
    public static function among(array $missingWords, array $laterCounts): array
    {
        $baseForms = [];
        $parts = [];

        foreach ($missingWords as $word) {
            $baseForm = WordSplitter::baseFormOf((string) $word);

            if (mb_strlen($baseForm) <= WordComparison::MAX_LENGTH_OF_A_RESHAPED_WORD) {
                $baseForms[$baseForm] = true;
                $parts += self::partsOf($baseForm);
            }
        }

        return array_filter(
            $laterCounts,
            static function (int $count, int|string $word) use ($baseForms, $parts): bool {
                $baseForm = WordSplitter::baseFormOf((string) $word);

                return $count > 0 && (isset($parts[$baseForm]) || self::isMadeOf($baseForm, $baseForms));
            },
            ARRAY_FILTER_USE_BOTH,
        );
    }

    /** @return array<array-key, true> every non-empty part of the text */
    private static function partsOf(string $baseForm): array
    {
        $parts = [];
        $length = mb_strlen($baseForm);

        for ($start = 0; $start < $length; ++$start) {
            for ($partLength = 1; $start + $partLength <= $length; ++$partLength) {
                $parts[mb_substr($baseForm, $start, $partLength)] = true;
            }
        }

        return $parts;
    }

    /**
     * Whether the text is cut into two, else up to the most parts of a reshaped word, each one of the base forms.
     *
     * @param array<array-key, true> $baseForms
     */
    private static function isMadeOf(string $text, array $baseForms, int $parts = WordComparison::MAX_PARTS_OF_A_RESHAPED_WORD): bool
    {
        $length = mb_strlen($text);

        if ($length > WordComparison::MAX_LENGTH_OF_A_RESHAPED_WORD) {
            return false;
        }

        for ($headLength = 1; $headLength < $length; ++$headLength) {
            if (!isset($baseForms[mb_substr($text, 0, $headLength)])) {
                continue;
            }

            $rest = mb_substr($text, $headLength);

            if (isset($baseForms[$rest]) || ($parts > 2 && self::isMadeOf($rest, $baseForms, $parts - 1))) {
                return true;
            }
        }

        return false;
    }
}
