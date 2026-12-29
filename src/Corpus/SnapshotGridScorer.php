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
 * @phpstan-import-type WouldBe from TouchedGrid
 *
 * @phpstan-type MeasuredGrid array{page: int, box: array{float, float, float, float}, tableOfToday: TableOfToday|null, refusal?: string|null, table?: TableOfTheGrid, isHalfATable?: bool, tableCount?: int, hasTextInTheTableOfThePageBefore?: bool, wouldBe?: WouldBe, wouldBeRefusal?: string, isNotComparable?: bool}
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
     * @param list<GridReference> $references
     *
     * @return list<TouchedGrid> the grids of the snapshot that the worker compared with today (GridMeasure), by document in
     *                           the order of the files, each with the reference at its box
     */
    public function collectTouchedGrids(string $snapshotDirectory, array $references): array
    {
        $touchedGrids = [];

        foreach (glob($snapshotDirectory . '/*' . self::GRIDS_SUFFIX) ?: [] as $file) {
            $documentId = basename($file, self::GRIDS_SUFFIX);
            $grids = $this->readGrids($file) ?? [];
            $referencesByPosition = $this->matchReferences(array_filter($references, static fn(GridReference $reference): bool => $reference->documentId === $documentId), $grids);

            foreach ($grids as $position => $grid) {
                if (isset($grid['isHalfATable'], $grid['tableCount'])) {
                    $touchedGrids[] = new TouchedGrid(
                        $documentId,
                        $grid['page'],
                        $grid['box'],
                        $referencesByPosition[$position] ?? null,
                        $grid['tableOfToday'],
                        $grid['tableCount'],
                        $grid['isHalfATable'],
                        $grid['hasTextInTheTableOfThePageBefore'] ?? false,
                        $grid['wouldBe'] ?? null,
                        $grid['wouldBeRefusal'] ?? null,
                    );
                }
            }
        }

        return $touchedGrids;
    }

    /**
     * @return list<string> the documents with a grid that a table of today touches and that the worker did not compare
     */
    public function listDocumentsWithoutTheComparison(string $snapshotDirectory): array
    {
        $files = array_filter(
            glob($snapshotDirectory . '/*' . self::GRIDS_SUFFIX) ?: [],
            fn(string $file): bool => array_any($this->readGrids($file) ?? [], static fn(array $grid): bool => $grid['tableOfToday'] !== null && !isset($grid['isHalfATable'], $grid['tableCount'])),
        );

        return array_map(static fn(string $file): string => basename($file, self::GRIDS_SUFFIX), array_values($files));
    }

    /**
     * @param array<int, GridReference> $references of one document
     * @param list<MeasuredGrid>        $grids      of that document
     *
     * @return array<int, GridReference> by the position of the grid at its box
     */
    private function matchReferences(array $references, array $grids): array
    {
        $referencesByPosition = [];

        foreach ($references as $reference) {
            $position = $this->findNearestGrid($reference, array_diff_key($grids, $referencesByPosition));

            if ($position !== null) {
                $referencesByPosition[$position] = $reference;
            }
        }

        return $referencesByPosition;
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
