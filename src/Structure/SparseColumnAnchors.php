<?php

declare(strict_types=1);

namespace PdfReader\Structure;

use PdfReader\Layout\LayoutRun;

/**
 * The columns that only one row of a table occupies: an anchor needs two rows, so a single number in its own column
 * ("36" below "Kt.") would leave the whole table unread. One cell is a column when a header label stands over it and
 * over nothing else of the rows below the header but the marks of a missing value in the same position. Its row must
 * hold an amount besides it (else it is a label row such as "Einheit | Ist | Ist"), and it must not stand where the
 * footnote references of the table stand in the margin (a lone reference belongs to them).
 *
 * @internal Helper of the structure stages, not part of the public API.
 */
final readonly class SparseColumnAnchors
{
    /** Characters; a single longer text is a sentence beside the table, not the cell of a column. */
    private const int MAX_LENGTH_OF_A_SINGLE_CELL = 25;
    /** A label covers a cell when they overlap by at least half of the narrower of the two. */
    private const float COVER_SHARE = 0.5;
    /** A dash, "n.a.", "n.v.", "k.A." or "x": no value in this column. */
    private const string MISSING_VALUE_MARK_PATTERN = '/^(?:[-\x{2013}\x{2014}]|n\.\s?[av]\.|k\.\s?A\.|[xX])$/Du';

    public function __construct(private AmountText $amountText) {}

    /**
     * @param list<TableLine>    $headerLines         the rows that are placed by their labels
     * @param list<TableLine>    $tabularRows         all rows of two or more cells, header rows included
     * @param list<ColumnAnchor> $anchors             the columns that two or more rows occupy
     * @param bool               $firstSegmentIsLabel whether the first cell of a row belongs to the label column
     *
     * @return list<ColumnAnchor> the additional columns of single cells
     */
    public function of(array $headerLines, array $tabularRows, array $anchors, bool $firstSegmentIsLabel): array
    {
        $labels = $this->labelsOf($headerLines);
        $bodyRows = array_filter($tabularRows, static fn(TableLine $line): bool => !in_array($line, $headerLines, true));
        $referenceExtents = array_filter(array_map(static fn(TableLine $line): ?array => $line->marginReferenceExtent(), $tabularRows));
        $bodyCells = array_merge([], ...array_map(static fn(TableLine $line): array => $line->segments, array_values($bodyRows)));
        $added = [];

        foreach ($bodyRows as $row) {
            foreach ($row->segments as $index => $cell) {
                if (($firstSegmentIsLabel && $index === 0) || $this->isAtAnAnchor($anchors, $cell)
                    || mb_strlen($cell->text) > self::MAX_LENGTH_OF_A_SINGLE_CELL
                    || !$this->isRowOfValues($row) || $this->isOverAReference($cell, $referenceExtents)
                    || !array_any($labels, fn(LayoutRun $label): bool => $this->standsOverOnly($label, $cell, $bodyCells))) {
                    continue;
                }

                $isAmount = $this->amountText->isAmount($cell->text);
                $added[] = new ColumnAnchor($isAmount ? $cell->right : $cell->left, $isAmount);
            }
        }

        return $added;
    }

    /**
     * pdftohtml joins labels that stand close into one segment, so the runs are the labels.
     *
     * @param list<TableLine> $headerLines
     *
     * @return list<LayoutRun>
     */
    private function labelsOf(array $headerLines): array
    {
        $labels = [];

        foreach ($headerLines as $line) {
            foreach ($line->segments as $segment) {
                array_push($labels, ...$line->runsOf($segment));
            }
        }

        return $labels;
    }

    /**
     * @param list<ColumnAnchor> $anchors
     */
    private function isAtAnAnchor(array $anchors, LayoutRun $cell): bool
    {
        return array_any($anchors, static fn(ColumnAnchor $anchor): bool => $anchor->distanceTo($cell) <= TableBuilder::ANCHOR_TOLERANCE);
    }

    /**
     * A row without any amount is a row of labels ("Einheit | Ist | Ist"); a note number alone in its row is one.
     */
    private function isRowOfValues(TableLine $row): bool
    {
        return array_any($row->segments, fn(LayoutRun $cell): bool => $this->amountText->isAmount($cell->text));
    }

    /**
     * @param array<array{float, float}> $referenceExtents the edges of the references of each row that has any
     */
    private function isOverAReference(LayoutRun $cell, array $referenceExtents): bool
    {
        return array_any($referenceExtents, static fn(array $extent): bool => min($cell->right, $extent[1]) > max($cell->left, $extent[0]));
    }

    /**
     * @param list<LayoutRun> $bodyCells
     */
    private function standsOverOnly(LayoutRun $label, LayoutRun $cell, array $bodyCells): bool
    {
        return $this->covers($label, $cell) && array_all($bodyCells, fn(LayoutRun $other): bool => $other === $cell
            || !$this->covers($label, $other)
            || (preg_match(self::MISSING_VALUE_MARK_PATTERN, $other->text) === 1 && min($other->right, $cell->right) > max($other->left, $cell->left)));
    }

    private function covers(LayoutRun $label, LayoutRun $cell): bool
    {
        return min($label->right, $cell->right) - max($label->left, $cell->left) >= self::COVER_SHARE * min($label->right - $label->left, $cell->right - $cell->left);
    }
}
