<?php

declare(strict_types=1);

namespace PdfReader\Structure;

use PdfReader\Document\TableCell;
use PdfReader\Layout\LayoutLine;
use PdfReader\Layout\TextCellMeasures;
use PdfReader\Layout\LayoutRun;

/**
 * Cuts the lines of a region of text cells (a synopsis: columns of paragraphs that start on the same rows) into rows
 * and cells. Each line carries the runs of all columns at its height; a run belongs to the column whose left edge it
 * starts at.
 *
 * A row ends where the gap to the next line is more than 1.5 times the line pitch of the region
 * (TextCellMeasures::PARAGRAPH_GAP_FACTOR) and more than half a line more than the pitch: a gap in all columns at
 * once. The bold line of the titles of the columns on top is a row of its own even when the gap below it is smaller.
 * Drawn rules (row boundaries, the heights of $rowBoundaries) end a row as well. A single subitem ("a) ...") after a
 * gap, with text in one column only, goes on the cell above it when that cell announces the list or is a subitem
 * itself, instead of starting a row (not below the first row). A cell is the lines
 * of one column inside one row, joined like the lines of a paragraph (LineJoiner); a gap as large as a gap between
 * rows, between two lines of the cell (the other column fills it), starts a new paragraph of the cell, separated by "\n".
 * A column without lines in a row gives an empty cell.
 *
 * A bullet starts a new paragraph of its cell (only a ruled grid holds bullet lists). A dash before a number without
 * letters is its sign and no bullet ("– 5.5").
 *
 * The region is refused (null) and stays as it is read today when
 * - a run starts left of the first column or spans the gutter to the next column (the page is no table), or two
 *   columns are less than 150 pixels apart (a table of short cells, whose rows the gaps do not tell);
 * - it has fewer than two rows, or fewer than two rows with text in two columns;
 * - more than 0.8 of its rows have text in the same single column (running text with notes at its side);
 * - a cell would hold a bullet list (a form of labels and values, where the list is the value; a table cell holds
 *   paragraphs, not list items: lettered and numbered subitems of a legal text are paragraphs, bullets are not).
 *
 * A region that a drawn grid holds is only refused for a run that does not fit its columns (its rules are the evidence
 * that it is a table): a form of the grid may hold bullet lists, rows with text in one column are its rows and a single
 * row is a table. A grid whose columns are closer than paragraphs need is read when it is a table of text (a narrow
 * column of labels); a grid of amounts is refused and goes on to the following stages.
 *
 * Known limit: the row boundary is a gap in all columns, so a paragraph that only the other column continues over a
 * gap of the first stays one row, and two paragraphs on top of each other in one column that the other column does not
 * show become two rows.
 *
 * @internal Helper of the structure stages, not part of the public API.
 */
final class TextCellRows
{
    /** A run that reaches this far into the next column spans the gutter (the trailing space of a column is no overlap). */
    private const GUTTER_OVERLAP_TOLERANCE_IN_PIXELS = 20.0; // the overlap seen is 5 px (p25); tuned on the corpus only
    private const MIN_ROWS = 2;
    private const MIN_ROWS_WITH_TEXT_IN_TWO_COLUMNS = 2;
    private const MAX_SHARE_OF_ROWS_IN_ONE_COLUMN = 0.8; // p26 has 0.56; tuned on the corpus only
    /** A gap between two paragraphs is at least this many line heights more than the pitch; a cell set lower than its row (a centred "unverändert") shifts a line by less. */
    private const MIN_EXTRA_GAP_IN_LINE_HEIGHTS = 0.6; // the shift seen is 9 px of 22 (p34), the paragraph gap 19 of 20 (p25); tuned on the corpus only
    /** The gaps below this share of the line height are the second line of a row (a centred cell), no pitch. */
    private const MIN_PITCH_IN_LINE_HEIGHTS = 0.6;
    private const SAME_PITCH_TOLERANCE = 1.5;
    private const string SMALL_LETTER_PATTERN = '/^\p{Ll}/u';
    private const string LEADING_DASH_PATTERN = '/^[–-]/u';
    private const string DASHES_PATTERN = '/^[-–—\s]+$/u';
    private const float MAX_SHARE_OF_VALUE_CELLS_IN_A_TABLE_OF_TEXT = 0.4; // tuned on the drawn grids of the corpus only

