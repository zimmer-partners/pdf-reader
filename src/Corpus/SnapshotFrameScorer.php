<?php

declare(strict_types=1);

namespace PdfReader\Corpus;

/**
 * Reads the `<id>.frames.json` files of a snapshot and scores the reference pages against them.
 *
 * @internal Part of the corpus tool, not part of the public API (use CorpusCommand, PdfSource and its loaders).
 */
final class SnapshotFrameScorer
{
    private const string FRAMES_SUFFIX = '.frames.json';

    /**
     * @param list<FrameReference> $references
     *
     * @return list<FrameScore> one score per reference page, in the order of the references
     * @throws \InvalidArgumentException when the snapshot has no frame files (its git state has no text frames), lacks the
     *                                   file of a referenced document or a frame file is malformed
     */
    public function scores(string $snapshotDirectory, array $references): array
    {
        if ((glob($snapshotDirectory . '/*' . self::FRAMES_SUFFIX) ?: []) === []) {
            throw new \InvalidArgumentException(sprintf('snapshot %s has no frame files; its git state has no text frames', basename($snapshotDirectory)));
        }

        $measure = new FrameMeasure();
        $documents = [];
        $scores = [];

        foreach ($references as $reference) {
            $documents[$reference->documentId] ??= $this->readPages($snapshotDirectory . '/' . $reference->documentId . self::FRAMES_SUFFIX);
            $scores[] = $measure->score($reference, $documents[$reference->documentId][$reference->pdfPage] ?? null);
        }

        return $scores;
    }

    /**
     * @return array<int, array{frame: array{top: int, bottom: int}|null, header: bool, footer: bool, footnotes: bool}> the pages by number
     */
    private function readPages(string $path): array
    {
        $content = is_file($path) ? file_get_contents($path) : false;

        if ($content === false) {
            throw new \InvalidArgumentException(sprintf('%s is missing in the snapshot', basename($path)));
        }

        $data = json_decode($content, true);

        if (!is_array($data) || !is_array($data['pages'] ?? null)) {
            throw new \InvalidArgumentException(sprintf('%s is no frame file', $path));
        }

        $pages = [];

        foreach ($data['pages'] as $page) {
            $pages[$this->pageNumberOf($page, $path)] = [
                'frame' => $this->frameOf($page, $path),
                'header' => $page['header'],
                'footer' => $page['footer'],
                'footnotes' => $page['footnotes'],
            ];
        }

        return $pages;
    }

    private function pageNumberOf(mixed $page, string $path): int
    {
        if (!is_array($page) || !is_int($page['page'] ?? null) || !is_bool($page['header'] ?? null) || !is_bool($page['footer'] ?? null) || !is_bool($page['footnotes'] ?? null)) {
            throw new \InvalidArgumentException(sprintf('%s is no frame file', $path));
        }

        return $page['page'];
    }

    /**
     * @param array<mixed> $page
     *
     * @return array{top: int, bottom: int}|null
     */
    private function frameOf(array $page, string $path): ?array
    {
        $frame = $page['frame'] ?? null;

        if ($frame === null) {
            return null;
        }

        if (!is_array($frame) || !is_int($frame['top'] ?? null) || !is_int($frame['bottom'] ?? null)) {
            throw new \InvalidArgumentException(sprintf('%s is no frame file', $path));
        }

        return ['top' => $frame['top'], 'bottom' => $frame['bottom']];
    }
}
