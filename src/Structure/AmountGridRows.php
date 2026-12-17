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
    /** A grid of one row says nothing about its columns. */
    private const int MIN_ROWS = 2;

    /** The line above a break inside a word fills its cell up to this many letters. */
    private const float MAX_ROOM_LEFT_IN_THE_LINE_IN_LETTERS = 1.4;

    /** A single word of fewer letters that fills a cell is a whole word. */
    private const int MIN_LETTERS_OF_A_WORD_BROKEN_AT_THE_EDGE = 8;

    /** Words that start a new line of a cell as words of their own (German). */
    private const array FUNCTION_WORDS = [
        'und', 'oder', 'sowie', 'bzw', 'der', 'die', 'das', 'des', 'dem', 'den', 'von', 'vom', 'für', 'fuer', 'mit', 'bei',
        'zur', 'zum', 'zu', 'im', 'in', 'am', 'an', 'auf', 'aus', 'nach', 'über', 'unter', 'gemäss', 'ab', 'bis', 'als', 'ist', 'wird', 'nicht',
    ];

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
            foreach ($regions as $region) {
                if ($region->kind === RegionKind::AmountGrid && $region->amountGrid !== null) {
                    $positions = RegionLines::findPositionsInRegion($draft->items, $positionsByPage[$pageIndex] ?? [], $region);
                    $table = $positions === [] ? null : $this->readTable($draft->items, $positions, $region->amountGrid);

                    if ($table !== null) {
                        $tables[] = $table;
                    }
                }
            }
        }

        return $tables;
    }

    /**
     * @param list<FlowItem>      $items
     * @param non-empty-list<int> $positions
     *
     * @return array{first: int, last: int, lines: non-empty-list<LayoutLine>, cells: non-empty-list<non-empty-list<TableCell>>, headerRows: int}|null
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
            $rowsOfStretch = $this->readRowsOfStretch($stretch, $partialRules, $grid);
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

        foreach ($lines as $index => $line) {
            $band = count(array_filter($fullRules, fn(float $height): bool => $height < $this->findCentreOf($line)));
            $previous = $lines[$index - 1] ?? null;
            $startsStretch = $previous === null || $band !== $previousBand
                || $this->findDrawnBorders($previous, $grid) !== $this->findDrawnBorders($line, $grid)
                || ($band === 0 && $this->isBold($previous) && (!$this->isBold($line) || !$this->endsInAHyphen($previous)))
                || (isset($headerLines[$index], $headerLines[$index - 1]) && !$this->endsInAHyphen($previous));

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
     * @param non-empty-list<LayoutLine>                     $lines
     * @param list<array{height: float, firstColumn: int}> $partialRules from top to bottom
     *
     * @return list<GridRow> the rows that the partial rules cut the stretch into
     */
    private function readRowsOfStretch(array $lines, array $partialRules, AmountGrid $grid): array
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

            $spans = array_map(fn(LayoutRun $run): array => $this->findSpanAt($this->findColumnOf($run, $grid), $line, $grid), $line->runs);
            $runsPerSpan = array_count_values(array_column($spans, 0));

            foreach ($line->runs as $index => $run) {
                // Alone between drawn borders, a text is a title over them; texts side by side keep their columns.
                [$first, $span] = $runsPerSpan[$spans[$index][0]] === 1 ? $spans[$index] : [$this->findColumnOf($run, $grid), 1];
                $row = 0;

                foreach ($partialRules as $ruleIndex => $rule) {
                    $row = $rule['height'] < $centre && $rule['firstColumn'] <= $first ? $ruleIndex + 1 : $row;
                }

                $row = $row * self::MAX_ROWS_IN_A_STRETCH + $furtherRows;
                $cell = $rows[$row][$first] ?? null;
                $isBrokenInsideAWord = $cell !== null && $this->isBrokenInsideAWord($cell['last'], $run, $grid->columns[$first + $span - 1]['right']);
                $rows[$row][$first] = [
                    'run' => $cell === null ? $run : $this->header->joinLines($cell['run'], $run, $isBrokenInsideAWord),
                    'span' => max($span, $cell['span'] ?? 1),
                    'last' => $run,
                ];
            }
        }

        ksort($rows);

        return array_values($rows);
    }

    /**
     * Whether the PDF broke a number or a word at the edge of its cell, so the next line goes on without a space: two lines of
     * nothing but digits and commas, with a comma in them (the numbers of notes), are one list; else the
     * line above fills the cell up to less than 1.4 letters, and either it ends in a number with a slash ("2014-116/2")
     * and the next one goes on with digits, or it is one word of 8 letters or more and the next line goes on with a
     * lower-case word that is no function word ("Volkswirtsc" + "hafts-"). A cell is broken at word gaps otherwise; a
     * word at the end of the line that merely fills the cell cannot be told from the start of a longer one.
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

        if (preg_match('~\d/\d*$~', $lineAbove->text) === 1) {
            return preg_match('~^\d[\d/-]*$~', $firstWord) === 1;
        }

        return preg_match('/^\p{L}{' . self::MIN_LETTERS_OF_A_WORD_BROKEN_AT_THE_EDGE . ',}$/u', $lineAbove->text) === 1
            && preg_match('/^\p{Ll}/u', $firstWord) === 1
            && !in_array(rtrim($firstWord, '.,;:'), self::FUNCTION_WORDS, true);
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

        $isLookingLikeAHeader = array_any($header, static fn(LayoutLine $line): bool => array_any($line->runs, static fn(LayoutRun $run): bool => $run->bold))
            || max(array_map(static fn(LayoutLine $line): float => $line->fontSize, $header)) < min(array_map(static fn(LayoutLine $line): float => $line->fontSize, $body))
            || count(array_filter(array_merge(...array_map(static fn(LayoutLine $line): array => $line->runs, $header)), static fn(LayoutRun $run): bool => preg_match(self::YEAR_PATTERN, $run->text) === 1)) >= self::MIN_LABELS_WITH_A_YEAR;

        return $isLookingLikeAHeader ? array_fill_keys(array_keys($header), true) : [];
    }

    private function isTitleOfAGroup(LayoutLine $line, AmountGrid $grid): bool
    {
        return count($line->runs) === 1 && $this->findColumnOf($line->runs[0], $grid) === 0;
    }

    private function isLineOfLabels(LayoutLine $line): bool
    {
        return $line->runs !== [] && array_all($line->runs, fn(LayoutRun $run): bool => !$this->header->isValue($run->text) && preg_match(self::LABEL_PATTERN, $run->text) === 1);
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
                fn(int $column): TableCell => $this->buildCell($row[$column] ?? null, $alignments[$column] ?? CellAlignment::Left, $index < $headerRows),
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
     * @param array{run: LayoutRun, span: int}|null $cell
     */
    private function buildCell(?array $cell, CellAlignment $alignment, bool $isHeader): TableCell
    {
        if ($cell === null) {
            return new TableCell('', $alignment);
        }

        $run = $cell['run'];

        return new TableCell($run->text, $alignment, $run->bold, $run->italic, spans: CellEmphasis::spansOf($run), colspan: $isHeader ? $cell['span'] : 1);
    }
}