    public function __construct(private readonly LineJoiner $lineJoiner) {}

    /**
     * The left edges of the columns of a region with the columns that only the title line above the region names (the
     * left column of a synopsis that is empty on the whole page): every run of the title starts at an edge of the
     * region or left of the first one, and every column of the region has a run in the title.
     *
     * @param non-empty-list<float> $columnLefts the left edges of the region from left to right
     *
     * @return non-empty-list<float>|null null when the line is no title of these columns
     */
    public function columnsNamedByTitle(LayoutLine $title, array $columnLefts): ?array
    {
        $tolerance = TextCellMeasures::SAME_EDGE_TOLERANCE_IN_PIXELS;
        $namedLefts = [];
        $namedEdges = [];

        foreach ($title->runs as $run) {
            $edge = $this->findEdgeOf($run->left, $columnLefts);

            if ($edge !== null) {
                $namedEdges[$edge] = true;
            } elseif ($run->left < $columnLefts[0] - $tolerance) {
                $namedLefts[] = $run->left;
            } else {
                return null;
            }
        }

        if (count($namedEdges) !== count($columnLefts)) {
            return null;
        }

        return [...$namedLefts, ...$columnLefts];
    }

    /**
     * @param list<LayoutLine>       $lines       the lines of the region from top to bottom
     * @param non-empty-list<float>  $columnLefts the left edges of its columns from left to right
     * @param list<float>            $rowBoundaries the heights of drawn rules that end a row
     * @param bool                   $isRuledGrid whether a drawn grid holds the region
     *
     * @return non-empty-list<non-empty-list<TableCell>>|null the rows of cells; null when the region is refused
     */
    public function cutLinesIntoRowsOfCells(array $lines, array $columnLefts, array $rowBoundaries = [], bool $isRuledGrid = false): ?array
    {
        $hasRoom = $this->hasRoomForParagraphs($columnLefts);
        $cellLines = $hasRoom || $isRuledGrid ? $this->assignToColumns($lines, $columnLefts) : null;

        if ($cellLines === null || $lines === []) {
            return null;
        }

        \assert($cellLines !== []);
        $pitch = $this->findLinePitch($cellLines);
        $rows = $this->groupIntoRows($cellLines, $pitch, $rowBoundaries, $isRuledGrid);
        $isRefused = !$isRuledGrid && ($this->hasBulletList($rows) || !$this->looksLikeATable($rows, count($columnLefts)));

        if (count($rows) < ($isRuledGrid ? 1 : self::MIN_ROWS) || $isRefused || (!$hasRoom && !$this->looksLikeANarrowTableOfText($rows))) {
            return null;
        }

        return array_map(fn(array $rowColumns): array => $this->buildCells($rowColumns, $columnLefts, $pitch), $rows);
    }

    /**
     * The first row as a drawn grid without row rules would cut it: at the first paragraph gap.
     *
     * @param list<LayoutLine>      $lines       the lines from top to bottom
     * @param non-empty-list<float> $columnLefts the left edges of the columns from left to right
     *
     * @return int how many of the lines the first row holds; 0 when a line fits no column
     */
    public function countLinesOfTheFirstRow(array $lines, array $columnLefts): int
    {
        $cellLines = $this->assignToColumns($lines, $columnLefts);

        if ($cellLines === null || $cellLines === []) {
            return 0;
        }

        $rows = $this->groupIntoRows($cellLines, $this->findLinePitch($cellLines), [], true);

        return count(array_unique(array_merge(...array_map(static fn(array $column): array => array_column($column, 'top'), array_values($rows[0])))));
    }

