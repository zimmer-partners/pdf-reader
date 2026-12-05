<?php

declare(strict_types=1);

namespace PdfReader\Corpus;

/**
 * Reads the snapshots of the corpus store and scores the reference tables against them.
 *
 * @internal Part of the corpus tool, not part of the public API (use CorpusCommand, PdfSource and its loaders).
 */
final class TableMeasureCommand
{
    private const TABLES_SUFFIX = '.tables.json';
    private const TEXT_SUFFIX = '.txt';

    /**
     * @param list<ReferenceTable> $tables
     *
     * @return list<TableScore> one score per reference table, in the order of the tables
     * @throws \InvalidArgumentException when a table file of the snapshot is no table list
     */
    public function scores(string $snapshotDirectory, array $tables): array
    {
        $measure = new TableMeasure();
        $documents = [];
        $scores = [];

        foreach ($tables as $reference) {
            $documents[$reference->documentId] ??= $this->readDocument($snapshotDirectory, $reference->documentId);
            [$documentTables, $text] = $documents[$reference->documentId];
            $scores[] = $measure->score($reference, $documentTables, $text);
        }

        return $scores;
    }

    /**
     * @return array{list<list<list<string>>>, string} the tables of the document as grids, its text
     */
    private function readDocument(string $directory, string $id): array
    {
        $text = is_file($directory . '/' . $id . self::TEXT_SUFFIX) ? file_get_contents($directory . '/' . $id . self::TEXT_SUFFIX) : false;

        return [$this->readTables($directory . '/' . $id . self::TABLES_SUFFIX), $text === false ? '' : $text];
    }

    /**
     * @return list<list<list<string>>>
     */
    private function readTables(string $path): array
    {
        $content = is_file($path) ? file_get_contents($path) : false;

        if ($content === false) {
            return [];
        }

        $tables = json_decode($content, true);

        if (!is_array($tables) || !array_is_list($tables)) {
            throw new \InvalidArgumentException(sprintf('%s is no table list', $path));
        }

        return array_map(fn(mixed $table): array => $this->grid($table, $path), $tables);
    }

    /**
     * @return list<list<string>>
     */
    private function grid(mixed $table, string $path): array
    {
        if (!is_array($table) || !isset($table['rows']) || !is_array($table['rows'])) {
            throw new \InvalidArgumentException(sprintf('%s is no table list', $path));
        }

        $grid = [];

        foreach ($table['rows'] as $row) {
            if (!is_array($row) || !isset($row['cells']) || !is_array($row['cells'])) {
                throw new \InvalidArgumentException(sprintf('%s is no table list', $path));
            }

            $grid[] = array_values(array_map(static fn(mixed $cell): string => is_string($cell) ? $cell : '', $row['cells']));
        }

        return $grid;
    }
}
