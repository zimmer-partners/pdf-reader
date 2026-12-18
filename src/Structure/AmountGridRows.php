<?php

declare(strict_types=1);

namespace PdfReader\Structure;

use PdfReader\Document\CellAlignment;
use PdfReader\Document\FootnoteMarker;
use PdfReader\Document\TableCell;
use PdfReader\Layout\AmountGrid;
use PdfReader\Layout\AmountPages;
use PdfReader\Layout\LayoutLine;
use PdfReader\Layout\LayoutRun;
use PdfReader\Layout\Region;
use PdfReader\Layout\RegionKind;

/**
 * Cuts the lines of a complete drawn grid of amounts (RegionKind::AmountGrid) into its rows and cells: the drawn lines
 * give the cells (a column that its texts split at a gap in every row, a column of units that no rule draws, is two
 * columns: GridGutters). AmountGridTableDetector builds the blocks and HeadingDetector leaves the lines of the tables alone, so
 * both read the grids in the same way.
 *
 * A row is what lies between two rules across all columns; the lines above the first of them are a row, too. Such a
 * stretch is more than one row where a rule across the columns at the right cuts it (the text left of the rule stands in
 * the first of the rows), where the drawn borders between the columns change (a title written over columns has none) and,
 * above the first rule, between two lines of labels one of which names a year (each line of a header is a row, but for a hyphenated break) and where
 * bold column titles end (a header need not be ruled off). Each run goes to the column that
 * holds its middle; a text alone between two drawn borders, over columns without one, goes to the first of them. The lines of a cell are one
 * text, joined like the lines of a paragraph. Rows without text are left out.
 *
 * The header rows are the leading lines of labels (no value, years count as labels, at most four) that look like a header: a bold text, a smaller type than the rows below or two labels that start with a year. A
 * title alone in the first column names a group of rows and is none. A title over several columns of a header row spans them. A column of values is right-aligned.
 *
 * @internal Helper of the structure stages, not part of the public API.
 *
 * @phpstan-type GridRow array<int, array{run: LayoutRun, span: int, last: LayoutRun}>
 */
