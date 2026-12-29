<?php

declare(strict_types=1);

namespace PdfReader\Layout;

/**
 * pdftohtml can write the texts of two neighbouring cells as one fragment ("Eigenes Fahrzeug  digitale Plattform").
 * A vertical rule that is drawn through such a fragment of a ruled grid shows that it is the text of two cells: the
 * fragment is cut at the word that starts nearest to the left edge of the text right of the rule. Where a word starts
 * is estimated from its place among the characters; a fragment without a word near that edge stays whole.
 *
 * A grid of amounts is cut at the drawn borders of its cells: at the gap between two words that lies nearest to the rule,
 * where the word before ends (amounts are right-aligned) or the word after starts.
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
     * The weighted estimate spreads a wide gap between right-aligned cells over the letters, so it is further off where
     * the texts of two cells stand far apart (a value ending at the left rule of the next cell).
     */
    private const float MAX_ESTIMATE_ERROR_OF_THE_WEIGHTED_ESTIMATE_IN_PIXELS = 40.0;

    /**
     * The text behind a cut at a rule has room for at least this share of its width there: pdftohtml counts the spaces at
     * the end of a fragment into its width, so a label ("B 2027   ") may reach over the rule without any text beyond it.
     */
    private const float MIN_SHARE_OF_THE_REST_RIGHT_OF_A_CUT = 0.5;

    /** Widths of Helvetica (1/1000 of the type size) of the characters whose width differs from an ordinary one. */
    private const array CHARACTER_WIDTHS = [
        ' ' => 278, '!' => 278, '"' => 355, '%' => 889, '&' => 667, "'" => 191, '(' => 333, ')' => 333, '*' => 389, '+' => 584,
        ',' => 278, '-' => 333, '–' => 556, '.' => 278, '/' => 278, ':' => 278, ';' => 278, '@' => 1015,
        'A' => 667, 'B' => 667, 'C' => 722, 'D' => 722, 'E' => 667, 'F' => 611, 'G' => 778, 'H' => 722, 'I' => 278, 'J' => 500,
        'K' => 667, 'L' => 556, 'M' => 833, 'N' => 722, 'O' => 778, 'P' => 667, 'Q' => 778, 'R' => 722, 'S' => 667, 'T' => 611,
        'U' => 722, 'V' => 667, 'W' => 944, 'X' => 667, 'Y' => 667, 'Z' => 611,
        'c' => 500, 'f' => 278, 'i' => 222, 'j' => 222, 'k' => 500, 'l' => 222, 'm' => 833, 'r' => 333, 's' => 500, 't' => 278,
        'v' => 500, 'w' => 722, 'x' => 500, 'y' => 500, 'z' => 500,
    ];

    /** Digits and the lower-case letters not listed are as wide as this. */
    private const int CHARACTER_WIDTH_OF_AN_UNLISTED_CHARACTER = 556;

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

            array_push($fragments, ...($grid === null ? [$fragment] : self::cutAtRules($fragment, $grid, $grid->amountGrid === null ? $verticals : self::bordersOf($grid->amountGrid))));
        }

        return new PageFragments($page->width, $page->height, $fragments);
    }

    /**
     * Cuts a fragment at the sides of the cells it runs through, as a fragment of a grid of amounts is cut. The words of
     * the fragments write the text; a fragment without a gap between two words near a side stays whole there.
     *
     * @param non-empty-list<float> $positions from left to right
     *
     * @return non-empty-list<TextFragment>
     */
    public static function cutAtPositions(TextFragment $fragment, array $positions): array
    {
        return self::cutAtBordersOfAmounts($fragment, array_map(static fn(float $position): array => ['position' => $position, 'stretches' => [[-INF, INF]]], $positions));
    }

    /**
     * @return list<array{position: float, stretches: list<array{float, float}>}> from left to right
     */
    private static function bordersOf(AmountGrid $grid): array
    {
        return array_map(
            static fn(int $column, array $stretches): array => ['position' => $grid->columns[$column]['right'], 'stretches' => $stretches],
            array_keys($grid->borders),
            $grid->borders,
        );
    }

    /**
     * @param list<array{position: float, stretches: list<array{float, float}>}> $verticals from left to right
     *
     * @return non-empty-list<TextFragment>
     */
    private static function cutAtRules(TextFragment $fragment, Region $grid, array $verticals): array
    {
        if ($grid->amountGrid !== null) {
            return self::cutAtBordersOfAmounts($fragment, $verticals);
        }

        $pieces = [];

        foreach ($verticals as $rule) {
            if (!self::runsThrough($rule, $fragment)) {
                continue;
            }

            $halves = self::cutAtColumnRightOf($rule['position'], $fragment, $grid);

            if ($halves !== null) {
                [$pieces[], $fragment] = $halves;
            }
        }

        return [...$pieces, $fragment];
    }

    /**
     * @return array{TextFragment, TextFragment}|null
     */
    private static function cutAtColumnRightOf(float $rule, TextFragment $fragment, Region $grid): ?array
    {
        $column = array_find($grid->columns, static fn(array $column): bool => $column['left'] >= $rule - self::TEXT_BESIDE_A_RULE_IN_PIXELS);

        return $column === null ? null : self::cutNear($fragment, $column['left']);
    }

    /**
     * @param array{position: float, stretches: list<array{float, float}>} $rule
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

    /**
     * Cuts a text at the drawn borders it runs through. Where a word starts is estimated from the widths of the letters
     * (a capital is wider than a digit, "i" and "l" are narrow), measured against the whole text, so a rule falls into
     * the gap it lies nearest to even where the words are of very different widths. The text before the cut ends at
     * the border or earlier, the text behind it starts at the border.
     *
     * @param list<array{position: float, stretches: list<array{float, float}>}> $borders from left to right
     *
     * @return non-empty-list<TextFragment>
     */
    private static function cutAtBordersOfAmounts(TextFragment $fragment, array $borders): array
    {
        $words = explode(' ', $fragment->text);
        $weights = array_map(static fn(string $word): float => self::weightOf($word), $words);
        $spaceWeight = self::weightOf(' ');
        $pixelsPerWeight = ($fragment->right - $fragment->left) / max(1.0, array_sum($weights) + $spaceWeight * (count($words) - 1));
        $cutsBefore = [];
        $weightBefore = 0.0;
        $startOfWord = [];

        foreach ($words as $index => $word) {
            $startOfWord[$index] = $fragment->left + $weightBefore * $pixelsPerWeight;
            $weightBefore += $weights[$index] + $spaceWeight;
        }

        $previousCut = 0;

        foreach ($borders as $border) {
            if (!self::runsThrough($border, $fragment)) {
                continue;
            }

            $cutAt = self::findWordNearest($border['position'], $startOfWord, $weights, $spaceWeight * $pixelsPerWeight, $fragment->right, $pixelsPerWeight, $previousCut);

            if ($cutAt !== null) {
                $cutsBefore[$cutAt] = $border['position'];
                $previousCut = $cutAt;
            }
        }

        return self::buildPiecesAt($fragment, $words, $startOfWord, $cutsBefore, $pixelsPerWeight, $weights);
    }

    /**
     * @param array<int, float> $startOfWord
     * @param array<int, float> $weights
     */
    private static function findWordNearest(float $x, array $startOfWord, array $weights, float $spaceInPixels, float $right, float $pixelsPerWeight, int $previousCut): ?int
    {
        $found = null;
        $smallestError = self::MAX_ESTIMATE_ERROR_OF_THE_WEIGHTED_ESTIMATE_IN_PIXELS;

        for ($index = max(1, $previousCut + 1); $index < count($startOfWord); ++$index) {
            $error = min(abs($startOfWord[$index] - $x), abs($startOfWord[$index] - $spaceInPixels - $x));
            $restWidth = $right - $startOfWord[$index];
            $hasRoomForTheRest = $right - $x >= self::MIN_SHARE_OF_THE_REST_RIGHT_OF_A_CUT * $restWidth;

            if ($hasRoomForTheRest && $error <= $smallestError) {
                $smallestError = $error;
                $found = $index;
            }
        }

        return $found;
    }

    /**
     * @param list<string>      $words
     * @param array<int, float> $startOfWord
     * @param array<int, float> $cutsBefore  the border by the index of the word that starts behind it
     * @param array<int, float> $weights
     *
     * @return non-empty-list<TextFragment>
     */
    private static function buildPiecesAt(TextFragment $fragment, array $words, array $startOfWord, array $cutsBefore, float $pixelsPerWeight, array $weights): array
    {
        if ($cutsBefore === []) {
            return [$fragment];
        }

        ksort($cutsBefore);
        $indexes = array_keys($cutsBefore);
        $pieces = [];
        $from = 0;
        $left = $fragment->left;

        foreach ($indexes as $cutIndex) {
            $textBefore = implode(' ', array_slice($words, $from, $cutIndex - $from));
            $estimatedEnd = $startOfWord[$cutIndex - 1] + $weights[$cutIndex - 1] * $pixelsPerWeight;
            $pieces[] = self::partOf($fragment, $textBefore, $from === 0 ? $fragment->spaceBefore : true, true, $left, min($cutsBefore[$cutIndex], $estimatedEnd));
            $from = $cutIndex;
            $left = $cutsBefore[$cutIndex];
        }

        $pieces[] = self::partOf($fragment, implode(' ', array_slice($words, $from)), true, $fragment->spaceAfter, $left, $fragment->right);

        return $pieces;
    }

    /**
     * The width of a word in 1/1000 of the size of the type, after the Helvetica metrics (the face of the tables measured
     * is of the same build): only the proportions between letters matter.
     */
    private static function weightOf(string $word): float
    {
        $weight = 0.0;

        foreach (mb_str_split($word) as $character) {
            $weight += self::CHARACTER_WIDTHS[$character] ?? self::CHARACTER_WIDTH_OF_AN_UNLISTED_CHARACTER;
        }

        return $weight;
    }

    private static function partOf(TextFragment $fragment, string $text, bool $spaceBefore, bool $spaceAfter, float $left, float $right): TextFragment
    {
        return new TextFragment($text, $spaceBefore, $spaceAfter, $fragment->top, $left, $right, $fragment->height, $fragment->fontSize, $fragment->bold, $fragment->italic, $fragment->isMarginReference);
    }
}
