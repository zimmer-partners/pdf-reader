<?php

declare(strict_types=1);

namespace PdfReader\Corpus;

/**
 * Reads the `<id>.tables.json` file of a snapshot (see TableJsonFormatter) as grids: per table a list of rows, per row the
 * texts of its cells.
 *
 * @internal Part of the corpus tool, not part of the public API (use CorpusCommand, PdfSource and its loaders).
 */
final class TableGridFile
{
    /**
     * @return list<list<list<string>>> the tables of the file; none when the file does not exist
     * @throws \InvalidArgumentException when the file is no table list
     */
    public static function read(string $path): array
    {
        $content = is_file($path) ? file_get_contents($path) : false;

        if ($content === false) {
            return [];
        }

        $tables = json_decode($content, true);

        if (!is_array($tables) || !array_is_list($tables)) {
            throw new \InvalidArgumentException(sprintf('%s is no table list', $path));
        }

        return array_map(static fn(mixed $table): array => self::grid($table, $path), $tables);
    }

    /**
     * @return list<list<string>>
     */
    private static function grid(mixed $table, string $path): array
    {
        if (!is_array($table) || !isset($table['rows']) || !is_array($table['rows'])) {
            throw new \InvalidArgumentException(sprintf('%s is no table list', $path));
        }

        $grid = [];

        foreach ($table['rows'] as $row) {
            if (!is_array($row) || !isset($row['cells']) || !is_array($row['cells'])) {
                throw new \InvalidArgumentException(sprintf('%s is no table list', $path));
            }

            $grid[] = array_values(array_map(static fn(mixed $cell): string => is_string($cell) ? $cell : throw new \InvalidArgumentException(sprintf('%s is no table list', $path)), $row['cells']));
        }

        return $grid;
    }
}
