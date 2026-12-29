<?php

declare(strict_types=1);

namespace PdfReader\Corpus;

/**
 * Reads the `<id>.grids.json` files of a snapshot (GridMeasure) and scores the reference grids against them: the grid of
 * a reference is the nearest one of its page among those whose box differs from that of the reference by no more than the
 * tolerance on every side; a measured grid answers one reference only, in the order of the references. A reference whose document has no readable grid file is not measured, never wrong.
 *
 * @phpstan-import-type TableOfToday from GridScore
 * @phpstan-import-type TableOfTheGrid from GridScore
 *
 * @phpstan-type MeasuredGrid array{page: int, box: array{float, float, float, float}, tableOfToday: TableOfToday|null, refusal?: string|null, table?: TableOfTheGrid, isNotComparable?: bool}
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

            $grids = $documents[$reference->documentId];

            if ($grids === null) {
                $scores[] = GridScore::notMeasured($reference);
                continue;
            }

            $position = $this->findNearestGrid($reference, $grids);
            $scores[] = $position === null ? GridScore::notFound($reference) : $this->scoreGrid($reference, $grids[$position]);

            if ($position !== null) {
                unset($documents[$reference->documentId][$position]);
            }
        }

        return $scores;
    }

    /**
     * @param array<int, MeasuredGrid> $grids of the document that no reference has taken yet
     *
     * @return int|null the position of the nearest one, null when none is at the box of the reference
     */
    private function findNearestGrid(GridReference $reference, array $grids): ?int
    {
        $distances = [];

        foreach ($grids as $position => $grid) {
            if ($grid['page'] === $reference->pdfPage && $this->isSameBox($reference->boxInPoints, $grid['box'])) {
                $distances[$position] = array_sum(array_map(static fn(float $side, int|float $measured): float => abs($side - $measured), $reference->boxInPoints, $grid['box']));
            }
        }

        // The sort keeps the order of the grids that are equally near.
        asort($distances);

        return array_key_first($distances);
    }

    /**
     * @param MeasuredGrid $grid
     */
    private function scoreGrid(GridReference $reference, array $grid): GridScore
    {
        return ($grid['isNotComparable'] ?? false)
            ? GridScore::notComparable($reference)
            : GridScore::found($reference, $grid['tableOfToday'], $grid['table'] ?? null, $grid['refusal'] ?? null);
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
