<?php

declare(strict_types=1);

namespace PdfReader\Corpus;

/**
 * The lines that differ between two lists of lines, as `- old` and `+ new`, in order. Equal lines at the start and at
 * the end are skipped before the longest common subsequence of the rest is searched, so a document with a few changes
 * needs a small table.
 *
 * @internal Part of the corpus tool, not part of the public API (use CorpusCommand, PdfSource and its loaders).
 */
final class LineDiff
{
    /**
     * @param list<string> $before
     * @param list<string> $after
     *
     * @return list<string>
     */
    public static function changes(array $before, array $after): array
    {
        $start = 0;
        $endBefore = count($before);
        $endAfter = count($after);

        while ($start < $endBefore && $start < $endAfter && $before[$start] === $after[$start]) {
            ++$start;
        }

        while ($endBefore > $start && $endAfter > $start && $before[$endBefore - 1] === $after[$endAfter - 1]) {
            --$endBefore;
            --$endAfter;
        }

        $old = array_slice($before, $start, $endBefore - $start);
        $new = array_slice($after, $start, $endAfter - $start);
        $rows = count($old);
        $columns = count($new);

        $table = array_fill(0, $rows + 1, array_fill(0, $columns + 1, 0));
        for ($row = $rows - 1; $row >= 0; --$row) {
            for ($column = $columns - 1; $column >= 0; --$column) {
                $table[$row][$column] = $old[$row] === $new[$column]
                    ? $table[$row + 1][$column + 1] + 1
                    : max($table[$row + 1][$column], $table[$row][$column + 1]);
            }
        }

        $changes = [];
        $row = 0;
        $column = 0;

        while ($row < $rows && $column < $columns) {
            if ($old[$row] === $new[$column]) {
                ++$row;
                ++$column;
            } elseif ($table[$row + 1][$column] >= $table[$row][$column + 1]) {
                $changes[] = '- ' . $old[$row++];
            } else {
                $changes[] = '+ ' . $new[$column++];
            }
        }

        while ($row < $rows) {
            $changes[] = '- ' . $old[$row++];
        }

        while ($column < $columns) {
            $changes[] = '+ ' . $new[$column++];
        }

        return $changes;
    }
}
