<?php

declare(strict_types=1);

namespace PdfReader\Corpus;

/**
 * Reads the `<id>.tables.json` files of a snapshot and scores the reference pages of text cell tables against them.
 *
 * @internal Part of the corpus tool, not part of the public API (use CorpusCommand, PdfSource and its loaders).
 */
final class SnapshotTextCellScorer
{
    private const string TABLES_SUFFIX = '.tables.json';

    /**
     * @param list<TextCellReference> $references
     *
     * @return list<TextCellScore> one score per reference page, in the order of the references
     * @throws \InvalidArgumentException when the snapshot has no table files, lacks the table file of a referenced document
     *                                   or a table file is no table list
     */
    public function scores(string $snapshotDirectory, array $references): array
    {
        if ((glob($snapshotDirectory . '/*' . self::TABLES_SUFFIX) ?: []) === []) {
            throw new \InvalidArgumentException(sprintf('snapshot %s has no table files; make it with a worker that writes them', basename($snapshotDirectory)));
        }

        $measure = new TextCellMeasure();
        $documents = [];
        $scores = [];

        foreach ($references as $reference) {
            $path = $snapshotDirectory . '/' . $reference->documentId . self::TABLES_SUFFIX;

            if (!isset($documents[$reference->documentId]) && !is_file($path)) {
                throw new \InvalidArgumentException(sprintf('%s is missing in the snapshot', basename($path)));
            }

            $documents[$reference->documentId] ??= TableGridFile::read($path);
            $scores[] = $measure->score($reference, $documents[$reference->documentId]);
        }

        return $scores;
    }
}
