<?php

declare(strict_types=1);

namespace PdfReader\Layout;

/**
 * pdftohtml can write the texts of two neighbouring cells as one fragment ("Eigenes Fahrzeug  digitale Plattform").
 * A vertical rule that is drawn through such a fragment of a ruled grid shows that it is the text of two cells: the
 * fragment is cut at the word that starts nearest to the left edge of the text right of the rule. Where a word starts
 * is estimated from its place among the characters; a fragment without a word near that edge stays whole.
 *
 * @internal Helper of the layout reader, not part of the public API.
 */
final class GridCellFragments
{
    /** A rule runs through a fragment when the text reaches at least this far to both sides of it. */
    private const float TEXT_BESIDE_A_RULE_IN_PIXELS = 3.0;

    /** The estimate of a word start differs from the left edge of the column by no more than this (about 4 characters). */
    private const float MAX_ESTIMATE_ERROR_IN_PIXELS = 30.0;

    /**
     * @param list<Region> $regions of the page after the drawn rules have refined them
     */
    public static function cut(PageFragments $page, array $regions, PageRules $rules): PageFragments
    {
        $grids = array_values(array_filter($regions, static fn(Region $region): bool => $region->isRuledGrid));

        if ($grids === []) {
            return $page;
        }

        $verticals = MergedRules::of($rules->lines)->verticals;
        $fragments = [];

        foreach ($page->fragments as $fragment) {
            $grid = array_find($grids, static fn(Region $region): bool => $fragment->centerHeight() >= $region->top && $fragment->centerHeight() <= $region->bottom);

            array_push($fragments, ...($grid === null ? [$fragment] : self::cutAtRules($fragment, $grid, $verticals)));
        }

        return new PageFragments($page->width, $page->height, $fragments);
    }

    /**
     * @param list<array{position: float, stretches: non-empty-list<array{float, float}>}> $verticals from left to right
     *
     * @return non-empty-list<TextFragment>
     */
    private static function cutAtRules(TextFragment $fragment, Region $grid, array $verticals): array
    {
        $pieces = [];

        foreach ($verticals as $rule) {
            if (!self::runsThrough($rule, $fragment)) {
                continue;
            }

            $column = array_find($grid->columns, static fn(array $column): bool => $column['left'] >= $rule['position'] - self::TEXT_BESIDE_A_RULE_IN_PIXELS);
            $halves = $column === null ? null : self::cutNear($fragment, $column['left']);

            if ($halves !== null) {
                [$pieces[], $fragment] = $halves;
            }
        }

        return [...$pieces, $fragment];
    }

    /**
     * @param array{position: float, stretches: non-empty-list<array{float, float}>} $rule
     */
    private static function runsThrough(array $rule, TextFragment $fragment): bool
    {
        return $rule['position'] > $fragment->left + self::TEXT_BESIDE_A_RULE_IN_PIXELS
            && $rule['position'] < $fragment->right - self::TEXT_BESIDE_A_RULE_IN_PIXELS
            && array_any($rule['stretches'], static fn(array $stretch): bool => $stretch[0] <= $fragment->centerHeight() && $stretch[1] >= $fragment->centerHeight());
    }

    /**
     * @return array{TextFragment, TextFragment}|null the text left of the word that starts nearest to $x and the text
     *                                                from that word on, which starts at $x; null without a word near $x
     */
    private static function cutNear(TextFragment $fragment, float $x): ?array
    {
        $words = explode(' ', $fragment->text);
        $widthOfCharacter = ($fragment->right - $fragment->left) / max(1, mb_strlen($fragment->text));
        $charactersBefore = 0;
        $cutAt = null;
        $smallestError = self::MAX_ESTIMATE_ERROR_IN_PIXELS;

        for ($index = 1; $index < count($words); ++$index) {
            $charactersBefore += mb_strlen($words[$index - 1]) + 1;
            $error = abs($fragment->left + $charactersBefore * $widthOfCharacter - $x);

            if ($error <= $smallestError) {
                $smallestError = $error;
                $cutAt = $index;
            }
        }

        if ($cutAt === null) {
            return null;
        }

        $textBefore = implode(' ', array_slice($words, 0, $cutAt));

        return [
            self::partOf($fragment, $textBefore, $fragment->spaceBefore, true, $fragment->left, $fragment->left + mb_strlen($textBefore) * $widthOfCharacter),
            self::partOf($fragment, implode(' ', array_slice($words, $cutAt)), true, $fragment->spaceAfter, $x, $fragment->right),
        ];
    }

    private static function partOf(TextFragment $fragment, string $text, bool $spaceBefore, bool $spaceAfter, float $left, float $right): TextFragment
    {
        return new TextFragment($text, $spaceBefore, $spaceAfter, $fragment->top, $left, $right, $fragment->height, $fragment->fontSize, $fragment->bold, $fragment->italic, $fragment->isMarginReference);
    }
}
