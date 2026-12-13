<?php

declare(strict_types=1);

namespace PdfReader\Layout;

/**
 * Finds the pages whose drawn rules are worth reading although the column analysis found no columns on them: somewhere
 * text stands on both sides of a gutter over a few rows, wide enough for two columns of paragraphs. This is a cheap test
 * to save drawing pages; it decides nothing about the text. It asks for more pages than it needs to (a form of labels
 * and values), never for a page of one column of running text.
 *
 * @internal Helper of the layout reader, not part of the public API.
 */
final class TextBesideText
{
    /** Rows of words on each side: a framed table of the corpus has at least this many. */
    private const MIN_ROWS_ON_EACH_SIDE = 3;

    private const TWO_WORDS_PATTERN = '/\p{L}{2}.*\s.*\p{L}{2}/u';

    private const SAME_EDGE_TOLERANCE_IN_PIXELS = TextCellMeasures::SAME_EDGE_TOLERANCE_IN_PIXELS;

    public static function isOn(PageFragments $page): bool
    {
        $rows = FragmentRows::of($page->fragments);

        return array_any(self::findRecurringLeftEdges($rows), static fn(float $edge): bool => self::isGutterLeftOf($edge, $rows));
    }

    /**
     * @param list<non-empty-list<TextFragment>> $rows
     *
     * @return list<float> the left edges that enough rows have a fragment at
     */
    private static function findRecurringLeftEdges(array $rows): array
    {
        $lefts = [];

        foreach ($rows as $row) {
            foreach ($row as $fragment) {
                $lefts[] = $fragment->left;
            }
        }

        sort($lefts);
        $edges = [];
        $first = null;
        $count = 0;

        foreach ([...$lefts, INF] as $left) {
            if ($first !== null && $left - $first > self::SAME_EDGE_TOLERANCE_IN_PIXELS) {
                if ($count >= self::MIN_ROWS_ON_EACH_SIDE) {
                    $edges[] = $first;
                }

                $first = null;
            }

            if ($first === null) {
                $first = $left;
                $count = 0;
            }

            ++$count;
        }

        return $edges;
    }

    /**
     * Whether over a run of rows that no text crosses the edge, enough rows have text left of it and at it, and the two
     * sides are as wide as columns of paragraphs.
     *
     * @param list<non-empty-list<TextFragment>> $rows
     */
    private static function isGutterLeftOf(float $edge, array $rows): bool
    {
        [$leftRows, $rightRows, $leftmost, $rightmost] = [0, 0, $edge, $edge];

        foreach ($rows as $row) {
            if (array_any($row, static fn(TextFragment $fragment): bool => $fragment->left < $edge - self::SAME_EDGE_TOLERANCE_IN_PIXELS && $fragment->right > $edge)) {
                [$leftRows, $rightRows, $leftmost, $rightmost] = [0, 0, $edge, $edge];
                continue;
            }

            $left = array_filter($row, static fn(TextFragment $fragment): bool => $fragment->left < $edge - self::SAME_EDGE_TOLERANCE_IN_PIXELS);
            $right = array_filter($row, static fn(TextFragment $fragment): bool => abs($fragment->left - $edge) <= self::SAME_EDGE_TOLERANCE_IN_PIXELS);
            $right = self::isRunningText($row, static fn(TextFragment $fragment): bool => $fragment->left >= $edge - self::SAME_EDGE_TOLERANCE_IN_PIXELS) ? $right : [];
            $left = self::isRunningText($row, static fn(TextFragment $fragment): bool => $fragment->left < $edge - self::SAME_EDGE_TOLERANCE_IN_PIXELS) ? $left : [];
            $leftRows += $left === [] ? 0 : 1;
            $rightRows += $right === [] ? 0 : 1;
            $leftmost = min([$leftmost, ...array_map(static fn(TextFragment $fragment): float => $fragment->left, $left)]);
            $rightmost = max([$rightmost, ...array_map(static fn(TextFragment $fragment): float => $fragment->right, $right)]);

            if ($leftRows >= self::MIN_ROWS_ON_EACH_SIDE && $rightRows >= self::MIN_ROWS_ON_EACH_SIDE
                && $edge - $leftmost >= TextCellMeasures::MIN_DISTANCE_BETWEEN_COLUMNS_IN_PIXELS
                && $rightmost - $edge >= TextCellMeasures::MIN_DISTANCE_BETWEEN_COLUMNS_IN_PIXELS) {
                return true;
            }
        }

        return false;
    }

    /**
     * Whether the fragments of one side are words, as in a sentence, and not a number or a single label of a table.
     *
     * @param non-empty-list<TextFragment>   $row
     * @param \Closure(TextFragment): bool $isOnTheSide
     */
    private static function isRunningText(array $row, \Closure $isOnTheSide): bool
    {
        $text = implode(' ', array_map(static fn(TextFragment $fragment): string => $fragment->text, array_filter($row, $isOnTheSide)));

        return preg_match(self::TWO_WORDS_PATTERN, $text) === 1;
    }
}
