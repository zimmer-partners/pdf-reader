<?php

declare(strict_types=1);

namespace PdfReader\Document;

/**
 * A footnote marker inside a text: U+E000, the number, U+E001. The characters come from the private use area and never
 * occur in real text, so the marker survives joining, escaping and caching and the renderer can turn it into a link.
 * The layout reader writes the number as printed; FootnoteExtractor replaces it by the number of the footnote in the
 * whole document.
 */
final class FootnoteMarker
{
    public const START = "\u{E000}";
    public const END = "\u{E001}";
    public const PATTERN = '/\x{E000}(\d+)\x{E001}/u';

    /**
     * The same marker as PATTERN, written as UTF-8 bytes without the u flag, so that stripping also works on text with
     * invalid UTF-8, where a pattern with the u flag fails. A list of markers ("1, 2" behind a label) goes with its commas.
     */
    private const BYTE_PATTERN = '/\xEE\x80\x80\d+\xEE\x80\x81(?:, \xEE\x80\x80\d+\xEE\x80\x81)*/';

    /** A footnote number has one to three digits; more are an amount or a year. */
    private const MIN_DIGITS_OF_A_NUMBER = 1;
    private const MAX_DIGITS_OF_A_NUMBER = 3;
    private const NUMBER_DIGITS = '\d{' . self::MIN_DIGITS_OF_A_NUMBER . ',' . self::MAX_DIGITS_OF_A_NUMBER . '}';

    /**
     * A footnote line starts with its number, as a marker or as plain digits followed by a space. Plain digits followed by a group of
     * three digits are an amount ("2 838 980"), unless the group is a cited page ("10 118. Geschäftsbericht").
     */
    private const LEADING_NUMBER_PATTERN = '/^(?:\x{E000}(' . self::NUMBER_DIGITS . ')\x{E001}|(' . self::NUMBER_DIGITS . ')(?=\s)(?!\s\d{3}(?!\d)(?!\.\s*\p{L})))\s*(.*)$/us';

    public static function encode(int $number): string
    {
        return self::START . $number . self::END;
    }

    /**
     * @param \Closure(int): string $replacement gets the number of each marker and returns what takes its place
     */
    public static function replace(string $text, \Closure $replacement): string
    {
        return (string) preg_replace_callback(self::PATTERN, static fn(array $match): string => $replacement((int) $match[1]), $text);
    }

    public static function strip(string $text): string
    {
        return (string) preg_replace(self::BYTE_PATTERN, '', $text);
    }

    /**
     * Removes placeholder characters that are not part of a marker (a start without its end, or the other way round),
     * so that no private use character reaches the page. Works on bytes, so also on text with invalid UTF-8.
     */
    public static function withoutLoneCharacters(string $text): string
    {
        return str_replace([self::START, self::END], '', $text);
    }

    /**
     * The numbers of the markers that stand inside the text, not at its very start (a footnote line starts with one).
     *
     * @return list<int>
     */
    public static function numbersAfterTheStart(string $text): array
    {
        preg_match_all(self::PATTERN, $text, $matches, PREG_OFFSET_CAPTURE);

        $numbers = [];
        foreach ($matches[1] as $index => [$number]) {
            if ($matches[0][$index][1] > 0) {
                $numbers[] = (int) $number;
            }
        }

        return $numbers;
    }

    /**
     * The text starts with a marker, a raised number: the first line of a footnote, never a line that merely starts
     * with a number ("12 Monate nach ...").
     */
    public static function startsWithMarker(string $text): bool
    {
        return preg_match('/^\x{E000}\d+\x{E001}/u', $text) === 1;
    }

    /**
     * @return array{int, string}|null the number a footnote line starts with and the text after it
     */
    public static function leadingNumber(string $text): ?array
    {
        if (preg_match(self::LEADING_NUMBER_PATTERN, $text, $match) !== 1) {
            return null;
        }

        return [(int) ($match[1] !== '' ? $match[1] : $match[2]), $match[3]];
    }
}
