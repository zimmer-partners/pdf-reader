<?php

declare(strict_types=1);

namespace PdfReader\Layout;

/**
 * Keeps the upright text of a sheet set sideways apart from the turned text among which it stands, because the page has
 * no room for it above or below: the reader would write two fragments of a row that touch or overlap together, as one word.
 *
 * @internal Helper of SheetFurniture, not part of the public API.
 */
final class FurnitureAmongTurnedText
{
    /**
     * An upright fragment at the height of the turned text gets a space on both sides, except between two upright
     * fragments that the reader writes together. Where a turned text starts between those two, they are apart as well.
     *
     * @param list<TextFragment>           $furniture       with its place on the turned page
     * @param non-empty-list<TextFragment> $turnedFragments
     *
     * @return list<TextFragment> the furniture in the order given; what stands clear of the turned text is unchanged
     */
    public static function keepApart(array $furniture, array $turnedFragments): array
    {
        $topOfText = min(array_map(static fn(TextFragment $fragment): float => $fragment->top, $turnedFragments));
        $bottomOfText = max(array_map(static fn(TextFragment $fragment): float => $fragment->top + $fragment->height, $turnedFragments));
        $furnitureApart = $furniture;

        foreach (FragmentRows::of([...$furniture, ...$turnedFragments]) as $row) {
            foreach ($row as $i => $fragment) {
                $index = array_search($fragment, $furniture, true);

                if ($index !== false && $fragment->top < $bottomOfText && $fragment->top + $fragment->height > $topOfText) {
                    $furnitureApart[$index] = $fragment->withSpaces(
                        before: !self::areOneWord($row[$i - 1] ?? null, $fragment, $furniture),
                        after: !self::areOneWord($fragment, $row[$i + 1] ?? null, $furniture),
                    );
                }
            }
        }

        return array_values($furnitureApart);
    }

    /**
     * @param list<TextFragment> $furniture
     */
    private static function areOneWord(?TextFragment $fragment, ?TextFragment $next, array $furniture): bool
    {
        return $fragment !== null
            && $next !== null
            && in_array($fragment, $furniture, true)
            && in_array($next, $furniture, true)
            && $fragment->isWrittenTogetherWith($next);
    }
}
