<?php

declare(strict_types=1);

namespace PdfReader\Layout;

/**
 * The watermarks set as text: very large, pale letters that other text lies over. The angle is no sign, because
 * pdftohtml gives a slanted text a width like a level one, in one piece or in several rising ones; each piece is judged
 * by itself.
 *
 * The colour is the one that appears on white paper, so black letters set nearly transparent are pale ("invoice" of the
 * general corpus: black with an opacity of 0.067, a brightness of 0.93, 13.8 times as large as the body). White letters
 * stay white at any opacity, and fully transparent ones count as white: both are out of this rule.
 *
 * The measures stand in the spec of step 9Bc, "Measured", section 2: the watermarks of 13 pages against 623 other large
 * texts of 33 public documents. No single sign separates the two, the three together do.
 *
 * @internal Helper of the layout reader, not part of the public API.
 */
final class Watermarks
{
    /**
     * How many times as large as the body of its page. Watermarks have 4.8 to 7.2, the largest headings of the
     * private samples with watermarks 3.5; the bound lies in the gap between 3.5 and 4.8.
     */
    private const float MIN_SIZE_AGAINST_THE_BODY = 4.0;

    /**
     * Brightness goes from 0 (black) to 1 (white). Watermarks have at least 0.75, large coloured texts with smaller text
     * over them at most 0.59; the bound lies in the middle of the gap.
     */
    private const float MIN_BRIGHTNESS = 0.67;

    /**
     * White (1.0) is no watermark: nobody sees it on white paper, and on a dark ground it is a heading (9 cases in the
     * public documents). The palest watermark has 0.84 by its colour and 0.93 by its opacity (invoice).
     */
    private const float MAX_BRIGHTNESS = 0.95;

    /** How much red, green and blue add to the brightness: the weights of the luma (ITU-R BT.601), together 1. */
    private const float WEIGHT_OF_RED = 0.299;
    private const float WEIGHT_OF_GREEN = 0.587;
    private const float WEIGHT_OF_BLUE = 0.114;

    /** The value of a part of a colour at its brightest. */
    private const int FULL_PART = 255;

    /**
     * A large, pale text is a watermark when smaller text lies over it, or when the same text in the same size is such a
     * watermark on another page.
     *
     * @param list<DrawnPage> $pages all pages of the document
     *
     * @return array<int, array<int, true>> by page index: the indexes of the fragments that are watermarks
     */
    public static function findIndexes(array $pages): array
    {
        $bodySizes = array_map(static fn(DrawnPage $page): ?float => self::findBodySize($page->page->fragments), $pages);
        $watermarksOfPages = [];
        $pagesOfWatermarks = [];

        foreach ($pages as $pageIndex => $page) {
            $watermarksOfPages[$pageIndex] = self::findWatermarksUnderText($page, $bodySizes[$pageIndex]);

            foreach (array_keys($watermarksOfPages[$pageIndex]) as $index) {
                $pagesOfWatermarks[self::keyOfTextAndSize($page->page->fragments[$index])][$pageIndex] = true;
            }
        }

        foreach ($pages as $pageIndex => $page) {
            $watermarksOfPages[$pageIndex] += self::findWatermarksOfOtherPages($page, $pageIndex, $bodySizes[$pageIndex], $pagesOfWatermarks);
            ksort($watermarksOfPages[$pageIndex]);
        }

        return $watermarksOfPages;
    }

    /**
     * @return array<int, true>
     */
    private static function findWatermarksUnderText(DrawnPage $page, ?float $bodySize): array
    {
        $watermarks = [];

        foreach ($page->page->fragments as $index => $fragment) {
            if (self::isMuchLargerThanTheBody($fragment, $bodySize) && self::isPale($page, $index) && self::hasSmallerTextOverIt($fragment, $page->page->fragments)) {
                $watermarks[$index] = true;
            }
        }

        return $watermarks;
    }

    /**
     * On a page with hardly any other text the watermark is the most text, so its own size is measured as the body: there
     * the size says nothing, and the watermark of the other page decides alone.
     *
     * @param array<string, array<int, true>> $pagesOfWatermarks the indexes of the pages by the text and size of their watermarks
     *
     * @return array<int, true>
     */
    private static function findWatermarksOfOtherPages(DrawnPage $page, int $pageIndex, ?float $bodySize, array $pagesOfWatermarks): array
    {
        $watermarks = [];

        foreach ($page->page->fragments as $index => $fragment) {
            $otherPages = array_diff_key($pagesOfWatermarks[self::keyOfTextAndSize($fragment)] ?? [], [$pageIndex => true]);
            $hasTheSize = $fragment->fontSize === $bodySize || self::isMuchLargerThanTheBody($fragment, $bodySize);

            if ($otherPages !== [] && $hasTheSize && !$fragment->hasNoWidth() && self::isPale($page, $index)) {
                $watermarks[$index] = true;
            }
        }

        return $watermarks;
    }

    /**
     * @param list<TextFragment> $fragments
     *
     * @return float|null the font size with the most characters, null for a page without text that is wide enough to be read
     */
    private static function findBodySize(array $fragments): ?float
    {
        $charactersBySize = [];

        foreach ($fragments as $fragment) {
            if (!$fragment->isFarTooNarrow()) {
                $key = (string) $fragment->fontSize;
                $charactersBySize[$key] = ($charactersBySize[$key] ?? 0) + mb_strlen($fragment->text);
            }
        }

        return $charactersBySize === [] ? null : (float) array_search(max($charactersBySize), $charactersBySize, true);
    }

    /**
     * A font whose size pdftohtml does not name counts as 0, and against that every text would be large.
     */
    private static function isMuchLargerThanTheBody(TextFragment $fragment, ?float $bodySize): bool
    {
        return $bodySize !== null && $bodySize > 0.0 && $fragment->fontSize >= self::MIN_SIZE_AGAINST_THE_BODY * $bodySize;
    }

    private static function isPale(DrawnPage $page, int $fragmentIndex): bool
    {
        $brightness = self::measureBrightness($page->fontColours[$fragmentIndex] ?? null);

        return $brightness !== null && $brightness >= self::MIN_BRIGHTNESS && $brightness <= self::MAX_BRIGHTNESS;
    }

    /**
     * @return float|null the luma of the colour, null when there is none or when it is written in another way
     */
    private static function measureBrightness(?string $colour): ?float
    {
        if ($colour === null || preg_match(FontColour::PATTERN, $colour, $parts) !== 1) {
            return null;
        }

        $weightedSum = self::WEIGHT_OF_RED * hexdec($parts[1]) + self::WEIGHT_OF_GREEN * hexdec($parts[2]) + self::WEIGHT_OF_BLUE * hexdec($parts[3]);

        return $weightedSum / self::FULL_PART;
    }

    /**
     * A fragment without a width has no box, so neither can it lie over another nor another over it.
     *
     * @param list<TextFragment> $fragments of the page
     */
    private static function hasSmallerTextOverIt(TextFragment $largeText, array $fragments): bool
    {
        return !$largeText->hasNoWidth() && array_any(
            $fragments,
            static fn(TextFragment $fragment): bool => $fragment->fontSize < $largeText->fontSize
                && !$fragment->hasNoWidth()
                && $fragment->left < $largeText->right
                && $fragment->right > $largeText->left
                && $fragment->top < $largeText->top + $largeText->height
                && $fragment->top + $fragment->height > $largeText->top,
        );
    }

    private static function keyOfTextAndSize(TextFragment $fragment): string
    {
        return $fragment->fontSize . ' ' . $fragment->text;
    }
}
