<?php

declare(strict_types=1);

namespace PdfReader\Corpus;

/**
 * Reads the `<id>.pages.json` files of a snapshot and scores the reference pages against them.
 *
 * @internal Part of the corpus tool, not part of the public API (use CorpusCommand, PdfSource and its loaders).
 */
final class SnapshotPageScorer
{
    private const string PAGES_SUFFIX = '.pages.json';

    /**
     * @param list<PageReference> $references
     *
     * @return list<PageScore> one score per reference page, in the order of the references
     * @throws \InvalidArgumentException when the snapshot has no page files (its git state has no page number analysis or no text frames),
     *                                   lacks the file of a referenced document or a page file is malformed
     */
    public function scores(string $snapshotDirectory, array $references): array
    {
        if ((glob($snapshotDirectory . '/*' . self::PAGES_SUFFIX) ?: []) === []) {
            throw new \InvalidArgumentException(sprintf('snapshot %s has no page files; its git state has no page number analysis or no text frames', basename($snapshotDirectory)));
        }

        $measure = new PageMeasure();
        $documents = [];
        $scores = [];

        foreach ($references as $reference) {
            $documents[$reference->documentId] ??= $this->readPages($snapshotDirectory . '/' . $reference->documentId . self::PAGES_SUFFIX);
            $scores[] = $measure->score($reference, $documents[$reference->documentId][$reference->pdfPage] ?? null);
        }

        return $scores;
    }

    /**
     * The number of header and footer lines that stay in the text of every document of the snapshot (all pages, not
     * only the reference pages).
     *
     * @return array<string, int> document id => number of lines left, sorted by id, documents without one included
     * @throws \InvalidArgumentException when a page file is malformed
     */
    public function countLinesLeft(string $snapshotDirectory): array
    {
        $counts = [];

        foreach (glob($snapshotDirectory . '/*' . self::PAGES_SUFFIX) ?: [] as $path) {
            $left = 0;

            foreach ($this->readPages($path) as $page) {
                $left += count($page['linesLeft']);
            }

            $counts[basename($path, self::PAGES_SUFFIX)] = $left;
        }

        ksort($counts);

        return $counts;
    }

    /**
     * @return array<int, array{numbers: list<int>, sides?: list<int>, linesLeft: list<array{zone: string, text: string}>}> the pages by number
     */
    private function readPages(string $path): array
    {
        $content = is_file($path) ? file_get_contents($path) : false;

        if ($content === false) {
            throw new \InvalidArgumentException(sprintf('%s is missing in the snapshot', basename($path)));
        }

        $data = json_decode($content, true);

        if (!is_array($data) || !is_array($data['pages'] ?? null)) {
            throw new \InvalidArgumentException(sprintf('%s is no page file', $path));
        }

        $pages = [];

        foreach ($data['pages'] as $page) {
            if (!is_array($page) || !is_int($page['page'] ?? null) || !is_array($page['numbers'] ?? null) || !is_array($page['linesLeft'] ?? null)) {
                throw new \InvalidArgumentException(sprintf('%s is no page file', $path));
            }

            $pages[$page['page']] = [
                'numbers' => array_values(array_filter($page['numbers'], is_int(...))),
                ...(is_array($page['sides'] ?? null) ? ['sides' => array_values(array_filter($page['sides'], is_int(...)))] : []),
                'linesLeft' => array_values(array_map(fn(mixed $line): array => $this->line($line, $path), $page['linesLeft'])),
            ];
        }

        return $pages;
    }

    /**
     * @return array{zone: string, text: string}
     */
    private function line(mixed $line, string $path): array
    {
        if (!is_array($line) || !is_string($line['zone'] ?? null) || !is_string($line['text'] ?? null)) {
            throw new \InvalidArgumentException(sprintf('%s is no page file', $path));
        }

        return ['zone' => $line['zone'], 'text' => $line['text']];
    }
}