    /**
     * Whether the rows of a drawn grid whose columns are narrow are a table of text: at least two rows with text in two
     * columns, and fewer than 0.4 of the cells right of the first column hold values only. A grid of amounts is read
     * by the reading of amount tables, a box of column titles goes with the rows below it.
     *
     * @param list<array<int, list<array{top: float, height: float, runs: list<LayoutRun>}>>> $rows
     */
    private function looksLikeANarrowTableOfText(array $rows): bool
    {
        $rowsWithTwoColumns = 0;
        $cells = 0;
        $valueCells = 0;

        foreach ($rows as $row) {
            $rowsWithTwoColumns += count($row) >= 2 ? 1 : 0;

            foreach ($row as $column => $cellLines) {
                if ($column === 0) {
                    continue;
                }

                $text = implode(' ', array_map(fn(array $cellLine): string => $this->textOf($cellLine['runs']), $cellLines));
                ++$cells;
                $valueCells += AmountText::isNumberWithoutLetters($text) ? 1 : 0;
            }
        }

        return $rowsWithTwoColumns >= self::MIN_ROWS_WITH_TEXT_IN_TWO_COLUMNS && $valueCells < self::MAX_SHARE_OF_VALUE_CELLS_IN_A_TABLE_OF_TEXT * $cells;
    }

    /**
     * The last run of the line in each of the columns, or null when a run of the line starts at no column or spans the
     * gutter (the line does not fit the columns).
     *
     * @param non-empty-list<float> $columnLefts
     *
     * @return array<int, LayoutRun>|null column index => last run in it
     */
    public function findLastRunOfEachColumn(LayoutLine $line, array $columnLefts): ?array
    {
        $lastRuns = [];

        foreach ($line->runs as $run) {
            $column = $this->findColumnOf($run, $columnLefts);

            if ($column === null) {
                return null;
            }

            $lastRuns[$column] = $run;
        }

        return $lastRuns === [] ? null : $lastRuns;
    }

    /**
     * @param non-empty-list<float> $columnLefts
     */
    private function hasRoomForParagraphs(array $columnLefts): bool
    {
        for ($index = 1; $index < count($columnLefts); ++$index) {
            if ($columnLefts[$index] - $columnLefts[$index - 1] < TextCellMeasures::MIN_DISTANCE_BETWEEN_COLUMNS_IN_PIXELS) {
                return false;
            }
        }

        return true;
    }

    /**
     * @param list<LayoutLine>      $lines
     * @param non-empty-list<float> $columnLefts
     *
     * @return list<array{top: float, height: float, columns: array<int, list<LayoutRun>>}>|null the runs of every line by column; null when a run belongs to no column
     */
    private function assignToColumns(array $lines, array $columnLefts): ?array
    {
        $assigned = [];

        foreach ($lines as $line) {
            $columns = [];

            foreach ($line->runs as $run) {
                $column = $this->findColumnOf($run, $columnLefts);

                if ($column === null) {
                    return null;
                }

                $columns[$column][] = $run;
            }

            $assigned[] = ['top' => $line->top, 'height' => $line->height, 'columns' => $columns];
        }

        return $assigned;
    }

    /**
     * @param non-empty-list<float> $columnLefts
     */
    private function findColumnOf(LayoutRun $run, array $columnLefts): ?int
    {
        $column = null;

        foreach ($columnLefts as $index => $left) {
            if ($run->left >= $left - TextCellMeasures::SAME_EDGE_TOLERANCE_IN_PIXELS) {
                $column = $index;
            }
        }

        if ($column === null) {
            return null;
        }

        $nextLeft = $columnLefts[$column + 1] ?? null;

        return $nextLeft !== null && $run->right > $nextLeft + self::GUTTER_OVERLAP_TOLERANCE_IN_PIXELS ? null : $column;
    }

    /**
     * @param list<float> $columnLefts
     */
    private function findEdgeOf(float $left, array $columnLefts): ?int
    {
        foreach ($columnLefts as $index => $edge) {
            if (abs($left - $edge) <= TextCellMeasures::SAME_EDGE_TOLERANCE_IN_PIXELS) {
                return $index;
            }
        }

        return null;
    }

