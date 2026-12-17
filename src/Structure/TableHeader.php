<?php

declare(strict_types=1);

namespace PdfReader\Structure;

use PdfReader\Layout\EmphasisPart;
use PdfReader\Layout\LayoutRun;

/**
 * The header rows of a table (TableBuilder): which leading rows can be header rows and in which column each of their
 * labels stands.
 *
 * A row can be a header row when none of its segments is a value (a year is a label) and each of them is a label: it
 * holds a letter or a percent sign, or it starts with a year. A row of one segment at the left edge of the table is a
 * group title, not a header row. At most four rows are taken; more leading rows without a value are no header.
 * A header row is placed only when every label of it stands over one column of the body, and it is a header row when
 * all its labels are bold, or at least two of them stand over columns of values and one of them is bold, the row is
 * set in smaller type than the rows below or two of those labels start with a year. The header ends at the first row
 * that is none.
 *
 * @internal Helper of the structure stages, not part of the public API.
 */
final readonly class TableHeader
{
    private const int MAX_ROWS = 4;
    /** Below the bold labels, fewer labels over values may be the text of two cells that say nothing about them. */
    private const int MIN_LABELS_OVER_VALUES = 2;
    private const float SHARE_OF_VALUES_IN_A_COLUMN_OF_VALUES = 0.5;
    /** A header label covers a column when it overlaps at least half of the narrower of label and column. */
    private const float COVER_SHARE = 0.5;
    /** A letter, a percent sign, or a year or range of years at the start. */
    private const string LABEL_PATTERN = '/\p{L}|%|^(?:19|20)\d\d/u';
    private const int TAB_LETTER_PLACE_IN_CHARACTERS = 2;
    private const string TAB_LETTER_PATTERN = '/^\p{Lu}$/u';
    /** "F 2030 B": a label and, after a space, one capital letter. */
    private const string JOINED_TAB_LETTER_PATTERN = '/^(.*\S)\s+(\p{Lu})$/u';
    /** The numbers that point to an explanation beside the table: "1", "1,2", "7, 8". */
    private const string MARGIN_NUMBERS_PATTERN = '/^\d{1,2}(?:,\s?\d{1,2})*$/';
    private const string YEAR_PATTERN = '/^(?:19|20)\d\d/';
    /** What a column of values holds where it has none. */
    private const string NO_VALUE_PATTERN = '/^(?:n\.a\.|X|[-–—])$/u';
    /** A percentage, or "not applicable" where none can be given. */
    private const string PERCENTAGE_PATTERN = '/%$|^n\.a\.$/';

    public function __construct(private AmountText $amountText, private LineJoiner $lineJoiner) {}

    /**
     * An amount that is no year: "2027" alone is a label in a header.
     */
    public function isValue(string $text): bool
    {
        return $this->amountText->isAmount($text) && preg_match('/^(19|20)\d\d$/', $text) !== 1;
    }

    /**
     * @param non-empty-list<TableLine> $rowLines
     *
     * @return int the number of leading rows that can be header rows, 0 when there are none or too many
     */
    public function countLeadingRowsOfLabels(array $rowLines): int
    {
        $leftEdge = min(array_map(static fn(TableLine $line): float => $line->segments[0]->left, $rowLines));
        $count = 0;

        foreach ($rowLines as $line) {
            if (!$this->isRowOfLabels($line, $leftEdge)) {
                break;
            }

            ++$count;
        }

        // A table needs a row below its header.
        return $count > self::MAX_ROWS || $count === count($rowLines) ? 0 : $count;
    }

    private function isRowOfLabels(TableLine $line, float $leftEdge): bool
    {
        if (count($line->segments) === 1 && $line->segments[0]->left <= $leftEdge + TableBuilder::ANCHOR_TOLERANCE) {
            return false;
        }

        return array_all(
            $line->segments,
            fn(LayoutRun $segment): bool => !$this->isValue($segment->text) && preg_match(self::LABEL_PATTERN, $segment->text) === 1,
        );
    }

    /**
     * A header may be centred over its column or aligned to either side, so its labels go to the column whose cells
     * they overlap: by at least half of the narrower of label and column. A label that covers no column or two, or a
     * second label over one column, makes the row no header.
     *
     * @param list<LayoutRun>             $continuations further lines of the header row
     * @param list<array<int, LayoutRun>> $bodyRows
     *
     * @return ?array<int, LayoutRun> column => label
     */
    public function place(TableLine $header, array $continuations, array $bodyRows): ?array
    {
        $extents = $this->columnExtents($bodyRows);
        $cells = [];

        foreach ($this->labelsOf($header, $extents, $bodyRows) as $segment) {
            $column = $this->coveredColumn($segment, $extents);

            if ($column === null || isset($cells[$column])) {
                return null;
            }

            $cells[$column] = $segment;
        }

        foreach ($continuations as $segment) {
            $column = $this->coveredColumn($segment, $extents);

            if ($column === null) {
                return null;
            }

            $cells[$column] = isset($cells[$column]) ? $this->joinLines($cells[$column], $segment) : $segment;
        }

        return $cells;
    }

    /**
     * Moves each label that names several columns above the first of them, as the printed table groups them. Such a
     * label is right-aligned with its column and has, left of it, columns of values that no header row above names and
     * that a row below names, such as the years below "Ausblick"; or that no header row names at all, where the label
     * stands over percentages: "B27/B26" over an amount and its percentage (a label over totals beside single amounts
     * stays over the totals). It takes those columns up to the next label of its own row (or the columns that label
     * took); a label without such a neighbour in its row stays, as a two-line label over one column does.
     *
     * The rows are read from the lowest up, so that the labels of pairs are placed before the labels above them.
     *
     * @param list<array<int, LayoutRun>> $headerRows column => label
     * @param list<array<int, LayoutRun>> $bodyRows
     * @param list<int>                   $columns    the columns from left to right
     *
     * @return list<array<int, LayoutRun>> the header rows
     */
    public function moveSpanningLabelsAboveTheirFirstColumn(array $headerRows, array $bodyRows, array $columns): array
    {
        $extents = $this->columnExtents($bodyRows);

        for ($row = count($headerRows) - 1; $row >= 0; --$row) {
            $headerRows[$row] = $this->movedLabels($headerRows, $row, $extents, $bodyRows, $columns);
        }

        return $headerRows;
    }

    /**
     * @param list<array<int, LayoutRun>>     $headerRows
     * @param array<int, array{float, float}> $extents
     * @param list<array<int, LayoutRun>>     $bodyRows
     * @param list<int>                       $columns
     *
     * @return array<int, LayoutRun>
     */
    private function movedLabels(array $headerRows, int $row, array $extents, array $bodyRows, array $columns): array
    {
        $labels = $headerRows[$row];
        $moved = $labels;
        /** @var array<int, true> $taken the columns that a label of this row has taken */
        $taken = [];

        foreach ($columns as $position => $column) {
            $label = $labels[$column] ?? null;

            if ($label === null || !isset($extents[$column]) || abs($label->right - $extents[$column][1]) > TableBuilder::ANCHOR_TOLERANCE) {
                continue;
            }

            $first = $position;
            $isOverPercentages = $this->isColumnOfPercentages($column, $bodyRows);

            while ($first > 0 && !isset($taken[$columns[$first - 1]])
                && $this->canBeNamedFromTheRight($columns[$first - 1], $headerRows, $row, $bodyRows, $isOverPercentages)) {
                --$first;
            }

            $neighbour = $first > 0 ? $columns[$first - 1] : null;
            $isBoundedByALabel = $neighbour !== null && $neighbour >= 0 && (isset($labels[$neighbour]) || isset($taken[$neighbour]));

            if ($first === $position || !$isBoundedByALabel) {
                $taken[$column] = true;
                continue;
            }

            unset($moved[$column]);
            $moved[$columns[$first]] = $label;

            foreach (array_slice($columns, $first, $position - $first + 1) as $covered) {
                $taken[$covered] = true;
            }
        }

        return $moved;
    }

    /**
     * @param list<array<int, LayoutRun>> $headerRows
     * @param list<array<int, LayoutRun>> $bodyRows
     */
    private function canBeNamedFromTheRight(int $column, array $headerRows, int $row, array $bodyRows, bool $isOverPercentages): bool
    {
        $isNamedAboveOrHere = array_any(array_slice($headerRows, 0, $row + 1), static fn(array $labels): bool => isset($labels[$column]));

        if ($column < 0 || $isNamedAboveOrHere || !$this->isColumnOfValues($column, $bodyRows)) {
            return false;
        }

        return array_any(array_slice($headerRows, $row + 1), static fn(array $labels): bool => isset($labels[$column]))
            || ($isOverPercentages && !array_any($headerRows, static fn(array $labels): bool => isset($labels[$column])));
    }

    /**
     * @param list<array<int, LayoutRun>> $bodyRows
     */
    private function isColumnOfPercentages(int $column, array $bodyRows): bool
    {
        $cells = array_column($bodyRows, $column);

        return $cells !== [] && array_all($cells, static fn(LayoutRun $cell): bool => preg_match(self::PERCENTAGE_PATTERN, $cell->text) === 1);
    }

    /**
     * The tab letter of a header row that stands over the footnote references in the margin ("F 2030 B"): the layout
     * reader marks those references, so they are no column of the body and the letter would stay with the year. The
     * letter is taken off the row when it lies over the references and the label before it does not; the references
     * get it as the heading of their column.
     *
     * @param array{float, float} $referenceExtent left and right edge of the marked references of the table
     *
     * @return ?array{TableLine, string} the row without the letter and the letter, null when none stands over them
     */
    public function withoutTabLetterOverReferences(TableLine $header, array $referenceExtent): ?array
    {
        $segment = $header->segments[array_key_last($header->segments)];
        $runs = $header->runsOf($segment);
        $last = $runs[array_key_last($runs)];

        if (count($runs) > 1 && preg_match(self::TAB_LETTER_PATTERN, $last->text) === 1) {
            $label = array_reduce(array_slice($runs, 1, -1), $this->joinLines(...), $runs[0]);
            $tab = $last;
        } elseif (preg_match(self::JOINED_TAB_LETTER_PATTERN, $segment->text, $parts) === 1) {
            $characterWidth = ($segment->right - $segment->left) / mb_strlen($segment->text);
            $label = new LayoutRun($parts[1], $segment->left, $segment->left + $characterWidth * mb_strlen($parts[1]), $segment->bold, $segment->italic);
            $tab = new LayoutRun($parts[2], $segment->right - self::TAB_LETTER_PLACE_IN_CHARACTERS * $characterWidth, $segment->right, $segment->bold, $segment->italic);
        } else {
            return null;
        }

        if (!$this->isOver($tab, $referenceExtent) || $this->isOver($label, $referenceExtent)) {
            return null;
        }

        return [$header->withSegments([...array_slice($header->segments, 0, -1), $label]), $tab->text];
    }

    /**
     * @param array{float, float} $extent
     */
    private function isOver(LayoutRun $run, array $extent): bool
    {
        $overlap = min($run->right, $extent[1]) - max($run->left, $extent[0]);

        return $overlap >= self::COVER_SHARE * min($run->right - $run->left, $extent[1] - $extent[0]);
    }

    /**
     * The labels of a header row. pdftohtml sets column headings closer than a column gap, so a segment holds several
     * labels when each of its runs stands over a column of its own. A tab letter of the margin ("B") that it joined to
     * the label before it is split off.
     *
     * @param array<int, array{float, float}> $extents
     * @param list<array<int, LayoutRun>>     $bodyRows
     *
     * @return list<LayoutRun>
     */
    private function labelsOf(TableLine $header, array $extents, array $bodyRows): array
    {
        $labels = [];

        foreach ($header->segments as $segment) {
            $runs = $this->withStrayTabLetterJoined($header->runsOf($segment), $extents);
            $columns = array_map(fn(LayoutRun $run): ?int => $this->coveredColumn($run, $extents), $runs);
            $isALabelOverEachColumn = count($runs) > 1 && !in_array(null, $columns, true) && count(array_unique($columns)) === count($runs);

            foreach ($isALabelOverEachColumn ? $runs : [$segment] as $label) {
                array_push($labels, ...$this->withoutJoinedTabLetter($label, $extents, $bodyRows));
            }
        }

        return $labels;
    }

    /**
     * A tab letter with no column beneath it, because nothing stands in the margin beside this table, stays with the
     * label before it.
     *
     * @param non-empty-list<LayoutRun>       $runs
     * @param array<int, array{float, float}> $extents
     *
     * @return non-empty-list<LayoutRun>
     */
    private function withStrayTabLetterJoined(array $runs, array $extents): array
    {
        $last = $runs[array_key_last($runs)];

        if (count($runs) < 2 || preg_match(self::TAB_LETTER_PATTERN, $last->text) !== 1 || $this->coveredColumn($last, $extents) !== null) {
            return $runs;
        }

        return [...array_slice($runs, 0, -2), $this->joinLines($runs[count($runs) - 2], $last)];
    }

    /**
     * The text of one run has no positions inside; its characters count as equally wide. The letter is looked for in
     * the last two of them, because pdftohtml counts a space after it to the width of the run.
     *
     * @param array<int, array{float, float}> $extents
     * @param list<array<int, LayoutRun>>     $bodyRows
     *
     * @return non-empty-list<LayoutRun> the label, or the label and the tab letter over the margin numbers
     */
    private function withoutJoinedTabLetter(LayoutRun $label, array $extents, array $bodyRows): array
    {
        if (preg_match(self::JOINED_TAB_LETTER_PATTERN, $label->text, $parts) !== 1) {
            return [$label];
        }

        [, $text, $letter] = $parts;
        $characterWidth = ($label->right - $label->left) / mb_strlen($label->text);
        $rest = new LayoutRun($text, $label->left, $label->left + $characterWidth * mb_strlen($text), $label->bold, $label->italic);
        $tab = new LayoutRun($letter, $label->right - self::TAB_LETTER_PLACE_IN_CHARACTERS * $characterWidth, $label->right, $label->bold, $label->italic);
        $margin = $this->coveredColumn($tab, $extents);

        return $margin !== null && $this->isColumnOfMarginNumbers($margin, $bodyRows) && $this->coveredColumn($rest, $extents) !== null
            ? [$rest, $tab]
            : [$label];
    }

    /**
     * @param list<array<int, LayoutRun>> $bodyRows
     */
    private function isColumnOfMarginNumbers(int $column, array $bodyRows): bool
    {
        return array_all(array_column($bodyRows, $column), static fn(LayoutRun $cell): bool => preg_match(self::MARGIN_NUMBERS_PATTERN, $cell->text) === 1);
    }

    /**
     * The second line of a wrapped cell joined to the first, with the rules of a paragraph (hyphens, spaces).
     */
    public function joinLines(LayoutRun $first, LayoutRun $second, bool $isOneWord = false): LayoutRun
    {
        $text = $isOneWord ? $first->text . $second->text : $this->lineJoiner->join($first->text, $second->text);

        return new LayoutRun(
            $text,
            min($first->left, $second->left),
            max($first->right, $second->right),
            $first->bold && $second->bold,
            $first->italic && $second->italic,
            parts: EmphasisPart::joined(EmphasisPart::partsOf($first), EmphasisPart::partsOf($second), $text) ?? [],
        );
    }

    /**
     * @param array<int, LayoutRun>       $cells            the labels of the row by column
     * @param list<array<int, LayoutRun>> $bodyRows
     * @param float                       $smallestBodyType the smallest type size of the rows below the header
     */
    public function isHeaderRow(TableLine $row, array $cells, array $bodyRows, float $smallestBodyType): bool
    {
        if (array_all($row->segments, static fn(LayoutRun $segment): bool => $segment->bold)) {
            return true;
        }

        $labelsOverValues = array_filter($cells, fn(LayoutRun $label, int $column): bool => $column >= 0 && $this->isColumnOfValues($column, $bodyRows), ARRAY_FILTER_USE_BOTH);

        if (count($labelsOverValues) < self::MIN_LABELS_OVER_VALUES) {
            return false;
        }

        // A row of texts set like the rows below it is one of them, such as ratings above numbers: something must set
        // it apart.
        return array_any($row->segments, static fn(LayoutRun $segment): bool => $segment->bold)
            || ($row->item->line->fontSize ?? 0.0) < $smallestBodyType
            || count(array_filter($labelsOverValues, static fn(LayoutRun $label): bool => preg_match(self::YEAR_PATTERN, $label->text) === 1)) >= self::MIN_LABELS_OVER_VALUES;
    }

    /**
     * @param list<array<int, LayoutRun>> $bodyRows
     */
    private function isColumnOfValues(int $column, array $bodyRows): bool
    {
        $cells = array_column($bodyRows, $column);
        $values = array_filter($cells, fn(LayoutRun $cell): bool => $this->isValue($cell->text) || preg_match(self::NO_VALUE_PATTERN, $cell->text) === 1);

        return $cells !== [] && count($values) >= self::SHARE_OF_VALUES_IN_A_COLUMN_OF_VALUES * count($cells);
    }

    /**
     * @param array<int, array{float, float}> $extents column => left and right edge of its cells
     *
     * @return ?int the one column the segment covers, null for none or several
     */
    private function coveredColumn(LayoutRun $segment, array $extents): ?int
    {
        $covered = [];

        foreach ($extents as $column => [$left, $right]) {
            $overlap = min($segment->right, $right) - max($segment->left, $left);
            $narrower = min($segment->right - $segment->left, $right - $left);

            if ($overlap > 0.0 && $overlap >= self::COVER_SHARE * $narrower) {
                $covered[] = $column;
            }
        }

        return count($covered) === 1 ? $covered[0] : null;
    }

    /**
     * @param list<array<int, LayoutRun>> $bodyRows
     *
     * @return array<int, array{float, float}> column => left and right edge of its cells
     */
    private function columnExtents(array $bodyRows): array
    {
        $extents = [];

        foreach ($bodyRows as $cells) {
            foreach ($cells as $column => $segment) {
                $extents[$column] = isset($extents[$column])
                    ? [min($extents[$column][0], $segment->left), max($extents[$column][1], $segment->right)]
                    : [$segment->left, $segment->right];
            }
        }

        return $extents;
    }
}
