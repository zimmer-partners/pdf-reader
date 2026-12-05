<?php

declare(strict_types=1);

namespace PdfReader\Corpus;

/**
 * Reads the snapshots of the corpus store and scores the reference tables against them.
 *
 * @internal Part of the corpus tool, not part of the public API (use CorpusCommand, PdfSource and its loaders).
 */
final class SnapshotTableScorer
{
    private const TABLES_SUFFIX = '.tables.json';
    private const TEXT_SUFFIX = '.txt';

    /**
     * @param list<ReferenceTable> $tables
     *
     * @return list<TableScore> one score per reference table, in the order of the tables
     * @throws \InvalidArgumentException when the snapshot has no table files, lacks the text of a document that has a
     *                                   reference table, or a table file of the snapshot is no table list
     */
    public function scores(string $snapshotDirectory, array $tables): array
    {
        if ((glob($snapshotDirectory . '/*' . self::TABLES_SUFFIX) ?: []) === []) {
            throw new \InvalidArgumentException(sprintf('snapshot %s has no table files; make it with a worker that writes them', basename($snapshotDirectory)));
        }

        $measure = new TableMeasure();
        $documents = [];
        $scores = [];

        foreach ($tables as $reference) {
            if (!isset($documents[$reference->documentId])) {
                if (!is_file($snapshotDirectory . '/' . $reference->documentId . self::TEXT_SUFFIX)) {
                    throw new \InvalidArgumentException(sprintf('document %s of table %s is not in snapshot %s', $reference->documentId, $reference->id, basename($snapshotDirectory)));
                }

                $documents[$reference->documentId] = $this->readDocument($snapshotDirectory, $reference->documentId);
            }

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
        $text = file_get_contents($directory . '/' . $id . self::TEXT_SUFFIX);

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

            $grid[] = array_values(array_map(static fn(mixed $cell): string => is_string($cell) ? $cell : throw new \InvalidArgumentException(sprintf('%s is no table list', $path)), $row['cells']));
        }

        return $grid;
    }
}
