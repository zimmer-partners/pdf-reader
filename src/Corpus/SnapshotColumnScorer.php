<?php

declare(strict_types=1);

namespace PdfReader\Corpus;

/**
 * Reads the `<id>.columns.json` files of a snapshot and scores the reference pages against them.
 *
 * @internal Part of the corpus tool, not part of the public API (use CorpusCommand, PdfSource and its loaders).
 */
final class SnapshotColumnScorer
{
    private const string COLUMNS_SUFFIX = '.columns.json';

    /**
     * @param list<ColumnReference> $references
     *
     * @return list<ColumnScore> one score per reference page, in the order of the references
     * @throws \InvalidArgumentException when the snapshot has no column files, lacks the file of a referenced document
     *                                   or a column file is malformed
     */
    public function scores(string $snapshotDirectory, array $references): array
    {
        if ((glob($snapshotDirectory . '/*' . self::COLUMNS_SUFFIX) ?: []) === []) {
            throw new \InvalidArgumentException(sprintf('snapshot %s has no column files; make it with a worker that writes them', basename($snapshotDirectory)));
        }

        $measure = new ColumnMeasure();
        $documents = [];
        $scores = [];

        foreach ($references as $reference) {
            $documents[$reference->documentId] ??= $this->readPages($snapshotDirectory . '/' . $reference->documentId . self::COLUMNS_SUFFIX);
            $scores[] = $measure->score($reference, $documents[$reference->documentId][$reference->pdfPage] ?? null);
        }

        return $scores;
    }

    /**
     * The number of unclear regions of every document of the snapshot (all pages, not only the reference pages), so a
     * shift from table to unclear shows in the report.
     *
     * @return array<string, int> document id => number of unclear regions, sorted by id, documents without one included
     * @throws \InvalidArgumentException when a column file is malformed
     */
    public function countUnclearRegions(string $snapshotDirectory): array
    {
        $counts = [];

        foreach (glob($snapshotDirectory . '/*' . self::COLUMNS_SUFFIX) ?: [] as $path) {
            $unclear = 0;

            foreach ($this->readPages($path) as $page) {
                $unclear += count(array_filter($page['regions'], static fn(array $region): bool => $region['kind'] === 'unclear'));
            }

            $counts[basename($path, self::COLUMNS_SUFFIX)] = $unclear;
        }

        ksort($counts);

        return $counts;
    }

    /**
     * @return array<int, array{splitterColumns: int, regions: list<array{kind: string, half: string|null, columns: list<mixed>}>}> the pages by number
     */
    private function readPages(string $path): array
    {
        $content = is_file($path) ? file_get_contents($path) : false;

        if ($content === false) {
            throw new \InvalidArgumentException(sprintf('%s is missing in the snapshot', basename($path)));
        }

        $data = json_decode($content, true);
        $pages = [];

        if (!is_array($data) || !isset($data['pages']) || !is_array($data['pages'])) {
            throw new \InvalidArgumentException(sprintf('%s is no column file', $path));
        }

        foreach ($data['pages'] as $page) {
            if (!is_array($page) || !is_int($page['page'] ?? null) || !is_int($page['splitterColumns'] ?? null) || !is_array($page['regions'] ?? null)) {
                throw new \InvalidArgumentException(sprintf('%s is no column file', $path));
            }

            $pages[$page['page']] = [
                'splitterColumns' => $page['splitterColumns'],
                'regions' => array_values(array_map(fn(mixed $region): array => $this->region($region, $path), $page['regions'])),
            ];
        }

        return $pages;
    }

    /**
     * @return array{kind: string, half: string|null, columns: list<mixed>}
     */
    private function region(mixed $region, string $path): array
    {
        if (!is_array($region) || !is_string($region['kind'] ?? null) || !is_array($region['columns'] ?? null)
            || !(($region['half'] ?? null) === null || is_string($region['half']))) {
            throw new \InvalidArgumentException(sprintf('%s is no column file', $path));
        }

        return ['kind' => $region['kind'], 'half' => $region['half'] ?? null, 'columns' => array_values($region['columns'])];
    }
}
