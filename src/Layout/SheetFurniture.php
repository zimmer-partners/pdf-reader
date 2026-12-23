<?php

declare(strict_types=1);

namespace PdfReader\Layout;

/**
 * Places the upright text of a sheet set sideways on the turned page. Such text is the furniture of the sheet, a page
 * number for instance. It is not turned: a header stays a header and a footer a footer, so that the page number analysis
 * finds the number where the upright pages have theirs.
 *
 * The fragments of the upper half of the sheet keep their distance to the upper edge, those of the lower half their
 * distance to the lower edge. A half that comes too near to the turned text moves away from it as a whole, or to the
 * other side of the text when its own side has no room.
 *
 * @internal Helper of the layout reader, not part of the public API.
 */
final class SheetFurniture
{
    /**
     * The furniture must not join a row of the turned text. The value, in heights of the fragment nearest to the turned
     * text, was chosen and not measured.
     */
    public const float MIN_GAP_TO_THE_TURNED_TEXT_IN_HEIGHTS = 0.5;

    /**
     * @param list<TextFragment> $uprightFragments with their place on the sheet
     * @param list<TextFragment> $turnedFragments  with their place on the turned page
     *
     * @return list<TextFragment> all upright fragments in the order given, with their place on the turned page
     */
    public static function place(array $uprightFragments, PageTurn $turn, array $turnedFragments): array
    {
        $upperHalf = [];
        $lowerHalf = [];

        foreach ($uprightFragments as $index => $fragment) {
            $left = self::findLeftOnThePage($fragment, $turn);

            if ($fragment->centerHeight() < $turn->sheetHeight / 2) {
                $upperHalf[$index] = self::copyTo($fragment, $left, $fragment->top);
            } else {
                $lowerHalf[$index] = self::copyTo($fragment, $left, $fragment->top + $turn->pageHeight() - $turn->sheetHeight);
            }
        }

        if ($turnedFragments !== []) {
            [$upperHalf, $lowerHalf] = self::clearTheTurnedText($upperHalf, $lowerHalf, $turnedFragments, $turn->pageHeight());
        }

        $placedFragments = $upperHalf + $lowerHalf;
        ksort($placedFragments);

        return array_values($placedFragments);
    }

    /**
     * The middle keeps its share of the width.
     */
    private static function findLeftOnThePage(TextFragment $fragment, PageTurn $turn): float
    {
        $middleOnTheSheet = ($fragment->left + $fragment->right) / 2;

        return $middleOnTheSheet / $turn->sheetWidth * $turn->pageWidth() - ($fragment->right - $fragment->left) / 2;
    }

    /**
     * A half without room on either side stays where it is, and the other half does not move over it.
     *
     * @param array<int, TextFragment>     $upperHalf
     * @param array<int, TextFragment>     $lowerHalf
     * @param non-empty-list<TextFragment> $turnedFragments
     *
     * @return array{array<int, TextFragment>, array<int, TextFragment>} the upper and the lower half
     */
    private static function clearTheTurnedText(array $upperHalf, array $lowerHalf, array $turnedFragments, float $pageHeight): array
    {
        $topOfText = min(array_map(self::topOf(...), $turnedFragments));
        $bottomOfText = max(array_map(self::bottomOf(...), $turnedFragments));

        $upperHalfAboveText = self::moveAboveIfRoom($upperHalf, $topOfText);
        $lowerHalfBelowText = self::moveBelowIfRoom($lowerHalf, $bottomOfText, $pageHeight);

        $lowestBottom = max([$bottomOfText, ...array_map(self::bottomOf(...), $lowerHalfBelowText ?? $lowerHalf)]);
        $placedUpperHalf = $upperHalfAboveText ?? self::moveBelowIfRoom($upperHalf, $lowestBottom, $pageHeight) ?? $upperHalf;

        $highestTop = min([$topOfText, ...array_map(self::topOf(...), $placedUpperHalf)]);
        $placedLowerHalf = $lowerHalfBelowText ?? self::moveAboveIfRoom($lowerHalf, $highestTop) ?? $lowerHalf;

        return [$placedUpperHalf, $placedLowerHalf];
    }

    /**
     * Moves the fragments up together, only as far as the gap needs it.
     *
     * @param array<int, TextFragment> $fragments
     *
     * @return array<int, TextFragment>|null null when a fragment would start above the page
     */
    private static function moveAboveIfRoom(array $fragments, float $limit): ?array
    {
        if ($fragments === []) {
            return [];
        }

        [$bottomOfNearest, $heightOfNearest] = max(array_map(static fn(TextFragment $fragment): array => [self::bottomOf($fragment), $fragment->height], $fragments));
        $offset = $limit - self::MIN_GAP_TO_THE_TURNED_TEXT_IN_HEIGHTS * $heightOfNearest - $bottomOfNearest;

        if ($offset >= 0.0) {
            return $fragments;
        }

        $newTop = min(array_map(self::topOf(...), $fragments)) + $offset;

        return $newTop < 0.0 ? null : self::moveVertically($fragments, $offset);
    }

    /**
     * Moves the fragments down together, only as far as the gap needs it.
     *
     * @param array<int, TextFragment> $fragments
     *
     * @return array<int, TextFragment>|null null when a fragment would end below the page
     */
    private static function moveBelowIfRoom(array $fragments, float $limit, float $pageHeight): ?array
    {
        if ($fragments === []) {
            return [];
        }

        // The negative height lets the higher one of two fragments with the same top decide.
        [$topOfNearest, $negativeHeightOfNearest] = min(array_map(static fn(TextFragment $fragment): array => [$fragment->top, -$fragment->height], $fragments));
        $offset = $limit + self::MIN_GAP_TO_THE_TURNED_TEXT_IN_HEIGHTS * -$negativeHeightOfNearest - $topOfNearest;

        if ($offset <= 0.0) {
            return $fragments;
        }

        $newBottom = max(array_map(self::bottomOf(...), $fragments)) + $offset;

        return $newBottom > $pageHeight ? null : self::moveVertically($fragments, $offset);
    }

    /**
     * @param array<int, TextFragment> $fragments
     *
     * @return array<int, TextFragment>
     */
    private static function moveVertically(array $fragments, float $offset): array
    {
        return array_map(static fn(TextFragment $fragment): TextFragment => self::copyTo($fragment, $fragment->left, $fragment->top + $offset), $fragments);
    }

    private static function copyTo(TextFragment $fragment, float $left, float $top): TextFragment
    {
        return new TextFragment(
            text: $fragment->text,
            spaceBefore: $fragment->spaceBefore,
            spaceAfter: $fragment->spaceAfter,
            top: $top,
            left: $left,
            right: $left + $fragment->right - $fragment->left,
            height: $fragment->height,
            fontSize: $fragment->fontSize,
            bold: $fragment->bold,
            italic: $fragment->italic,
            isMarginReference: $fragment->isMarginReference,
            isDrawnTwice: $fragment->isDrawnTwice,
        );
    }

    private static function topOf(TextFragment $fragment): float
    {
        return $fragment->top;
    }

    private static function bottomOf(TextFragment $fragment): float
    {
        return $fragment->top + $fragment->height;
    }
}
