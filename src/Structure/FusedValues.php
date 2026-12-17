<?php

declare(strict_types=1);

namespace PdfReader\Structure;

use PdfReader\Layout\FusedCells;
use PdfReader\Layout\LayoutRun;

/**
 * pdftohtml writes values of neighbouring columns as one text also when only one space stands between them
 * ("-0.374 -100%"). One space is a thousands separator, too ("20 300"), so such a text is split only where the columns
 * of the other rows are known: the right edges of the segments of one value, each seen in at least two rows. A text is
 * split when as many known edges lie inside it as it has parts and the last one is its right edge. A short last number
 * that stands behind the columns of the other parts, below a header label, is a reference of its row.
 *
 * @internal Helper of the structure stages, not part of the public API.
 */
final readonly class FusedValues
{
    private const int MIN_ROWS_PER_COLUMN = 2;
    /**
     * The end of a text of several values is less exact than the edges of single cells (bs-budget page 88: the text
     * ends at 808, its last column at 803).
     */
    private const float MAX_DISTANCE_OF_THE_LAST_COLUMN_PIXELS = 5.0;
    /**
     * How far the column of a part may lie from where the widths of the characters put its end. The splits of the two
     * corpora lie within 8 pixels.
     */
    private const float MAX_DISTANCE_OF_AN_INNER_COLUMN_PIXELS = 10.0;
    private const string TRAILING_REFERENCE_PATTERN = '/^\d{1,3}$/';

    public function __construct(private AmountText $amountText) {}

    /**
     * @param non-empty-list<TableLine> $lines       row lines and continuation lines in reading order
     * @param list<TableLine> $headerLines the lines of the header, whose labels stand over references
     *
     * @return non-empty-list<TableLine> the lines with a segment for each value of a fused text
     */
    public function splitFusedValues(array $lines, array $headerLines): array
    {
        $columns = $this->knownRightEdges($lines);

        return array_map(function (TableLine $line) use ($columns, $headerLines): TableLine {
            if ($line->isContinuation) {
                return $line;
            }

            $segments = array_merge(...array_map(fn(LayoutRun $segment): array => $this->splitSegment($segment, $columns, $headerLines), $line->segments));

            return count($segments) === count($line->segments) ? $line : $line->withSegments($segments);
        }, $lines);
    }

    /**
     * @param list<TableLine> $lines
     *
     * @return list<float> the right edges of single values that at least two rows share, from left to right
     */
    private function knownRightEdges(array $lines): array
    {
        $edges = [];

        foreach ($lines as $row => $line) {
            foreach ($line->isContinuation ? [] : $line->segments as $segment) {
                if ($this->isValuePart($segment->text)) {
                    $edges[] = [$segment->right, $row];
                }
            }
        }

        usort($edges, static fn(array $first, array $second): int => $first[0] <=> $second[0]);
        $clusters = [];

        foreach ($edges as [$right, $row]) {
            $last = array_key_last($clusters);

            if ($last !== null && $right - $clusters[$last]['rights'][0] <= TableBuilder::ANCHOR_TOLERANCE) {
                $clusters[$last]['rights'][] = $right;
                $clusters[$last]['rows'][$row] = true;
            } else {
                $clusters[] = ['rights' => [$right], 'rows' => [$row => true]];
            }
        }

        $shared = array_filter($clusters, static fn(array $cluster): bool => count($cluster['rows']) >= self::MIN_ROWS_PER_COLUMN);

        return array_values(array_map(static fn(array $cluster): float => array_sum($cluster['rights']) / count($cluster['rights']), $shared));
    }

    /**
     * @param list<float>     $columns
     * @param list<TableLine> $headerLines
     *
     * @return non-empty-list<LayoutRun> the segment itself when it cannot be split
     */
    private function splitSegment(LayoutRun $segment, array $columns, array $headerLines): array
    {
        $parts = explode(' ', $segment->text);

        if (count($parts) < 2 || array_any($parts, fn(string $part): bool => !$this->isValuePart($part))) {
            return [$segment];
        }

        $inside = array_values(array_filter($columns, static fn(float $column): bool => $column > $segment->left
            && $column <= $segment->right + TableBuilder::ANCHOR_TOLERANCE));

        if ($inside === []) {
            return [$segment];
        }

        $lastColumn = $inside[array_key_last($inside)];

        $isOneColumnPerPart = count($inside) === count($parts) && abs($segment->right - $lastColumn) <= self::MAX_DISTANCE_OF_THE_LAST_COLUMN_PIXELS;
        $isReferenceBehindTheColumns = count($inside) === count($parts) - 1
            && $this->isReferenceBehind($lastColumn, $segment, $parts[array_key_last($parts)], $headerLines);
        $rights = $isReferenceBehindTheColumns ? [...$inside, $segment->right] : $inside;

        return ($isOneColumnPerPart || $isReferenceBehindTheColumns) && $this->areColumnsWhereThePartsEnd($segment, $parts, $rights)
            ? $this->runsOfParts($segment, $parts, $rights)
            : [$segment];
    }

    /**
     * A known column of another row can lie inside one number ("20 300"): every column but the last must be near the
     * end of its part.
     *
     * @param non-empty-list<string> $parts
     * @param non-empty-list<float>  $rights the right edge of each part
     */
    private function areColumnsWhereThePartsEnd(LayoutRun $segment, array $parts, array $rights): bool
    {
        $unit = $this->widthOfADigit($segment);

        return array_all(array_slice($rights, 0, -1), static fn(float $right, int $index): bool => abs(
            $segment->left + $unit * FusedCells::widthInDigits(implode(' ', array_slice($parts, 0, $index + 1))) - $right,
        ) <= self::MAX_DISTANCE_OF_AN_INNER_COLUMN_PIXELS);
    }

    private function widthOfADigit(LayoutRun $segment): float
    {
        return ($segment->right - $segment->left) / FusedCells::widthInDigits($segment->text);
    }

    /**
     * @param list<TableLine> $headerLines
     */
    private function isReferenceBehind(float $column, LayoutRun $segment, string $lastPart, array $headerLines): bool
    {
        if (preg_match(self::TRAILING_REFERENCE_PATTERN, $lastPart) !== 1 || $segment->right - $column <= TableBuilder::ANCHOR_TOLERANCE) {
            return false;
        }

        // pdftohtml joins labels that stand close into one segment, so the runs are the labels.
        foreach ($headerLines as $line) {
            foreach ($line->segments as $label) {
                if (array_any($line->runsOf($label), static function (LayoutRun $run) use ($column, $segment): bool {
                    $centre = ($run->left + $run->right) / 2;

                    return $centre > $column && $centre <= $segment->right + TableBuilder::ANCHOR_TOLERANCE;
                })) {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * The XML gives no positions inside a text, so the left edge of each part but the first is estimated from the
     * widths of the characters.
     *
     * @param non-empty-list<string> $parts
     * @param non-empty-list<float>  $rights the right edge of each part
     *
     * @return non-empty-list<LayoutRun>
     */
    private function runsOfParts(LayoutRun $segment, array $parts, array $rights): array
    {
        $unit = $this->widthOfADigit($segment);

        return array_map(static function (int $index, string $part) use ($segment, $rights, $unit): LayoutRun {
            $left = $index === 0 ? $segment->left : max($rights[$index - 1], $rights[$index] - $unit * FusedCells::widthInDigits($part));

            return new LayoutRun($part, $left, $rights[$index], $segment->bold, $segment->italic);
        }, array_keys($parts), $parts);
    }

    private function isValuePart(string $text): bool
    {
        return $this->amountText->isAmount($text) || MissingValueMark::matches($text) || MissingValueMark::isBoundOfAPercentage($text);
    }
}
