<?php

declare(strict_types=1);

namespace PdfReader\Layout;

/**
 * Finds the columns of a band of text cells from the whole band: the left edges at which cells start again and again. The
 * ColumnBandFinder finds one gutter by the rows that have text on both sides of it, so a column that is empty in most rows (the old
 * text of a synopsis that has none) is lost, or its neighbour is merged with the column beside it. An edge is a column of the
 * band when it comes back in several rows, and a title in the first row that starts at a further place names a column
 * that has no text of its own on this page.
 *
 * @internal Helper of the column analysis, not part of the public API.
 */
final class TextCellColumns
{
    /** The edges of two columns are at least this far apart: further to the right than this, an edge is no indent of a cell. */
    private const MIN_COLUMN_WIDTH_IN_PIXELS = 60.0;

    private const MIN_ROWS_OF_AN_EDGE = 3;
    private const MIN_SHARE_OF_ROWS_OF_AN_EDGE = 0.1; // tuned on the synopsis pages of the corpus; no proof beyond it

    /** The first row names the columns when it starts at this many recurring edges. */
    private const MIN_RECURRING_EDGES_OF_TITLE_ROW = 2;

    /**
     * @return ColumnCandidate the candidate with the column starts of the whole band, the candidate itself when the band has
     *                         fewer than two recurring edges
     */
    public function refineColumnsOfCandidate(ColumnCandidate $candidate, float $toleranceInPixels): ColumnCandidate
    {
        $edges = $this->findRecurringEdges($candidate, $toleranceInPixels);
        $edges = $this->addEdgesOfTitleRow($edges, $candidate, $toleranceInPixels);

        if (count($edges) < 2) {
            return $candidate;
        }

        sort($edges);

        return new ColumnCandidate($candidate->firstRow, array_slice($edges, 1), $candidate->rows);
    }

    /**
     * @return list<float> the left edges, each in at least a tenth of the rows (and three), no two closer than a column is wide
     */
    private function findRecurringEdges(ColumnCandidate $candidate, float $toleranceInPixels): array
    {
        $minRows = max(self::MIN_ROWS_OF_AN_EDGE, (int) ceil(self::MIN_SHARE_OF_ROWS_OF_AN_EDGE * $candidate->rowCount()));
        $clusters = $this->clusterLeftEdges($candidate, $toleranceInPixels);
        usort($clusters, static fn(array $first, array $second): int => $second['rows'] <=> $first['rows'] ?: $first['left'] <=> $second['left']);
        $edges = [];

        foreach ($clusters as $cluster) {
            if ($cluster['rows'] >= $minRows && $this->isFarFromAll($cluster['left'], $edges)) {
                $edges[] = $cluster['left'];
            }
        }

        return $edges;
    }

    /**
     * @param list<float> $edges
     *
     * @return list<float>
     */
    private function addEdgesOfTitleRow(array $edges, ColumnCandidate $candidate, float $toleranceInPixels): array
    {
        $titleLefts = array_map(static fn(TextFragment $fragment): float => $fragment->left, array_values(array_filter($candidate->rows[0], static fn(TextFragment $fragment): bool => trim($fragment->text) !== '')));
        $recurring = array_filter($titleLefts, fn(float $left): bool => !$this->isFarFromAll($left, $edges, $toleranceInPixels));

        if (count($recurring) < self::MIN_RECURRING_EDGES_OF_TITLE_ROW) {
            return $edges;
        }

        foreach ($titleLefts as $left) {
            if ($this->isFarFromAll($left, $edges)) {
                $edges[] = $left;
            }
        }

        return $edges;
    }

    /**
     * @return list<array{left: float, rows: int}> the places where fragments start, with the number of rows they start in
     */
    private function clusterLeftEdges(ColumnCandidate $candidate, float $toleranceInPixels): array
    {
        $lefts = [];

        foreach ($candidate->rows as $rowIndex => $row) {
            foreach ($row as $fragment) {
                if (trim($fragment->text) !== '') {
                    $lefts[] = [$fragment->left, $rowIndex];
                }
            }
        }

        usort($lefts, static fn(array $first, array $second): int => $first[0] <=> $second[0]);
        $clusters = [];

        foreach ($lefts as [$left, $rowIndex]) {
            $last = array_key_last($clusters);

            if ($last !== null && $left - $clusters[$last]['last'] <= $toleranceInPixels) {
                $clusters[$last]['rows'][$rowIndex] = true;
                $clusters[$last]['last'] = $left;
                $clusters[$last]['left'] = min($clusters[$last]['left'], $left);
            } else {
                $clusters[] = ['left' => $left, 'last' => $left, 'rows' => [$rowIndex => true]];
            }
        }

        return array_map(static fn(array $cluster): array => ['left' => $cluster['left'], 'rows' => count($cluster['rows'])], $clusters);
    }

    /**
     * @param list<float> $edges
     */
    private function isFarFromAll(float $left, array $edges, float $distance = self::MIN_COLUMN_WIDTH_IN_PIXELS): bool
    {
        foreach ($edges as $edge) {
            if (abs($left - $edge) < $distance) {
                return false;
            }
        }

        return true;
    }
}
