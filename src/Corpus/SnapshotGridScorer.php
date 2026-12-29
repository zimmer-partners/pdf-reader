<?php

declare(strict_types=1);

namespace PdfReader\Corpus;

/**
 * Reads the `<id>.grids.json` files of a snapshot (GridMeasure) and scores the reference grids against them: the grid of
 * a reference is the first one of its page whose box differs from that of the reference by no more than the tolerance on
 * every side. A reference whose document has no readable grid file is not measured, never wrong.
 *
 * @phpstan-import-type TableOfToday from GridScore
 *
 * @phpstan-type MeasuredGrid array{page: int, box: array{float, float, float, float}, tableOfToday: TableOfToday|null}
 *
 * @internal Part of the corpus tool, not part of the public API (use CorpusCommand, PdfSource and its loaders).
 */
final class SnapshotGridScorer
{
    private const string GRIDS_SUFFIX = '.grids.json';
    private const float TOLERANCE_IN_POINTS = 3.0;

    /**
     * @param list<GridReference> $references
     *
     * @return list<GridScore> one score per reference grid, in the order of the references
     */
    public function scores(string $snapshotDirectory, array $references): array
    {
        $documents = [];
        $scores = [];

        foreach ($references as $reference) {
            if (!array_key_exists($reference->documentId, $documents)) {
                $documents[$reference->documentId] = $this->readGrids($snapshotDirectory . '/' . $reference->documentId . self::GRIDS_SUFFIX);
            }

            $scores[] = $this->score($reference, $documents[$reference->documentId]);
        }

        return $scores;
    }

    /**
     * @param list<MeasuredGrid>|null $grids of the document, null when they were not measured
     */
    private function score(GridReference $reference, ?array $grids): GridScore
    {
        if ($grids === null) {
            return GridScore::notMeasured($reference);
        }

        $grid = array_find($grids, fn(array $grid): bool => $grid['page'] === $reference->pdfPage && $this->isSameBox($reference->boxInPoints, $grid['box']));

        return $grid === null ? GridScore::notFound($reference) : GridScore::found($reference, $grid['tableOfToday']);
    }

    /**
     * @param array{float, float, float, float} $referenceBox
     * @param array{float, float, float, float} $measuredBox
     */
    private function isSameBox(array $referenceBox, array $measuredBox): bool
    {
        return array_all($referenceBox, static fn(float $side, int $index): bool => abs($side - $measuredBox[$index]) <= self::TOLERANCE_IN_POINTS);
    }

    /**
     * @return list<MeasuredGrid>|null null without a readable grid file
     */
    private function readGrids(string $file): ?array
    {
        $content = is_file($file) ? file_get_contents($file) : false;
        $grids = $content === false ? null : json_decode($content, true);

        return is_array($grids) && array_is_list($grids) ? $grids : null;
    }
}
