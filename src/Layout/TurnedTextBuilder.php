<?php

declare(strict_types=1);

namespace PdfReader\Layout;

/**
 * Builds the fragments that pdftohtml would have written for a sheet set sideways if its text were upright.
 *
 * A fragment has the box around its words, turned upright and not rounded, and the style of its words. When none of the
 * given words has a style, its font size is the height of its turned box, and it is neither bold nor italic.
 *
 * @internal Helper of the layout reader, not part of the public API.
 */
final class TurnedTextBuilder
{
    /**
     * pdftohtml holds two words of a line in one fragment up to a gap of about one height of the word box. Measured on
     * upright text, on 143 234 pairs of consecutive words on 137 pages: 99.9 % of the joined pairs lie below 0.99
     * heights.
     */
    public const float MAX_GAP_IN_A_FRAGMENT_IN_THICKNESSES = 1.0;

    private const string SOFT_HYPHEN = "\u{00AD}";

    /** Has to agree with the white space that PopplerXmlLayoutReader joins in the text of an upright fragment. */
    private const string WHITE_SPACE_RUN = '/[\s\x{00A0}]+/u';

    /**
     * @param list<RotatedWord>  $rotatedWords     line by line in reading order
     * @param list<TextFragment> $uprightFragments the upright fragments of the sheet
     */
    public static function build(array $rotatedWords, PageTurn $turn, array $uprightFragments): TurnedText
    {
        $mostFrequentStyle = self::findMostFrequentStyle(self::normaliseTexts($rotatedWords));
        $fragments = [];
        $wordsLeftOut = array_values(array_filter($rotatedWords, static fn(RotatedWord $word): bool => $word->direction !== $turn->direction));
        $wordsToTurn = array_filter($rotatedWords, static fn(RotatedWord $word): bool => $word->direction === $turn->direction);

        foreach (self::groupWordsByLine($wordsToTurn) as $wordsOfLine) {
            if (self::areAllCovered($wordsOfLine, $uprightFragments)) {
                array_push($wordsLeftOut, ...$wordsOfLine);

                continue;
            }

            $wordsWithStyle = self::fillInMissingStyles(self::normaliseTexts($wordsOfLine), $mostFrequentStyle);
            array_push($fragments, ...self::buildFragmentsOfLine($wordsWithStyle, $turn));
        }

        usort($fragments, static fn(TextFragment $a, TextFragment $b): int => [$a->top, $a->left] <=> [$b->top, $b->left]);

        return new TurnedText($fragments, $wordsLeftOut);
    }

    /**
     * @param array<int, RotatedWord> $words
     *
     * @return array<int, non-empty-list<RotatedWord>> by the index of the line
     */
    private static function groupWordsByLine(array $words): array
    {
        $wordsByLine = [];

        foreach ($words as $word) {
            $wordsByLine[$word->lineIndex][] = $word;
        }

        return $wordsByLine;
    }

    /**
     * The text of such a line is read upright already.
     *
     * @param non-empty-list<RotatedWord> $words
     * @param list<TextFragment>          $uprightFragments
     */
    private static function areAllCovered(array $words, array $uprightFragments): bool
    {
        return array_all(
            $words,
            static fn(RotatedWord $word): bool => array_any($uprightFragments, static fn(TextFragment $fragment): bool => self::isMiddleInside($word, $fragment)),
        );
    }

    private static function isMiddleInside(RotatedWord $word, TextFragment $fragment): bool
    {
        $x = ($word->left + $word->right) / 2;
        $y = ($word->top + $word->bottom) / 2;

        return $x >= $fragment->left && $x <= $fragment->right && $y >= $fragment->top && $y <= $fragment->top + $fragment->height;
    }

    /**
     * @param list<RotatedWord> $words
     *
     * @return RotatedWordStyle|null null when no word has a style
     */
    private static function findMostFrequentStyle(array $words): ?RotatedWordStyle
    {
        $styles = [];
        $wordCounts = [];

        foreach ($words as $word) {
            if ($word->style !== null) {
                $key = serialize($word->style);
                $styles[$key] = $word->style;
                $wordCounts[$key] = ($wordCounts[$key] ?? 0) + 1;
            }
        }

        arsort($wordCounts);
        $mostFrequentKey = array_key_first($wordCounts);

        return $mostFrequentKey === null ? null : $styles[$mostFrequentKey];
    }

    /**
     * @param list<RotatedWord> $wordsOfLine
     *
     * @return list<RotatedWord>
     */
    private static function fillInMissingStyles(array $wordsOfLine, ?RotatedWordStyle $mostFrequentStyle): array
    {
        return array_map(
            static fn(RotatedWord $word): RotatedWord => $word->style !== null
                ? $word
                : self::copyWord($word, $word->text, self::findNearestStyle($word, $wordsOfLine) ?? $mostFrequentStyle),
            $wordsOfLine,
        );
    }

