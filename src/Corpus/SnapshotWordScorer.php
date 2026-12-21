<?php

declare(strict_types=1);

namespace PdfReader\Corpus;

/**
 * Reads the word measure of every document of a snapshot. The documents are the `<id>.txt` files; a document without a
 * readable `<id>.words.json` is not measured, never zero (pdftotext failed for it, its recording has no text of
 * pdftotext, which `fetch` adds, its words file is damaged, or the snapshot was written by a worker without the measure).
 *
 * @internal Part of the corpus tool, not part of the public API (use CorpusCommand, PdfSource and its loaders).
 */
final class SnapshotWordScorer
{
    private const TEXT_SUFFIX = '.txt';
    private const WORDS_SUFFIX = '.words.json';

    /**
     * @return array{scores: array<string, WordScore>, notMeasured: list<string>} both in the natural order of the ids
     */
    public function scores(string $snapshotDirectory): array
    {
        $ids = [];

        foreach (glob($snapshotDirectory . '/*' . self::TEXT_SUFFIX) ?: [] as $file) {
            $id = basename($file, self::TEXT_SUFFIX);

            if (CorpusStore::isDocumentId($id)) {
                $ids[] = $id;
            }
        }

        usort($ids, strnatcmp(...));
        $scores = [];
        $notMeasured = [];

        foreach ($ids as $id) {
            $json = @file_get_contents($snapshotDirectory . '/' . $id . self::WORDS_SUFFIX);
            $score = $json === false ? null : WordScore::fromJson($id, $json);

            if ($score === null) {
                $notMeasured[] = $id;
            } else {
                $scores[$id] = $score;
            }
        }

        return ['scores' => $scores, 'notMeasured' => $notMeasured];
    }
}