final readonly class AmountGridRows
{
    /** A box of totals stands this many line heights of the table (at most) below its last line (bl-afp p404: 27 px, two lines). */
    private const float MAX_GAP_BELOW_THE_TABLE_IN_LINE_HEIGHTS = 3.0;

    /** A grid of one row says nothing about its columns. */
    private const int MIN_ROWS = 2;

    /** A line of labels this close to the first line below it (as a share of the usual distance of the body lines) is the start of a wrapped label. */
    private const float MAX_SHARE_OF_THE_PITCH_OF_A_WRAPPED_LINE = 0.85;

    /** A line of labels that is no header on its own and is no further from the line below than this share of the usual distance of the body lines is a row of the body. */
    private const float MAX_SHARE_OF_THE_PITCH_OF_A_ROW = 1.15;

    /** The line above a break inside a word fills its cell up to this many letters. */
    private const float MAX_ROOM_LEFT_IN_THE_LINE_IN_LETTERS = 1.4;

    /** The lines of a stacked header (kind of column over its year) each hold labels over at least this many columns. */
    private const int MIN_RUNS_OF_A_STACKED_LINE = 2;

    /** ... and at least this share of the columns that its widest line holds. */
    private const float MIN_SHARE_OF_THE_COLUMNS_OF_A_STACKED_LINE = 0.5;

    /** A title that spans the parts of a split column starts at the left edge of the first part and stops short of the right edge of the last, by more than this many pixels (the tolerance of the drawn rules). */
    private const float MAX_OFFSET_OF_A_TITLE_FROM_THE_COLUMN_EDGE = 3.0;

    /** Digits and commas only: the numbers of the notes in a narrow margin column, "2,3" and ",4". */
    private const string NOTE_NUMBERS_PATTERN = '/^[\d,]+$/';

    /** Room for the rows that a stretch between two rules holds when it is cut at lines of values. */
    private const int MAX_ROWS_IN_A_STRETCH = 1000;
    /** A line with this many values is a row of its own; one number alone may be the end of a broken note list. */
    private const int MIN_VALUES_OF_A_ROW = 2;
    private const int MAX_HEADER_ROWS = 4;
    /** Two labels that start with a year set a row apart as a header. */
    private const int MIN_LABELS_WITH_A_YEAR = 2;
    /** A letter, a percent sign, or a year or range of years at the start. */
    private const string LABEL_PATTERN = '/\p{L}|%|^(?:19|20)\d\d/u';
    /** A year alone is a label of a column, as in the header of a table of years. */
    private const string YEAR_ONLY_PATTERN = '/^(?:19|20)\d\d$/';
    private const string YEAR_PATTERN = '/^(?:19|20)\d\d/';

    private TableHeader $header;

    public function __construct(AmountText $amountText, LineJoiner $lineJoiner)
    {
        $this->header = new TableHeader($amountText, $lineJoiner);
    }

    /**
     * @return list<array{first: int, last: int, lines: non-empty-list<LayoutLine>, cells: non-empty-list<non-empty-list<TableCell>>, headerRows: int}>
     *         the tables of the draft by their first and last position among the items
     */
    public function find(StructureDraft $draft): array
    {
        $positionsByPage = RegionLines::collectPositionsByPage($draft->items);
        $tables = [];

        foreach ($draft->columnRegions as $pageIndex => $regions) {
            $previous = null;

            foreach ($regions as $region) {
                if ($region->kind !== RegionKind::AmountGrid || $region->amountGrid === null) {
                    $previous = null;
                    continue;
                }

                $positions = RegionLines::findPositionsInRegion($draft->items, $positionsByPage[$pageIndex] ?? [], $region);
                $table = $positions === [] ? null : $this->readTable($draft->items, $positions, $region->amountGrid);

                if ($table !== null) {
                    $tables[] = $table;
                    $previous = array_key_last($tables);
                } elseif ($previous !== null && $positions !== []) {
                    $tables[$previous] = $this->appendTotalRow($tables[$previous], $draft->items, $positions) ?? $tables[$previous];
                }
            }
        }

        return array_map(static fn(array $table): array => [
            'first' => $table['first'],
            'last' => $table['last'],
            'lines' => $table['lines'],
            'cells' => $table['cells'],
            'headerRows' => $table['headerRows'],
        ], $tables);
    }

    /**
     * The row of totals that a second box of its own draws right below a table ("Total" under the Beteiligungsspiegel of
     * bl-afp, one row, other columns): its lines are read with the columns of the table above, so every value lands under
     * its column. Only a row of values (two or more) that follows the table with no other item between and stands within a few lines of it.
     *
     * @param array{first: int, last: int, lines: non-empty-list<LayoutLine>, cells: non-empty-list<non-empty-list<TableCell>>, headerRows: int, grid: AmountGrid} $table
     * @param list<FlowItem>      $items
     * @param non-empty-list<int> $positions
     *
     * @return array{first: int, last: int, lines: non-empty-list<LayoutLine>, cells: non-empty-list<non-empty-list<TableCell>>, headerRows: int, grid: AmountGrid}|null
     */
    private function appendTotalRow(array $table, array $items, array $positions): ?array
    {
        if ($positions[0] !== $table['last'] + 1) {
            return null;
        }

        $lines = array_map(static fn(int $position): LayoutLine => $items[$position]->line ?? throw new \LogicException('A line item has a line.'), $positions);
        $lastLine = $table['lines'][array_key_last($table['lines'])];
        $gapBelowTheTable = $lines[0]->top - ($lastLine->top + $lastLine->height);

        if ($gapBelowTheTable < 0.0 || $gapBelowTheTable > self::MAX_GAP_BELOW_THE_TABLE_IN_LINE_HEIGHTS * $lastLine->height) {
            return null;
        }

        $isRowOfValues = count($lines) === 1 && count(array_filter($lines[0]->runs, $this->isRunOfValues(...))) >= self::MIN_VALUES_OF_A_ROW;

        if (!$isRowOfValues) {
            return null;
        }

        // One line is one stretch and one row: no rule can cut it.
        ['rows' => $rows] = $this->readRows($lines, $table['grid']);

        $table['cells'] = [...$table['cells'], ...$this->buildCells($rows, 0, count($table['grid']->columns))];
        $table['lines'] = [...$table['lines'], ...$lines];
        $table['last'] = $positions[array_key_last($positions)];

        return $table;
    }

    /**
     * @param list<FlowItem>      $items
     * @param non-empty-list<int> $positions
     *
     * @return array{first: int, last: int, lines: non-empty-list<LayoutLine>, cells: non-empty-list<non-empty-list<TableCell>>, headerRows: int, grid: AmountGrid}|null
     */
    private function readTable(array $items, array $positions, AmountGrid $drawnGrid): ?array
    {
        $lines = array_map(static fn(int $position): LayoutLine => $items[$position]->line ?? throw new \LogicException('A line item has a line.'), $positions);

        if ($this->isTitleAboveTheHeader($lines, $drawnGrid)) {
            $lines = array_slice($lines, 1);
            $positions = array_slice($positions, 1);
        }

        \assert($lines !== [] && $positions !== []);
        $grid = GridGutters::split($drawnGrid, $lines);
        ['rows' => $rows, 'headerRows' => $headerRows] = $this->readRows($lines, $grid);

        if (count($rows) < self::MIN_ROWS) {
            return null;
        }

        return [
            'first' => $positions[0],
            'last' => $positions[array_key_last($positions)],
            'lines' => $lines,
            'cells' => $this->buildCells($rows, $headerRows, count($grid->columns)),
            'headerRows' => $headerRows,
            'grid' => $grid,
        ];
    }

    /**
     * @param non-empty-list<LayoutLine> $lines from top to bottom
     *
     * @return array{rows: list<GridRow>, headerRows: int} how many leading rows are header rows: the rows of labels at the
     *                                                    top that look like a header, at most four, 0 when no row would be
     *                                                    left below them
     */
    private function readRows(array $lines, AmountGrid $grid): array
    {
        $rows = [];
        $headerRows = 0;

        foreach ($this->splitIntoStretches($lines, $grid) as ['lines' => $stretch, 'isHeader' => $isHeader]) {
            $first = $this->findCentreOf($stretch[0]);
            $last = $this->findCentreOf($stretch[array_key_last($stretch)]);
            $partialRules = array_values(array_filter($grid->rowRules, static fn(array $rule): bool => $rule['firstColumn'] > 0
                && $rule['height'] > $first && $rule['height'] < $last));
            $rowsOfStretch = $this->readRowsOfStretch($stretch, $partialRules, $grid, $isHeader);
            array_push($rows, ...$rowsOfStretch);
            $headerRows += $isHeader ? count($rowsOfStretch) : 0;
        }

        return ['rows' => $rows, 'headerRows' => $headerRows < count($rows) ? $headerRows : 0];
    }

    /**
     * The lines between two full rules, cut again where the drawn borders between the columns change and, above the first
     * full rule, between lines of labels with a year that do not break a word, and where bold lines end.
     *
     * @param non-empty-list<LayoutLine> $lines
     *
     * @return list<array{lines: non-empty-list<LayoutLine>, isHeader: bool}>
     */
    private function splitIntoStretches(array $lines, AmountGrid $grid): array
    {
        $fullRules = array_column(array_filter($grid->rowRules, static fn(array $rule): bool => $rule['firstColumn'] === 0), 'height');
        $stretches = [];
        $previousBand = 0;
        $isHeaderStretch = [];
        $headerLines = $this->findLinesOfAHeader($lines, $grid);
        $isHeaderStacked = $this->isHeaderStacked($lines, $headerLines, $grid);
        $isHeaderCutByRules = !$isHeaderStacked && $this->isHeaderCutByRules($lines, $headerLines, $grid);

        foreach ($lines as $index => $line) {
            $band = count(array_filter($fullRules, fn(float $height): bool => $height < $this->findCentreOf($line)));
            $previous = $lines[$index - 1] ?? null;
            $isInsideACutHeader = $isHeaderCutByRules && isset($headerLines[$index], $headerLines[$index - 1]);
            $bordersChange = !$isInsideACutHeader && $previous !== null && $this->findDrawnBorders($previous, $grid) !== $this->findDrawnBorders($line, $grid);
            $boldTitlesEnd = $band === 0 && $previous !== null && $this->isBold($previous) && (!$this->isBold($line) || !$this->endsInAHyphen($previous));
            $headerLinesAreRows = ($isHeaderStacked || (!$isHeaderCutByRules && $band === 0))
                && isset($headerLines[$index], $headerLines[$index - 1]) && $previous !== null && !$this->endsInAHyphen($previous);
            $startsStretch = $previous === null || $band !== $previousBand || $bordersChange || $boldTitlesEnd || $headerLinesAreRows;

            if ($startsStretch) {
                $stretches[] = [$line];
                $isHeaderStretch[] = isset($headerLines[$index]);
            } else {
                $stretches[array_key_last($stretches)][] = $line;
            }

            $previousBand = $band;
        }

        return array_map(static fn(array $stretch, bool $isHeader): array => ['lines' => $stretch, 'isHeader' => $isHeader], $stretches, $isHeaderStretch);
    }

    /**
     * Whether the lines of the header are labels of their own, each over most of the columns that the header names (the
     * kind of column over its year: "Rechnung | Budget | Finanzplan" above "2023 | 2024 | 2025", bl-afp p71, the last line
     * of years): then each line is a header row, drawn cell or not. Where only some columns have a second line, or the
     * second line is no line of years, it wraps the label above or beside it ("noch nicht | ausgeschöpft", "Bu | 2027",
     * "Headcount (FTE) | (FTE)") and the lines of a drawn cell are one label.
     *
     * @param non-empty-list<LayoutLine> $lines
     * @param array<int, true>           $headerLines the indexes of the lines of the header
     */
    private function isHeaderStacked(array $lines, array $headerLines, AmountGrid $grid): bool
    {
        if (count($headerLines) < 2) {
            return false;
        }

        $columnsPerLine = array_map(
            fn(int $index): int => count(array_unique(array_map(fn(LayoutRun $run): int => $this->findColumnOf($run, $grid), $lines[$index]->runs))),
            array_keys($headerLines),
        );

        $lastLine = $lines[array_key_last($headerLines)];
        $yearsInTheLastLine = count(array_filter($lastLine->runs, static fn(LayoutRun $run): bool => preg_match(self::YEAR_PATTERN, $run->text) === 1));

        return min($columnsPerLine) >= self::MIN_RUNS_OF_A_STACKED_LINE
            && min($columnsPerLine) >= self::MIN_SHARE_OF_THE_COLUMNS_OF_A_STACKED_LINE * max($columnsPerLine)
            && $yearsInTheLastLine >= self::MIN_SHARE_OF_THE_COLUMNS_OF_A_STACKED_LINE * count($lastLine->runs);
    }

    /**
     * Whether the drawn rules cut the header into its rows: a rule across only some of the columns runs between its lines
     * (the lines of a title over columns and of the labels beside it then share a row, as the rule shows). Where none does,
     * each line of the header above the first full rule is a row of its own.
     *
     * @param non-empty-list<LayoutLine> $lines
     * @param array<int, true>           $headerLines the indexes of the lines of the header
     */
    private function isHeaderCutByRules(array $lines, array $headerLines, AmountGrid $grid): bool
    {
        if ($headerLines === []) {
            return false;
        }

        $first = $this->findCentreOf($lines[array_key_first($headerLines)]);
        $last = $this->findCentreOf($lines[array_key_last($headerLines)]);

        return array_any($grid->rowRules, static fn(array $rule): bool => $rule['firstColumn'] > 0 && $rule['height'] > $first && $rule['height'] < $last);
    }

    /**
     * @param non-empty-list<LayoutLine>                     $lines
     * @param list<array{height: float, firstColumn: int}> $partialRules from top to bottom
     *
     * @return list<GridRow> the rows that the partial rules cut the stretch into
     */
    private function readRowsOfStretch(array $lines, array $partialRules, AmountGrid $grid, bool $isHeader): array
    {
        $rows = [];
        $furtherRows = 0;
        $rowHoldsValues = false;
        $previousCentre = -INF;

        foreach ($lines as $line) {
            $centre = $this->findCentreOf($line);
            // Two lines of at least two values each, that no partial rule lies between, are two rows (a total over its parts), not one wrapped cell.
            $holdsValues = count(array_filter($line->runs, $this->isRunOfValues(...))) >= self::MIN_VALUES_OF_A_ROW;
            $isCutByARule = array_any($partialRules, static fn(array $rule): bool => $rule['height'] > $previousCentre && $rule['height'] < $centre);
            $rowHoldsValues = $rowHoldsValues && !$isCutByARule;
            $furtherRows += $holdsValues && $rowHoldsValues ? 1 : 0;
            $rowHoldsValues = $rowHoldsValues || $holdsValues;
            $previousCentre = $centre;

            foreach ($this->findPlacesOfRuns($line, $grid, $isHeader) as [$run, $first, $span]) {
                $row = $this->findRowOf($partialRules, $centre, $first) * self::MAX_ROWS_IN_A_STRETCH + $furtherRows;
                $rows[$row][$first] = $this->joinRunIntoCell($rows[$row][$first] ?? null, $run, $first, $span, $grid);
            }
        }

        ksort($rows);

        return array_values($rows);
    }

    /**
     * @param list<array{height: float, firstColumn: int}> $partialRules from top to bottom
     *
     * @return int the number of the row that the partial rules cut the stretch into at this height, for a text in this column
     */
    private function findRowOf(array $partialRules, float $centre, int $firstColumn): int
    {
        $row = 0;

        foreach ($partialRules as $ruleIndex => $rule) {
            $row = $rule['height'] < $centre && $rule['firstColumn'] <= $firstColumn ? $ruleIndex + 1 : $row;
        }

        return $row;
    }

    /**
     * @return list<array{LayoutRun, int, int}> each run of the line with the first column it stands in and the number of columns it spans
     */
    private function findPlacesOfRuns(LayoutLine $line, AmountGrid $grid, bool $isHeader): array
    {
        $spans = array_map(fn(LayoutRun $run): array => $this->findSpanAt($this->findColumnOf($run, $grid), $line, $grid), $line->runs);
        $runsPerSpan = array_count_values(array_column($spans, 0));
        $places = [];

        foreach ($line->runs as $index => $run) {
            // Alone between drawn borders, a text is a title over them; texts side by side keep their columns.
            [$first, $span] = $runsPerSpan[$spans[$index][0]] === 1 ? $spans[$index] : [$this->findColumnOf($run, $grid), 1];
            [$first, $span] = ($isHeader ? $this->findSpanAcrossGutters($run, $grid) : null) ?? [$first, $span];
            $places[] = [$run, $first, $span];
        }

        return $places;
    }

    /**
     * @param array{run: LayoutRun, span: int, last: LayoutRun}|null $cell the cell so far
     *
     * @return array{run: LayoutRun, span: int, last: LayoutRun}
     */
    private function joinRunIntoCell(?array $cell, LayoutRun $run, int $first, int $span, AmountGrid $grid): array
    {
        $isBrokenInsideAWord = $cell !== null && $this->isBrokenInsideAWord($cell['last'], $run, $grid->columns[$first + $span - 1]['right']);

        return [
            'run' => $cell === null ? $run : $this->header->joinLines($cell['run'], $run, $isBrokenInsideAWord),
            'span' => max($span, $cell['span'] ?? 1),
            'last' => $run,
        ];
    }

    /**
     * Whether the PDF broke a number at the edge of its cell, so the next line goes on without a space: two lines of
     * nothing but digits and commas, with a comma in them (the numbers of notes), are one list; else the line above
     * fills the cell up to less than 1.4 letters, ends in a number with a slash ("2014-116/2") and the next one goes on
     * with digits. A broken word is not recognised: a word that fills the line to the edge looks the same whether it is
     * whole or cut, whatever the language, and a word list would only fit one. Such a word keeps a space.
     */
    private function isBrokenInsideAWord(LayoutRun $lineAbove, LayoutRun $next, float $rightEdgeOfTheCell): bool
    {
        if (preg_match(self::NOTE_NUMBERS_PATTERN, $lineAbove->text) === 1 && preg_match(self::NOTE_NUMBERS_PATTERN, $next->text) === 1 && str_contains($lineAbove->text . $next->text, ',')) {
            return true;
        }

        $letterWidth = ($lineAbove->right - $lineAbove->left) / max(1, mb_strlen($lineAbove->text));

        if ($rightEdgeOfTheCell - $lineAbove->right > self::MAX_ROOM_LEFT_IN_THE_LINE_IN_LETTERS * $letterWidth) {
            return false;
        }

        $firstWord = (string) strtok($next->text, ' ');

        return preg_match('~\d/\d*$~', $lineAbove->text) === 1 && preg_match('~^\d[\d/-]*$~', $firstWord) === 1;
    }

    private function isRunOfValues(LayoutRun $run): bool
    {
        $words = array_filter(explode(' ', FootnoteMarker::strip($run->text)), static fn(string $word): bool => $word !== '');

        return $words !== [] && array_all($words, AmountPages::isValue(...));
    }

    private function findColumnOf(LayoutRun $run, AmountGrid $grid): int
    {
        $middle = ($run->left + $run->right) / 2;
        $column = array_find_key($grid->columns, static fn(array $column): bool => $middle <= $column['right']);

        return $column ?? count($grid->columns) - 1;
    }

    /**
     * @return ?array{int, int} the first column and the number of columns of a title that starts at the left edge of a
     *                          part of a column that GridGutters split and reaches into the next part; null for any other text
     */
    private function findSpanAcrossGutters(LayoutRun $run, AmountGrid $grid): ?array
    {
        $first = array_find_key($grid->columns, static fn(array $column): bool => $run->left < $column['right']) ?? count($grid->columns) - 1;
        $last = $first;

        // A label set right-aligned over the last part is no title of all.
        if ($run->left - $grid->columns[$first]['left'] > self::MAX_OFFSET_OF_A_TITLE_FROM_THE_COLUMN_EDGE) {
            return null;
        }

        while (in_array($last, $grid->gutterBorders, true) && $run->right > $grid->columns[$last + 1]['left']) {
            ++$last;
        }

        // A text that reaches the right edge of the column is right-aligned over its values (or fills the column), no title of the parts.
        if ($last === $first || $grid->columns[$last]['right'] - $run->right <= self::MAX_OFFSET_OF_A_TITLE_FROM_THE_COLUMN_EDGE) {
            return null;
        }

        return [$first, $last - $first + 1];
    }

    /**
     * @return array{int, int} the first of the columns that no drawn border separates from the column at this height, and
     *                         how many they are
     */
    private function findSpanAt(int $column, LayoutLine $line, AmountGrid $grid): array
    {
        $height = $this->findCentreOf($line);
        $first = $column;
        $last = $column;

        while ($first > 0 && !$grid->isBorderDrawn($first - 1, $height)) {
            --$first;
        }

        while ($last < count($grid->columns) - 1 && !$grid->isBorderDrawn($last, $height)) {
            ++$last;
        }

        return [$first, $last - $first + 1];
    }

    /**
     * @return list<bool> for every border between two columns whether it is drawn at the height of the line
     */
    private function findDrawnBorders(LayoutLine $line, AmountGrid $grid): array
    {
        return array_map(fn(int $column): bool => $grid->isBorderDrawn($column, $this->findCentreOf($line)), array_keys($grid->borders));
    }

    private function findCentreOf(LayoutLine $line): float
    {
        return $line->top + $line->height / 2;
    }

    /**
     * Whether the first line is a title of the box that the table stands in ("Investitionsrechnung" above the header), no
     * row of it: it stands alone in the first column and a header follows.
     *
     * @param non-empty-list<LayoutLine> $lines
     */
    private function isTitleAboveTheHeader(array $lines, AmountGrid $grid): bool
    {
        return count($lines) > 1 && $this->isTitleOfAGroup($lines[0], $grid) && $this->findLinesOfAHeader(array_slice($lines, 1), $grid) !== [];
    }

    /**
     * The leading lines (at most four) that are lines of labels, when they look like a header: a bold run, a
     * smaller type than the lines below them or two labels that start with a year.
     *
     * @param list<LayoutLine> $lines
     *
     * @return array<int, true> the indexes of the lines
     */
    private function findLinesOfAHeader(array $lines, AmountGrid $grid): array
    {
        $count = 0;

        while ($count < count($lines) && $count < self::MAX_HEADER_ROWS + 1
            && $this->isLineOfLabels($lines[$count]) && !$this->isTitleOfAGroup($lines[$count], $grid)) {
            ++$count;
        }

        $header = array_slice($lines, 0, $count);
        $body = array_slice($lines, $count);

        if ($header === [] || $body === []) {
            return [];
        }

        $bodyFontSize = min(array_map(static fn(LayoutLine $line): float => $line->fontSize, $body));
        $isLookingLikeAHeader = array_any($header, static fn(LayoutLine $line): bool => array_any($line->runs, static fn(LayoutRun $run): bool => $run->bold))
            || max(array_map(static fn(LayoutLine $line): float => $line->fontSize, $header)) < $bodyFontSize
            || count(array_filter(array_merge(...array_map(static fn(LayoutLine $line): array => $line->runs, $header)), static fn(LayoutRun $run): bool => preg_match(self::YEAR_PATTERN, $run->text) === 1)) >= self::MIN_LABELS_WITH_A_YEAR;

        if (!$isLookingLikeAHeader) {
            return [];
        }

        // The first row of the body can stand among the lines of labels: a row of text ("Grundstücke | keine Abschreibung",
        // set like the rows below it) or the first line of a label that wraps ("Hochbau | Muttenz, ..." above its values).
        $pitchOfTheBody = $this->findUsualPitch($body);
        $lineBelow = $body[0];

        while ($header !== [] && $pitchOfTheBody !== null && !$this->isLineWithAYear(end($header))) {
            $pitch = $this->findCentreOf($lineBelow) - $this->findCentreOf(end($header));
            $isWrapped = $pitch < self::MAX_SHARE_OF_THE_PITCH_OF_A_WRAPPED_LINE * $pitchOfTheBody;
            $isRow = !$this->isLineOfAHeader(end($header), $bodyFontSize) && $pitch <= self::MAX_SHARE_OF_THE_PITCH_OF_A_ROW * $pitchOfTheBody;

            if (!$isWrapped && !$isRow) {
                break;
            }

            $lineBelow = array_pop($header);
        }

        return array_fill_keys(array_keys($header), true);
    }

    /**
     * Whether this line looks like a line of a header on its own: bold, smaller than the body or with a year.
     */
    private function isLineOfAHeader(LayoutLine $line, float $bodyFontSize): bool
    {
        return array_any($line->runs, static fn(LayoutRun $run): bool => $run->bold || preg_match(self::YEAR_PATTERN, $run->text) === 1)
            || $line->fontSize < $bodyFontSize;
    }

    private function isLineWithAYear(LayoutLine $line): bool
    {
        return array_any($line->runs, static fn(LayoutRun $run): bool => preg_match(self::YEAR_PATTERN, $run->text) === 1);
    }

    /**
     * @param list<LayoutLine> $lines
     *
     * @return ?float the median distance between the lines, null when there are fewer than three
     */
    private function findUsualPitch(array $lines): ?float
    {
        if (count($lines) < 3) {
            return null;
        }

        $pitches = [];

        foreach (array_slice($lines, 1) as $index => $line) {
            $pitches[] = $this->findCentreOf($line) - $this->findCentreOf($lines[$index]);
        }

        sort($pitches);

        return $pitches[intdiv(count($pitches), 2)];
    }

    private function isTitleOfAGroup(LayoutLine $line, AmountGrid $grid): bool
    {
        return count($line->runs) === 1 && $this->findColumnOf($line->runs[0], $grid) === 0;
    }

    private function isLineOfLabels(LayoutLine $line): bool
    {
        return $line->runs !== [] && array_all($line->runs, fn(LayoutRun $run): bool => (!$this->header->isValue($run->text) && ($run->bold || preg_match(self::LABEL_PATTERN, $run->text) === 1)) || preg_match(self::YEAR_ONLY_PATTERN, $run->text) === 1);
    }

    private function endsInAHyphen(LayoutLine $line): bool
    {
        return array_any($line->runs, static fn(LayoutRun $run): bool => str_ends_with($run->text, '-'));
    }

    private function isBold(LayoutLine $line): bool
    {
        return $line->runs !== [] && array_all($line->runs, static fn(LayoutRun $run): bool => $run->bold);
    }

    /**
     * @param list<GridRow> $rows
     *
     * @return non-empty-list<non-empty-list<TableCell>>
     */
    private function buildCells(array $rows, int $headerRows, int $columnCount): array
    {
        $alignments = $this->findAlignments(array_slice($rows, $headerRows), $columnCount);
        $cells = [];

        foreach ($rows as $index => $row) {
            $cells[] = array_map(
                fn(int $column): TableCell => $this->buildCell($row[$column] ?? null, $alignments[$column] ?? CellAlignment::Left, $index < $headerRows, $this->countEmptyColumnsFrom($row, $column, $columnCount)),
                range(0, max(0, $columnCount - 1)),
            );
        }

        \assert($cells !== []);

        return $cells;
    }

    /**
     * @param list<GridRow> $bodyRows
     *
     * @return list<CellAlignment> per column: right when its filled cells are values and marks of a missing value
     */
    private function findAlignments(array $bodyRows, int $columnCount): array
    {
        return array_map(function (int $column) use ($bodyRows): CellAlignment {
            $texts = array_map(static fn(array $row): ?string => isset($row[$column]) ? $row[$column]['run']->text : null, $bodyRows);
            $texts = array_filter($texts, static fn(?string $text): bool => $text !== null);
            $holdsValues = $texts !== [] && array_all($texts, fn(string $text): bool => $this->header->isValue($text)
                || MissingValueMark::matches($text) || MissingValueMark::isBoundOfAPercentage($text));

            return $holdsValues ? CellAlignment::Right : CellAlignment::Left;
        }, range(0, $columnCount - 1));
    }

    /**
     * @param GridRow $row
     *
     * @return int how many columns from this one on (itself included) a cell may span: up to the next column that holds a text
     */
    private function countEmptyColumnsFrom(array $row, int $column, int $columnCount): int
    {
        $span = 1;

        while ($column + $span < $columnCount && !isset($row[$column + $span])) {
            ++$span;
        }

        return $span;
    }

    /**
     * @param array{run: LayoutRun, span: int}|null $cell
     * @param int                                   $room how many columns the cell may span without covering a text (a title
     *                                                   across a gutter can reach over the text of another run of its row)
     */
    private function buildCell(?array $cell, CellAlignment $alignment, bool $isHeader, int $room): TableCell
    {
        if ($cell === null) {
            return new TableCell('', $alignment);
        }

        $run = $cell['run'];

        return new TableCell($run->text, $alignment, $run->bold, $run->italic, spans: CellEmphasis::spansOf($run), colspan: $isHeader ? min($cell['span'], $room) : 1);
    }
}