    /**
     * @param list<RotatedWord> $wordsOfLine
     */
    private static function findNearestStyle(RotatedWord $word, array $wordsOfLine): ?RotatedWordStyle
    {
        $nearestStyle = null;
        $smallestDistance = INF;

        foreach ($wordsOfLine as $otherWord) {
            $distance = max(self::measureGap($word, $otherWord), self::measureGap($otherWord, $word));

            if ($otherWord->style !== null && $distance < $smallestDistance) {
                $nearestStyle = $otherWord->style;
                $smallestDistance = $distance;
            }
        }

        return $nearestStyle;
    }

    /**
     * Removes soft hyphens and writes white space as in the text of an upright fragment: single spaces, none at the ends.
     *
     * @param list<RotatedWord> $words
     *
     * @return list<RotatedWord> without the words that hold no other text
     */
    private static function normaliseTexts(array $words): array
    {
        $readableWords = [];

        foreach ($words as $word) {
            $textWithoutSoftHyphens = str_replace(self::SOFT_HYPHEN, '', $word->text);
            $text = trim((string) preg_replace(self::WHITE_SPACE_RUN, ' ', $textWithoutSoftHyphens));

            if ($text !== '') {
                $readableWords[] = self::copyWord($word, $text, $word->style);
            }
        }

        return $readableWords;
    }

    private static function copyWord(RotatedWord $word, string $text, ?RotatedWordStyle $style): RotatedWord
    {
        return new RotatedWord($text, $word->left, $word->top, $word->right, $word->bottom, $word->direction, $word->lineIndex, $style);
    }

    /**
     * @param list<RotatedWord> $words the words of one line
     *
     * @return list<TextFragment>
     */
    private static function buildFragmentsOfLine(array $words, PageTurn $turn): array
    {
        $fragments = [];
        $wordsOfFragment = [];

        foreach ($words as $index => $word) {
            $wordsOfFragment[] = $word;
            $next = $words[$index + 1] ?? null;
            $isNextClose = $next !== null && self::isCloseBehind($word, $next);

            if ($next !== null && $isNextClose && self::haveSameStyle($word, $next)) {
                continue;
            }

            $fragments[] = self::buildFragment($wordsOfFragment, $turn, $isNextClose);
            $wordsOfFragment = [];
        }

        return $fragments;
    }

    private static function isCloseBehind(RotatedWord $previous, RotatedWord $next): bool
    {
        $thickness = $previous->right - $previous->left;

        return self::measureGap($previous, $next) < self::MAX_GAP_IN_A_FRAGMENT_IN_THICKNESSES * $thickness;
    }

    private static function haveSameStyle(RotatedWord $word, RotatedWord $otherWord): bool
    {
        return $word->style?->fontSize === $otherWord->style?->fontSize
            && $word->style?->isBold === $otherWord->style?->isBold
            && $word->style?->isItalic === $otherWord->style?->isItalic;
    }

    /**
     * How far the start of a word lies behind the end of another one in reading direction, negative when it lies before.
     */
    private static function measureGap(RotatedWord $previous, RotatedWord $next): float
    {
        return $next->direction->startOf($next) - $previous->direction->endOf($previous);
    }

    /**
     * A fragment cut off from the next one by a change of style alone ends with a space, as pdftohtml writes it there:
     * the reader would write two fragments that nearly touch together. At a wide gap nothing can be written together.
     *
     * @param non-empty-list<RotatedWord> $words
     */
    private static function buildFragment(array $words, PageTurn $turn, bool $isCutByStyleAlone): TextFragment
    {
        [$left, $top, $right, $bottom] = $turn->turnBox(
            min(array_map(static fn(RotatedWord $word): float => $word->left, $words)),
            min(array_map(static fn(RotatedWord $word): float => $word->top, $words)),
            max(array_map(static fn(RotatedWord $word): float => $word->right, $words)),
            max(array_map(static fn(RotatedWord $word): float => $word->bottom, $words)),
        );
        $style = $words[0]->style ?? new RotatedWordStyle($bottom - $top, false, false);

        return new TextFragment(
            text: implode(' ', array_map(static fn(RotatedWord $word): string => $word->text, $words)),
            spaceBefore: false,
            spaceAfter: $isCutByStyleAlone,
            top: $top,
            left: $left,
            right: $right,
            height: $bottom - $top,
            fontSize: $style->fontSize,
            bold: $style->isBold,
            italic: $style->isItalic,
        );
    }
}