    /**
     * The usual distance between two lines of a column of the region: the median of the smallest distances, so that the
     * gaps between the paragraphs do not count. Measured within each column: the lines of one column may stand a few
     * pixels higher than those of the other one.
     *
     * @param non-empty-list<array{top: float, height: float, columns: array<int, list<LayoutRun>>}> $cellLines
     */
    public function findLinePitch(array $cellLines): float
    {
        $distances = [];
        /** @var array<int, float> $previousTops by column index */
        $previousTops = [];

        foreach ($cellLines as $cellLine) {
            foreach (array_keys($cellLine['columns']) as $column) {
                $distance = $cellLine['top'] - ($previousTops[$column] ?? $cellLine['top']);

                if ($distance >= self::MIN_PITCH_IN_LINE_HEIGHTS * $cellLine['height']) {
                    $distances[] = $distance;
                }

                $previousTops[$column] = $cellLine['top'];
            }
        }

        if ($distances === []) {
            return $cellLines[0]['height'];
        }

        sort($distances);
        $smallest = array_values(array_filter($distances, static fn(float $distance): bool => $distance <= self::SAME_PITCH_TOLERANCE * $distances[0]));

        return $smallest[intdiv(count($smallest), 2)];
    }

    /**
     * @param list<array{top: float, height: float, columns: array<int, list<LayoutRun>>}> $cellLines     the lines from top to bottom, their runs by column
     * @param float                                                                        $pitch         the usual distance between two lines, see findLinePitch()
     * @param list<float>                                                                  $rowBoundaries the heights of drawn rules that end a row
     *
     * @return list<array<int, list<array{top: float, height: float, runs: list<LayoutRun>}>>> the rows: the lines of every column
     */
    public function groupIntoRows(array $cellLines, float $pitch, array $rowBoundaries, bool $isRuledGrid): array
    {
        $rows = [];
        /** @var array<int, list<array{top: float, height: float, runs: list<LayoutRun>}>> $current the row that is built */
        $current = [];
        $previousTop = null;
        $previousHeight = 0.0;
        $previousCentre = null;

        foreach ($cellLines as $index => $cellLine) {
            $centre = $cellLine['top'] + $cellLine['height'] / 2;
            $isBelowARule = $previousCentre !== null && $this->hasRuleBetween($rowBoundaries, $previousCentre, $centre);
            $startsRow = $previousTop === null
                || $isBelowARule
                || ($this->isParagraphGap($this->distanceBelow($previousTop, $previousHeight, $cellLine['top'], $cellLine['height']), $pitch, $cellLine['height']) && !$this->goesOnASentence($cellLine['columns'], $current))
                || ($index === 1 && $this->isBold($cellLines[0]['columns']) && !$this->isBold($cellLine['columns']))
                || ($index === 1 && $isRuledGrid && $this->isTitleAboveLists($cellLines[0]['columns'], $cellLine['columns']));
            $previousTop = $cellLine['top'];
            $previousHeight = $cellLine['height'];
            $previousCentre = $centre;

            if ($startsRow && ($isBelowARule || !$this->goesOnTheRowAbove($cellLine['columns'], $current, count($rows)))) {
                if ($current !== []) {
                    $rows[] = $current;
                }

                $current = [];
            }

            foreach ($cellLine['columns'] as $column => $runs) {
                $current[$column][] = ['top' => $cellLine['top'], 'height' => $cellLine['height'], 'runs' => $runs];
            }
        }

        if ($current !== []) {
            $rows[] = $current;
        }

        return $rows;
    }

    /**
     * Whether the line below goes on the sentence of the line above: it starts with a small letter (and is no subitem
     * "a) ...") and the sentence above has not ended. A single word is no running text ("unverändert" is a whole cell).
     */
    private function isSentenceGoingOn(string $above, string $below): bool
    {
        return str_contains($above, ' ') && str_contains($below, ' ') && preg_match(self::SMALL_LETTER_PATTERN, $below) === 1
            && ListMarker::parse($below) === null && !SentenceEnd::isAt($above);
    }

