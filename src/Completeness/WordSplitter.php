<?php

declare(strict_types=1);

namespace PdfReader\Completeness;

/**
 * Splits a text into the words that the word measure counts. The text is brought to its compatibility form first, so a
 * ligature is its letters and a raised digit a plain digit; a soft hyphen joins, everything that is no letter, digit or
 * mark separates. A mark belongs to the word before it; a mark at the start of a word (a loose accent) is dropped.
 *
 * Uses no other class of the library: the corpus tool loads it against old git states.
 *
 * @internal Used by the corpus tool; becomes part of the conversion in part 8b.
 */
final class WordSplitter
{
    private const WORD_PATTERN = '/[\p{L}\p{N}][\p{L}\p{N}\p{M}]*/u';

    private const MARK_PATTERN = '/\p{M}+/u';

    private const SOFT_HYPHEN = "\u{00AD}";

    /** @return list<string> the words of the text in their order */
    public static function wordsOf(string $text): array
    {
        $normalised = str_replace(self::SOFT_HYPHEN, '', self::normalise($text, \Normalizer::FORM_KC));

        preg_match_all(self::WORD_PATTERN, $normalised, $matches);

        return $matches[0];
    }

    /** The word without its accents and marks ("für" -> "fur"), to recognise a word that was cut or joined. */
    public static function baseFormOf(string $word): string
    {
        return (string) preg_replace(self::MARK_PATTERN, '', self::normalise($word, \Normalizer::FORM_KD));
    }

    private static function normalise(string $text, int $form): string
    {
        if (!class_exists(\Normalizer::class)) {
            throw new \RuntimeException('The word measure needs the PHP extension intl.');
        }

        $normalised = \Normalizer::normalize($text, $form);

        if ($normalised !== false) {
            return $normalised;
        }

        // Invalid UTF-8: the readable rest is measured, the broken bytes become replacement characters.
        return (string) \Normalizer::normalize(mb_scrub($text, 'UTF-8'), $form);
    }
}
