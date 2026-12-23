<?php

declare(strict_types=1);

namespace PdfReader\Layout;

/**
 * Decides whether the text of a sheet is set sideways, so that the page has to be turned before it is read.
 *
 * @internal Helper of the layout reader, not part of the public API.
 */
final class SidewaysSheet
{
    /**
     * A sheet is set sideways when at least this share of its characters stands in rotated words that run the same way.
     * Measured on four corpora of 247 documents: 0.99 to 1.00 on the six sideways pages (all of one private sample),
     * 0.61 on the next page (the labels of the figures of arxiv-attention, pages 14 and 15). The bound is the middle of
     * the gap.
     */
    public const float MIN_SHARE_OF_TEXT_SET_SIDEWAYS = 0.8;

    /**
     * @param list<TextFragment> $uprightFragments the upright fragments that the sheet would read
     * @param list<RotatedWord>  $rotatedWords     all rotated words of the sheet
     *
     * @return PageTurn|null null when the sheet is not set sideways or has no size
     */
    public static function findTurn(float $sheetWidth, float $sheetHeight, array $uprightFragments, array $rotatedWords): ?PageTurn
    {
        if ($sheetWidth <= 0.0 || $sheetHeight <= 0.0) {
            return null;
        }

        $characterCount = self::countCharacters($uprightFragments) + self::countCharacters($rotatedWords);

        if ($characterCount === 0) {
            return null;
        }

        foreach (TextDirection::cases() as $direction) {
            $wordsOfDirection = array_filter($rotatedWords, static fn(RotatedWord $word): bool => $word->direction === $direction);

            if (self::countCharacters($wordsOfDirection) / $characterCount >= self::MIN_SHARE_OF_TEXT_SET_SIDEWAYS) {
                return new PageTurn($direction, $sheetWidth, $sheetHeight);
            }
        }

        return null;
    }

    /**
     * White space is not counted.
     *
     * @param array<int, TextFragment|RotatedWord> $texts
     */
    private static function countCharacters(array $texts): int
    {
        $characterCount = 0;

        foreach ($texts as $text) {
            $characterCount += mb_strlen(preg_replace('/\s+/u', '', $text->text) ?? '');
        }

        return $characterCount;
    }
}
