<?php

declare(strict_types=1);

namespace PdfReader\Completeness;

/**
 * Splits a text into the words that the word measure counts. The text is brought to its compatibility form first, so a
 * ligature is its letters and a raised digit a plain digit; a soft hyphen joins, everything that is no letter, digit or
 * mark separates. A mark belongs to the word before it; a mark at the start of a word (a loose accent) is dropped.
 *
 * The modifier letters U+02C6 (ˆ) and U+02C7 (ˇ) are loose accents too, but Unicode counts them as letters and gives
 * them no compatibility form, so "Hˆotel" would stay one word while "H¨otel" is two: they are replaced by a space and
 * their combining mark first (`LOOSE_ACCENT_LETTERS`), as the compatibility form does for "¨".
 *
 * Invalid UTF-8 is converted by ICU, which writes U+FFFD (no letter, so it separates) for every broken sequence; the
 * result does not depend on ini settings such as `mbstring.substitute_character`.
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

    /** Loose accents that are letters without a compatibility form => a space and their combining mark. */
    private const LOOSE_ACCENT_LETTERS = [
        "\u{02C6}" => " \u{0302}",
        "\u{02C7}" => " \u{030C}",
    ];

    /** @return list<string> the words of the text in their order */
    public static function wordsOf(string $text): array
    {
        $withAccentsApart = strtr(self::withValidUtf8($text), self::LOOSE_ACCENT_LETTERS);
        $normalised = str_replace(self::SOFT_HYPHEN, '', self::normalise($withAccentsApart, \Normalizer::FORM_KC));

        if (preg_match_all(self::WORD_PATTERN, $normalised, $matches) === false) {
            throw new \RuntimeException('The word measure could not split a text into words: ' . preg_last_error_msg());
        }

        return $matches[0];
    }

    /** The word without its accents and marks ("für" -> "fur"), to recognise a word that was cut or joined. */
    public static function baseFormOf(string $word): string
    {
        $baseForm = preg_replace(self::MARK_PATTERN, '', self::normalise(self::withValidUtf8($word), \Normalizer::FORM_KD));

        if ($baseForm === null) {
            throw new \RuntimeException('The word measure could not remove the marks of a word: ' . preg_last_error_msg());
        }

        return $baseForm;
    }

    /** The text with every broken byte sequence replaced by U+FFFD, so the readable rest is measured. */
    private static function withValidUtf8(string $text): string
    {
        if (mb_check_encoding($text, 'UTF-8')) {
            return $text;
        }

        self::requireIntl();
        $converted = \UConverter::transcode($text, 'UTF-8', 'UTF-8');

        if (!mb_check_encoding($converted, 'UTF-8')) {
            throw new \RuntimeException('The word measure could not replace the invalid UTF-8 of a text.');
        }

        return $converted;
    }

    private static function normalise(string $text, int $form): string
    {
        self::requireIntl();
        $normalised = \Normalizer::normalize($text, $form);

        if ($normalised === false) {
            throw new \RuntimeException('The word measure could not normalise a text.');
        }

        return $normalised;
    }

    private static function requireIntl(): void
    {
        if (!class_exists(\Normalizer::class) || !class_exists(\UConverter::class)) {
            throw new \RuntimeException('The word measure needs the PHP extension intl.');
        }
    }
}
