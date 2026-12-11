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
     * @param list<PageFragments> $pages
     *
     * @return ?self the style with the most characters in the whole document; null if the document has no text
     */
    public static function ofDocument(array $pages): ?self
    {
        $fragments = [];

        foreach ($pages as $page) {
            array_push($fragments, ...$page->fragments);
        }

        return self::ofFragments($fragments);
    }

    /**
     * @return ?self the style with the most characters on this page; null if the page has no text
     */
    public static function ofPage(PageFragments $page): ?self
    {
        return self::ofFragments($page->fragments);
    }

    public static function ofFragment(TextFragment $fragment): self
    {
        return new self((int) round($fragment->fontSize), $fragment->bold);
    }

    public function matches(TextFragment $fragment): bool
    {
        return $this->equals(self::ofFragment($fragment));
    }

    public function equals(self $other): bool
    {
        return $this->fontSizeInPixels === $other->fontSizeInPixels && $this->isBold === $other->isBold;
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
            $key = $style->fontSizeInPixels . '|' . ($style->isBold ? '1' : '0');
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
