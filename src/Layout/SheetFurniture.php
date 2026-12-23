<?php

declare(strict_types=1);

namespace PdfReader\Layout;

/**
 * Places the upright text of a sheet set sideways on the turned page. Such text is the furniture of the sheet, a page
 * number for instance. It is not turned: a header stays a header and a footer a footer, so that the page number analysis
 * finds the number where the upright pages have theirs.
 *
 * The fragments of the upper half of the sheet keep their distance to the upper edge, those of the lower half their
 * distance to the lower edge. A half that comes too near to the turned text moves as a whole, to the first of these
 * places that has room:
 * 1. on its own side, with the full gap to the text;
 * 2. on its own side at the edge of the page, with a smaller gap, because a header should stay a header;
 * 3. on the other side of the text, beyond the half that stands there, with the full gap;
 * 4. between the text and that half, with the full gap to the text; no gap to that half is needed.
 * Without room anywhere it stays where it is, even where a turned text that fills the page stands: no word is lost.
 *
 * SheetFurnitureColumns says where the fragments stand across the page. FurnitureAmongTurnedText keeps a half that stays
 * from being written together with the turned text.
 *
 * Accepted limits of a half that stays: its text can stand in a row of the turned text, as a run of its own (but a small
 * raised number is taken for a footnote marker there, like any other), and two upright lines across the middle of the
 * sheet can swap their order on a page wider than the sheet.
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
        $leftEdges = SheetFurnitureColumns::findLeftEdges($uprightFragments, $turn);

        foreach ($uprightFragments as $index => $fragment) {
            $left = $leftEdges[$index];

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

        return $turnedFragments === []
            ? array_values($placedFragments)
            : FurnitureAmongTurnedText::keepApart(array_values($placedFragments), $turnedFragments);
    }

    /**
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

        $lowerHalfBelowText = $lowerHalf === [] ? [] : self::keepBelowTextIfRoom($lowerHalf, $bottomOfText, $pageHeight);
        $placedUpperHalf = $upperHalf === [] ? [] : (self::keepAboveTextIfRoom($upperHalf, $topOfText)
            ?? self::moveToTheLowerSide($upperHalf, $lowerHalfBelowText ?? $lowerHalf, $bottomOfText, $pageHeight));
        $placedLowerHalf = $lowerHalf === [] ? [] : ($lowerHalfBelowText
            ?? self::moveToTheUpperSide($lowerHalf, $placedUpperHalf, $topOfText));

        return [$placedUpperHalf, $placedLowerHalf];
    }

    /**
     * Moves the upper half up as far as the full gap needs it, but not beyond the edge of the page.
     *
     * @param non-empty-array<int, TextFragment> $upperHalf
     *
     * @return non-empty-array<int, TextFragment>|null null when it reaches into the turned text even at the edge
     */
    private static function keepAboveTextIfRoom(array $upperHalf, float $topOfText): ?array
    {
        $offsetToTheEdge = min(0.0, -min(array_map(self::topOf(...), $upperHalf)));
        $offset = max($offsetToTheEdge, self::findOffsetAbove($upperHalf, $topOfText));

        return self::bottomOf(self::findLowest($upperHalf)) + $offset > $topOfText ? null : self::moveVertically($upperHalf, $offset);
    }

    /**
     * Moves the lower half down as far as the full gap needs it, but not beyond the edge of the page.
     *
     * @param non-empty-array<int, TextFragment> $lowerHalf
     *
     * @return non-empty-array<int, TextFragment>|null null when it reaches into the turned text even at the edge
     */
    private static function keepBelowTextIfRoom(array $lowerHalf, float $bottomOfText, float $pageHeight): ?array
    {
        $offsetToTheEdge = max(0.0, $pageHeight - max(array_map(self::bottomOf(...), $lowerHalf)));
        $offset = min($offsetToTheEdge, self::findOffsetBelow($lowerHalf, $bottomOfText));

        return self::findHighest($lowerHalf)->top + $offset < $bottomOfText ? null : self::moveVertically($lowerHalf, $offset);
    }

    /**
     * Beyond the lower half, else between the turned text and the lower half, else the upper half stays.
     *
     * @param non-empty-array<int, TextFragment> $upperHalf
     * @param array<int, TextFragment>           $lowerHalf
     *
     * @return non-empty-array<int, TextFragment>
     */
    private static function moveToTheLowerSide(array $upperHalf, array $lowerHalf, float $bottomOfText, float $pageHeight): array
    {
        $bottomOfLowerHalf = max([$bottomOfText, ...array_map(self::bottomOf(...), $lowerHalf)]);
        $topOfLowerHalf = min([$pageHeight, ...array_map(self::topOf(...), $lowerHalf)]);

        return self::moveBelowIfRoom($upperHalf, $bottomOfLowerHalf, $pageHeight)
            ?? self::moveBelowIfRoom($upperHalf, $bottomOfText, $topOfLowerHalf)
            ?? $upperHalf;
    }

    /**
     * Beyond the upper half, else between the upper half and the turned text, else the lower half stays.
     *
     * @param non-empty-array<int, TextFragment> $lowerHalf
     * @param array<int, TextFragment>           $upperHalf
     *
     * @return non-empty-array<int, TextFragment>
     */
    private static function moveToTheUpperSide(array $lowerHalf, array $upperHalf, float $topOfText): array
    {
        $topOfUpperHalf = min([$topOfText, ...array_map(self::topOf(...), $upperHalf)]);
        $bottomOfUpperHalf = max([0.0, ...array_map(self::bottomOf(...), $upperHalf)]);

        return self::moveAboveIfRoom($lowerHalf, $topOfUpperHalf, 0.0)
            ?? self::moveAboveIfRoom($lowerHalf, $topOfText, $bottomOfUpperHalf)
            ?? $lowerHalf;
    }

    /**
     * @param non-empty-array<int, TextFragment> $fragments
     *
     * @return non-empty-array<int, TextFragment>|null null when a fragment would start above the highest top allowed
     */
    private static function moveAboveIfRoom(array $fragments, float $limit, float $highestTopAllowed): ?array
    {
        $movedFragments = self::moveVertically($fragments, self::findOffsetAbove($fragments, $limit));

        return min(array_map(self::topOf(...), $movedFragments)) < $highestTopAllowed ? null : $movedFragments;
    }

    /**
     * @param non-empty-array<int, TextFragment> $fragments
     *
     * @return non-empty-array<int, TextFragment>|null null when a fragment would end below the lowest bottom allowed
     */
    private static function moveBelowIfRoom(array $fragments, float $limit, float $lowestBottomAllowed): ?array
    {
        $movedFragments = self::moveVertically($fragments, self::findOffsetBelow($fragments, $limit));

        return max(array_map(self::bottomOf(...), $movedFragments)) > $lowestBottomAllowed ? null : $movedFragments;
    }

    /**
     * How far the fragments have to move for the full gap above a limit, 0 when they keep it already.
     *
     * @param non-empty-array<int, TextFragment> $fragments
     */
    private static function findOffsetAbove(array $fragments, float $limit): float
    {
        $nearest = self::findLowest($fragments);

        return min(0.0, $limit - self::MIN_GAP_TO_THE_TURNED_TEXT_IN_HEIGHTS * $nearest->height - self::bottomOf($nearest));
    }

    /**
     * How far the fragments have to move for the full gap below a limit, 0 when they keep it already.
     *
     * @param non-empty-array<int, TextFragment> $fragments
     */
    private static function findOffsetBelow(array $fragments, float $limit): float
    {
        $nearest = self::findHighest($fragments);

        return max(0.0, $limit + self::MIN_GAP_TO_THE_TURNED_TEXT_IN_HEIGHTS * $nearest->height - $nearest->top);
    }

    /**
     * @param non-empty-array<int, TextFragment> $fragments
     *
     * @return TextFragment the one that ends lowest, the taller one of two that end together
     */
    private static function findLowest(array $fragments): TextFragment
    {
        usort($fragments, static fn(TextFragment $a, TextFragment $b): int => [self::bottomOf($b), $b->height] <=> [self::bottomOf($a), $a->height]);

        return $fragments[0];
    }

    /**
     * @param non-empty-array<int, TextFragment> $fragments
     *
     * @return TextFragment the one that starts highest, the taller one of two that start together
     */
    private static function findHighest(array $fragments): TextFragment
    {
        usort($fragments, static fn(TextFragment $a, TextFragment $b): int => [$a->top, $b->height] <=> [$b->top, $a->height]);

        return $fragments[0];
    }

    /**
     * @param non-empty-array<int, TextFragment> $fragments
     *
     * @return non-empty-array<int, TextFragment>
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
