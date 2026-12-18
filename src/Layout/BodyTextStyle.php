<?php

declare(strict_types=1);

namespace PdfReader\Layout;

/**
 * The look of the body text: the font size (rounded to whole pixels) that carries the most characters. Bold and plain text of
 * one size are one style, as in {@see RowMeasure::isMostlySetIn()}: a bold lead-in belongs to the body. The fragments carry no
 * font name, so the font family is not part of the style.
 *
 * Several sizes with the same number of characters: the size that appears first wins.
 *
 * @internal Helper of the text frame analysis, not part of the public API.
 */
final readonly class BodyTextStyle
{
    /**
     * A page keeps the style of the document when its own most frequent size is smaller than the document's and at least this
     * many rows of the page are set in the document's size: a quoted passage in 15 pixels before the 17 pixel answer
     * (page 2 of 26.5287.02 and 26.5365.02 of bs-docs, 16 and 10 rows of the answer) is no body text. The first page of such a
     * document has only the letter head (6 and 7 rows) in 17 pixels beside the quoted text, and keeps the smaller style.
     */
    private const MIN_ROWS_IN_THE_DOCUMENT_STYLE_TO_OVERRULE_A_SMALLER_STYLE = 10;

    /** A row is a heading (or a title) when its font is at least this many times as large as the body font (bvb p5: 36 pixels against 14). */
    public const HEADING_SIZE_FACTOR = 1.25;

    public function __construct(public int $fontSizeInPixels) {}

    public function headingSizeInPixels(): float
    {
        return self::HEADING_SIZE_FACTOR * $this->fontSizeInPixels;
    }

    /**
     * @param ?self $documentStyle the style of the whole document, to overrule a quoted passage that is set smaller
     *
     * @return ?self the style with the most characters on this page; null if the page has no text
     */
    public static function ofPage(PageFragments $page, ?self $documentStyle = null): ?self
    {
        $pageStyle = self::ofFragments($page->fragments);

        if ($pageStyle === null || $documentStyle === null || $pageStyle->fontSizeInPixels >= $documentStyle->fontSizeInPixels) {
            return $pageStyle;
        }

        $rowsInDocumentStyle = count(array_filter(
            FragmentRows::of($page->fragments),
            static fn(array $row): bool => RowMeasure::isMostlySetIn($row, $documentStyle),
        ));

        return $rowsInDocumentStyle >= self::MIN_ROWS_IN_THE_DOCUMENT_STYLE_TO_OVERRULE_A_SMALLER_STYLE ? $documentStyle : $pageStyle;
    }

    /**
     * @param list<PageFragments> $pages
     *
     * @return ?self the style with the most characters in the whole document; null if it has no text
     */
    public static function ofPages(array $pages): ?self
    {
        return self::ofFragments(array_merge(...array_map(static fn(PageFragments $page): array => $page->fragments, $pages)));
    }

    /**
     * Whether the fragment is set in the size of the body text. Bold text of the same size counts.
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
        $characterCountOfSize = [];

        foreach ($fragments as $fragment) {
            $size = (int) round($fragment->fontSize);
            $characterCountOfSize[$size] = ($characterCountOfSize[$size] ?? 0) + mb_strlen(trim($fragment->text));
        }

        arsort($characterCountOfSize);
        $sizeOfMostCharacters = array_key_first($characterCountOfSize);

        if ($sizeOfMostCharacters === null || $characterCountOfSize[$sizeOfMostCharacters] === 0) {
            return null;
        }

        return new self($sizeOfMostCharacters);
    }
}
