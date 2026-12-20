<?php

declare(strict_types=1);

namespace PdfReader\Structure;

use PdfReader\Layout\LayoutLine;
use PdfReader\Layout\LayoutRun;
use PdfReader\Document\SymbolFontCharacters;

/**
 * The marker a list item starts with: a bullet (•, – or - followed by a space), a number with a dot or a parenthesis
 * (1. or 1)) or a lower-case letter with a dot or a parenthesis (a. or a)). Numbers have no leading zero, so "01. Dez."
 * is no marker. A letter needs a space after the dot, so "z.B." and "a.a.O." are no markers; whether "z. B. ..." at the
 * start of a line is a list item is decided by ListDetector (letters only count in runs that start at a).
 * A symbol font character (see SymbolFontCharacters) is a bullet, too, with or without a space after it.
 * The second bullet of Word, a small "o", is only a bullet when it stands apart from the text of its line (ofLine).
 *
 * @internal Helper of the structure stages, not part of the public API.
 */
final readonly class ListMarker
{
    public const BULLET = '•';

    private const BULLET_PATTERN = '/^[•–-][ \t]+(\S.*)$/us';
    private const SYMBOL_BULLET_PATTERN = '/^[' . SymbolFontCharacters::RANGE . '][ \t]*([^\s' . SymbolFontCharacters::RANGE . '].*)$/us';
    private const NUMBER_PATTERN = '/^([1-9]\d?)([.)])[ \t]+(\S.*)$/us';
    private const LETTER_PATTERN = '/^([a-z])([.)])[ \t]+(\S.*)$/us';
    private const MARKER_ONLY_PATTERN = '/^(?:[•–-]|' . self::SMALL_O_BULLET . '|[' . SymbolFontCharacters::RANGE . ']+|[1-9]\d?[.)]|[a-z][.)])$/u';
    private const SMALL_O_BULLET = 'o';

    /**
     * @param string  $label             the marker as shown: "•" for every bullet, otherwise as written ("1.", "a)")
     * @param string  $style             markers of one style count up together: "bullet", "number.", "number)", "letter." or "letter)"
     * @param ?int    $ordinal           the position the marker stands for (1 for "1." and "a)"), null for bullets
     * @param string  $text              the text after the marker
     * @param ?string $letterOfTheBullet the letter that a bullet is written as (the small "o"), which the label replaces
     */
    private function __construct(
        public string $label,
        public string $style,
        public ?int $ordinal,
        public string $text,
        public ?string $letterOfTheBullet = null,
    ) {}

    public static function parse(string $line): ?self
    {
        if (preg_match(self::BULLET_PATTERN, $line, $match) === 1 || preg_match(self::SYMBOL_BULLET_PATTERN, $line, $match) === 1) {
            return new self(self::BULLET, 'bullet', null, $match[1]);
        }

        if (preg_match(self::NUMBER_PATTERN, $line, $match) === 1) {
            return new self($match[1] . $match[2], 'number' . $match[2], (int) $match[1], $match[3]);
        }

        if (preg_match(self::LETTER_PATTERN, $line, $match) === 1) {
            return new self($match[1] . $match[2], 'letter' . $match[2], ord($match[1]) - ord('a') + 1, $match[3]);
        }

        return null;
    }

    /**
     * The marker of a line: read from its text, or a small "o" that is the first piece of the line with the text of the
     * item at a tab stop after it. As the start of a text an "o" would be a word.
     */
    public static function ofLine(LayoutLine $line): ?self
    {
        $marker = self::parse($line->text);

        if ($marker !== null || count($line->runs) < 2 || !self::isSmallOBullet($line->runs[0]->text)) {
            return $marker;
        }

        $text = implode(' ', array_map(static fn(LayoutRun $run): string => $run->text, array_slice($line->runs, 1)));

        return trim($text) === '' ? null : new self(self::BULLET, 'bullet', null, trim($text), trim($line->runs[0]->text));
    }

    /**
     * The text is the small "o" that Word uses as its second bullet. Next to the text of an item it is a bullet; as the
     * first of several cells of a row it can be a mark in a table (TableLine).
     */
    public static function isSmallOBullet(string $text): bool
    {
        return trim($text) === self::SMALL_O_BULLET;
    }

    /**
     * The text is a marker and nothing else, as the first piece of a line whose item text stands apart ("1." at the left
     * edge, the question at a tab stop): such a line starts a list item, never a table row.
     */
    public static function isOnlyAMarker(string $text): bool
    {
        return preg_match(self::MARKER_ONLY_PATTERN, $text) === 1;
    }

    public function isOrdered(): bool
    {
        return $this->ordinal !== null;
    }
}
