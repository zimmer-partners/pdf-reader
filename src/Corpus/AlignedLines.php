<?php

declare(strict_types=1);

namespace PdfReader\Corpus;

/**
 * The rows of a printed table as text: a line per row, the columns padded to their widest cell (the last one is left as
 * it is) and set two spaces apart.
 *
 * @internal Part of the corpus tool, not part of the public API (use CorpusCommand, PdfSource and its loaders).
 */
final class AlignedLines
{
    private const string COLUMN_SEPARATOR = '  ';

    /**
     * @param non-empty-list<list<string>> $rows
     */
    public static function of(array $rows): string
    {
        $last = count($rows[0]) - 1;
        $widths = [];

        foreach (array_keys($rows[0]) as $column) {
            $widths[$column] = max(array_map(static fn(array $row): int => strlen($row[$column]), $rows));
        }

        $text = '';

        foreach ($rows as $row) {
            $cells = [];

            foreach ($row as $column => $cell) {
                $cells[] = $column === $last ? $cell : str_pad($cell, $widths[$column]);
            }

            $text .= implode(self::COLUMN_SEPARATOR, $cells) . "\n";
        }

        return $text;
    }
}
