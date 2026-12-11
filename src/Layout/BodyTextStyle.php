<?php

declare(strict_types=1);

namespace PdfReader\Layout;

/**
 * The look of the body text: the font size (rounded to whole pixels as in {@see LayoutLine::styleKey()}) and the bold flag
 * that carry the most characters. The fragments carry no font name, so the font family is not part of the style.
 *
 * Several styles with the same number of characters: the style that appears first in the document wins.
 *
 * @internal Helper of the text frame analysis, not part of the public API.
 */
final readonly class BodyTextStyle
{
    public function __construct(
        public int $fontSizeInPixels,
        public bool $isBold,
    ) {}

    /**
     * @return ?self the style with the most characters on this page; null if the page has no text
     */
    public static function ofPage(PageFragments $page): ?self
    {
        return self::ofFragments($page->fragments);
    }

    /**
     * The key that two fragments or lines share when they look alike; also the format of {@see LayoutLine::styleKey()}.
     */
    public static function styleKeyOf(float $fontSize, bool $isBold): string
    {
        return sprintf('%.0f|%d', $fontSize, $isBold ? 1 : 0);
    }

    public static function ofFragment(TextFragment $fragment): self
    {
        return new self((int) round($fragment->fontSize), $fragment->bold);
    }

    /**
     * Whether the fragment is set in the size of the body text. Bold text of the same size counts: a bold lead-in or a
     * bold paragraph of the same size belongs to the body.
     */
    public function matches(TextFragment $fragment): bool
    {
        return (int) round($fragment->fontSize) === $this->fontSizeInPixels;
    }

    /**
     * @param list<TextFragment> $fragments
     */
    private static function ofFragments(array $fragments): ?self
    {
        $characterCountOfStyle = [];
        $styleOfKey = [];

        foreach ($fragments as $fragment) {
            $style = self::ofFragment($fragment);
            $key = self::styleKeyOf($fragment->fontSize, $fragment->bold);
            $styleOfKey[$key] = $style;
            $characterCountOfStyle[$key] = ($characterCountOfStyle[$key] ?? 0) + mb_strlen(trim($fragment->text));
        }

        arsort($characterCountOfStyle);
        $keyOfMostCharacters = array_key_first($characterCountOfStyle);

        if ($keyOfMostCharacters === null || $characterCountOfStyle[$keyOfMostCharacters] === 0) {
            return null;
        }

        return $styleOfKey[$keyOfMostCharacters];
    }
}