    /**
     * Whether a column of the line goes on a sentence of its cell in the row above. No row ends inside a sentence; the
     * gap is then one of the other columns.
     *
     * @param array<int, list<LayoutRun>>                                                  $columns
     * @param array<int, list<array{top: float, height: float, runs: list<LayoutRun>}>> $current the row above
     */
    private function goesOnASentence(array $columns, array $current): bool
    {
        foreach ($columns as $column => $runs) {
            $cellAbove = $current[$column] ?? [];
            $lastLine = $cellAbove[array_key_last($cellAbove) ?? 0] ?? null;

            if ($lastLine !== null && $this->isSentenceGoingOn($this->textOf($lastLine['runs']), $this->textOf($runs))) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param list<float> $rowBoundaries
     */
    private function hasRuleBetween(array $rowBoundaries, float $from, float $to): bool
    {
        return array_any($rowBoundaries, static fn(float $height): bool => $height > $from && $height < $to);
    }

    /**
     * A subitem ("a) ...", "b) ...") that has text in one column only goes on the cell of that column above it when
     * that cell announces a list (its last line ends with a colon or a semicolon) or is a subitem itself. The first row
     * is the title of the columns or the start of the region: a subitem below it starts a row of its own.
     *
     * @param array<int, list<LayoutRun>>                                                  $columns
     * @param array<int, list<array{top: float, height: float, runs: list<LayoutRun>}>> $current the row above
     * @param int                                                                          $finishedRows how many rows are finished before the row above
     */
    private function goesOnTheRowAbove(array $columns, array $current, int $finishedRows): bool
    {
        if ($finishedRows === 0 || count($columns) !== 1) {
            return false;
        }

        $column = array_key_first($columns);
        $marker = ListMarker::parse($this->textOf($columns[$column]));

        if ($marker === null || !str_starts_with($marker->style, 'letter') || !isset($current[$column])) {
            return false;
        }

        $lastLine = end($current[$column]);

        return ($lastLine !== false && SentenceEnd::announcesWhatFollows($this->textOf($lastLine['runs']))) || $this->holdsASubitem($current[$column]);
    }

    /**
     * @param list<array{top: float, height: float, runs: list<LayoutRun>}> $cellLines
     */
    private function holdsASubitem(array $cellLines): bool
    {
        foreach ($cellLines as $cellLine) {
            if (str_starts_with(ListMarker::parse($this->textOf($cellLine['runs']))->style ?? '', 'letter')) {
                return true;
            }
        }

        return false;
    }

    /**
     * The first line of a box holds the titles of its columns when a bullet list starts right below it in every one of
     * them. This needs no bold flag: pdftohtml reports none for some bold fonts.
     *
     * @param array<int, list<LayoutRun>> $first  the columns of the first line
     * @param array<int, list<LayoutRun>> $second the columns of the line below it
     */
    private function isTitleAboveLists(array $first, array $second): bool
    {
        return array_all($first, fn(array $runs, int $column): bool => ListMarker::parse($this->textOf($runs)) === null
            && isset($second[$column])
            && ListMarker::parse($this->textOf($second[$column]))?->style === 'bullet');
    }

    /**
     * @param array<int, list<LayoutRun>> $columns
     */
    private function isBold(array $columns): bool
    {
        foreach ($columns as $runs) {
            foreach ($runs as $run) {
                if (!$run->bold) {
                    return false;
                }
            }
        }

        return $columns !== [];
    }

    /**
     * The smaller of the distances between the tops and between the bottoms of two lines: a line with a higher character
     * (a sign from another font) has its top earlier, which must not look like a gap below it.
     */
    private function distanceBelow(float $previousTop, float $previousHeight, float $top, float $height): float
    {
        return min($top - $previousTop, $top + $height - ($previousTop + $previousHeight));
    }

    private function isParagraphGap(float $gap, float $pitch, float $lineHeight): bool
    {
        return $gap > TextCellMeasures::PARAGRAPH_GAP_FACTOR * $pitch && $gap - $pitch > self::MIN_EXTRA_GAP_IN_LINE_HEIGHTS * $lineHeight;
    }

    /**
     * The bullet that a line of a cell starts with. A dash before a number without letters is the sign of the number
     * ("– 5.5", set with a space) and no bullet.
     */
    private function findBulletOf(string $lineText): ?ListMarker
    {
        $marker = ListMarker::parse($lineText);

        if ($marker?->style !== 'bullet') {
            return null;
        }

        $isSignOfANumber = preg_match(self::LEADING_DASH_PATTERN, $lineText) === 1 && AmountText::isNumberWithoutLetters($marker->text);

        return $isSignOfANumber ? null : $marker;
    }

    /**
     * @param list<array<int, list<array{top: float, height: float, runs: list<LayoutRun>}>>> $rows
     */
    private function hasBulletList(array $rows): bool
    {
        foreach ($rows as $row) {
            foreach ($row as $cellLines) {
                foreach ($cellLines as $cellLine) {
                    if ($this->findBulletOf($this->textOf($cellLine['runs'])) !== null) {
                        return true;
                    }
                }
            }
        }

        return false;
    }

    /**
     * @param list<array<int, list<array{top: float, height: float, runs: list<LayoutRun>}>>> $rows
     */
    private function looksLikeATable(array $rows, int $columnCount): bool
    {
        $rowsWithTwoColumns = 0;
        $rowsOfASingleColumn = array_fill(0, $columnCount, 0);

        foreach ($rows as $row) {
            if (count($row) >= 2) {
                ++$rowsWithTwoColumns;
            } elseif (count($row) === 1) {
                ++$rowsOfASingleColumn[array_key_first($row)];
            }
        }

        return $rowsWithTwoColumns >= self::MIN_ROWS_WITH_TEXT_IN_TWO_COLUMNS
            && ($rowsOfASingleColumn === [] || max($rowsOfASingleColumn) <= self::MAX_SHARE_OF_ROWS_IN_ONE_COLUMN * count($rows));
    }

    /**
     * @param array<int, list<array{top: float, height: float, runs: list<LayoutRun>}>> $rowColumns
     * @param non-empty-list<float>                                         $columnLefts
     *
     * @return non-empty-list<TableCell>
     */
    private function buildCells(array $rowColumns, array $columnLefts, float $pitch): array
    {
        return array_map(
            fn(int $column): TableCell => $this->buildCell($rowColumns[$column] ?? [], $pitch),
            array_keys($columnLefts),
        );
    }

    /**
     * @param list<array{top: float, height: float, runs: list<LayoutRun>}> $cellLines       the lines of the cell from top to bottom
     * @param float                                                         $pitch           the usual distance between two lines, see findLinePitch()
     * @param array<int, true>                                              $paragraphStarts by the index of the line, where the caller knows that a paragraph starts
     * @param bool                                                          $isInADrawnGrid  a cell of DrawnGridRows: a line of nothing but dashes ("- - -") says that
     *                                                                                      there is no value; the other readers take its first dash for a bullet
     */
    public function buildCell(array $cellLines, float $pitch, array $paragraphStarts = [], bool $isInADrawnGrid = false): TableCell
    {
        $text = '';
        $allBold = $cellLines !== [];
        $allItalic = $cellLines !== [];
        $previousTop = null;
        $previousHeight = 0.0;
        $previousLineText = '';

        foreach ($cellLines as $index => $cellLine) {
            $lineText = $this->textOf($cellLine['runs']);
            $bullet = $isInADrawnGrid && preg_match(self::DASHES_PATTERN, $lineText) === 1 ? null : $this->findBulletOf($lineText);
            // A bullet of a symbol font is written as "•": the document model would drop it, and the line break with it.
            $lineText = $bullet !== null ? ListMarker::BULLET . ' ' . $bullet->text : $lineText;
            $isNewParagraph = $previousTop !== null
                && (isset($paragraphStarts[$index]) || ($this->isParagraphGap($this->distanceBelow($previousTop, $previousHeight, $cellLine['top'], $cellLine['height']), $pitch, $cellLine['height'])
                    && !$this->isSentenceGoingOn($previousLineText, $lineText)) || $bullet !== null);
            $text = match (true) {
                $previousTop === null => $lineText,
                $isNewParagraph => $text . "\n" . $lineText,
                default => $this->lineJoiner->join($text, $lineText),
            };
            $previousTop = $cellLine['top'];
            $previousHeight = $cellLine['height'];
            $previousLineText = $lineText;

            foreach ($cellLine['runs'] as $run) {
                $allBold = $allBold && $run->bold;
                $allItalic = $allItalic && $run->italic;
            }
        }

        return new TableCell($text, bold: $allBold, italic: $allItalic);
    }

    /**
     * @param list<LayoutRun> $runs
     */
    private function textOf(array $runs): string
    {
        return trim(implode(' ', array_map(static fn(LayoutRun $run): string => $run->text, $runs)));
    }
}
