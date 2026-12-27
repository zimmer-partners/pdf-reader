<?php

declare(strict_types=1);

namespace PdfReader\Corpus;

/**
 * Reads the `<id>.txt` files of a snapshot and scores the reference pages of figures against the hint lines that
 * BlockLineFormatter writes: the numbers of all figure hints of a page are added up, and so are those of its graphic
 * hints. A page whose document has no snapshot file, or one that says the document could not be structured, is not
 * measured, never wrong.
 *
 * @internal Part of the corpus tool, not part of the public API (use CorpusCommand, PdfSource and its loaders).
 */
final class SnapshotFigureScorer
{
    private const string SNAPSHOT_SUFFIX = '.txt';
    private const string FAILURE_PREFIX = 'FAILED:';
    private const string HINT_PATTERN = '/^\[(?:Q )?(FIGURE|GRAPHIC)-HINT p(\d+) n(\d+)\]/m';
    private const string FIGURE = 'FIGURE';
    private const string GRAPHIC = 'GRAPHIC';

    /**
     * @param list<FigureReference> $references
     *
     * @return list<FigureScore> one score per reference page, in the order of the references
     */
    public function scores(string $snapshotDirectory, array $references): array
    {
        $documents = [];
        $scores = [];

        foreach ($references as $reference) {
            if (!array_key_exists($reference->documentId, $documents)) {
                $documents[$reference->documentId] = $this->readHints($snapshotDirectory . '/' . $reference->documentId . self::SNAPSHOT_SUFFIX);
            }

            $hints = $documents[$reference->documentId];
            $scores[] = $hints === null
                ? FigureScore::notMeasured($reference)
                : FigureScore::measured($reference, $hints[self::FIGURE][$reference->pdfPage] ?? 0, $hints[self::GRAPHIC][$reference->pdfPage] ?? 0);
        }

        return $scores;
    }

    /**
     * @return array<string, array<int, int>>|null kind of hint => PDF page => count; null without a snapshot file or for a failed document
     */
    private function readHints(string $file): ?array
    {
        $content = is_file($file) ? file_get_contents($file) : false;

        if ($content === false || str_starts_with($content, self::FAILURE_PREFIX)) {
            return null;
        }

        preg_match_all(self::HINT_PATTERN, $content, $matches, PREG_SET_ORDER);
        $hints = [];

        foreach ($matches as [, $kind, $page, $count]) {
            $hints[$kind][(int) $page] = ($hints[$kind][(int) $page] ?? 0) + (int) $count;
        }

        return $hints;
    }
}
