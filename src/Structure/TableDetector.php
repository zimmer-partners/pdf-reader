<?php

declare(strict_types=1);

namespace PdfReader\Structure;

use PdfReader\Document\CellAlignment;
use PdfReader\Layout\LayoutLine;
use PdfReader\Layout\EmphasisPart;
use PdfReader\Layout\LayoutRun;
use PdfReader\Document\TableRow;
use PdfReader\Document\TextBlock;

/**
 * Turns runs of tabular lines into tables (TableBuilder decides about columns and cells).
 *
 * A candidate starts with a tabular line (TableLine::isTabular), or with a label that wraps above the tabular line with
 * its amount, and takes the lines below it on the same page while
 * each is at most three line pitches below the line before (a blank gap of up to two lines, as between the groups of a
 * cost table). Besides tabular lines it takes continuation lines (a single segment at most 1.4 line pitches below the
 * line before, at the left edge of a later column, or of the first column when it goes on with the label above: the
 * next line of a wrapped cell) and label rows (a single segment at the left edge of a first column, such as a group
 * title). A label row stays only when a tabular row follows and it is bold, or short and without a sentence end; two
 * label rows in a row end the candidate. Label rows at the end of a candidate are given back: they are the text after
 * the table. A table also
 * ends before what TableEnd finds: a footnote, a heading or the header of another table. A list of numbered notes is
 * no table (TableEnd::isAListOfNotes()). A table never
 * continues over a page break (known limit: it becomes two tables).
 *
 * When the builder refuses a candidate, the next line starts a new one: a stray line on top must not hide the table
 * below it. A table that starts inside a refused candidate needs a column of amounts, because text set in columns or the
 * captions of a figure line up like a table of short cells (known limit: a table without amounts below a stray line
 * stays text).
 *
 * Runs after FootnoteExtractor (markers in cells are numbered already) and before VectorFigureStage, ListDetector and
 * ParagraphBuilder, which only see the lines that are no table. TableOfContentsDetector has taken the dot leader lines
 * before. A table keeps the box of its lines (FlowItem::bounds()).
 */
final class TableDetector implements OrderedStage
{
    private const MAX_ROW_DISTANCE_IN_LINE_PITCHES = 3.0;
    private const MAX_CONTINUATION_DISTANCE_IN_LINE_PITCHES = 1.4;
    /** A wrapped line sits closer to its row than the next row does (measured: 0.72 to 0.90 of the row pitch). */
    private const MAX_SHARE_OF_THE_ROW_PITCH_FOR_A_CONTINUATION = 0.95;
    /**
     * Below a row that starts with a code the wrapped line is indented to the text after the code, which is evidence
     * enough to allow the full row pitch (bl-afp page 179: both are 15 pixels).
     */
    private const MAX_SHARE_OF_THE_ROW_PITCH_FOR_A_CONTINUATION_BELOW_A_CODE = 1.05;
    private const MAX_CONTINUATION_LINES = 2;
    private const BARE_NUMBER_PATTERN = '/^\d+$/';
    /** The space between a code and the label text, in characters. */
    private const CHARACTERS_OF_THE_SPACE_AFTER_A_CODE = 1;
    /**
     * pdftohtml often delivers the code and the label as one fragment, so the left edge of the label text is estimated
     * by the share of characters; a measured edge is off by up to 5 px, so the estimate gets twice the tolerance.
     */
    private const ESTIMATED_EDGE_TOLERANCE_FACTOR = 2.0;
    /** Characters; the longest group title of the measured cost tables has 59. */
    private const MAX_GROUP_TITLE_LENGTH = 70;

    private readonly TableEnd $tableEnd;

    public function __construct(private readonly TableBuilder $builder)
    {
        $this->tableEnd = new TableEnd($builder);
    }

    /**
     * Its tables carry their box (VectorFigureStage) and the lines of a table never become list items or paragraphs.
     */
    public function runsAfter(): array
    {
        return [FootnoteExtractor::class, TableOfContentsDetector::class];
    }

    public function runsBefore(): array
    {
        return [VectorFigureStage::class, ListDetector::class, ParagraphBuilder::class];
    }

    public function apply(StructureDraft $draft): StructureDraft
    {
        $pitches = LinePitches::of($draft);
        $items = $draft->items;
        $count = count($items);

        /** @var array<int, array{int, FlowItem}> $tablesByFirstPosition first position => last position and the table */
        $tablesByFirstPosition = [];
        $position = 0;
        $refusedUntil = -1;

        while ($position < $count) {
            $line = $items[$position]->line;

            if ($line === null || !(TableLine::isTabular($line) || $this->isLabelWrappingAboveATabularLine($items, $position, $pitches))) {
                ++$position;
                continue;
            }

            [$lines, $rows] = $this->tableAt($items, $position, $pitches, $position <= $refusedUntil);
            $lastPosition = $lines[array_key_last($lines)]->position;

            if ($rows === null) {
                // A stray line on top can spoil the columns of the table below it: try again from the next line. A
                // candidate never leaves its page, so the retries cost at most the square of the lines of one page.
                $refusedUntil = max($refusedUntil, $lastPosition);
                ++$position;
                continue;
            }

            $first = $items[$position];
            $tablesByFirstPosition[$position] = [$lastPosition, FlowItem::ofBlock(TextBlock::table($rows), $first->pageIndex, $first->pageHeight, $this->boundsOf($lines), $first->printedPage)];
            $position = $lastPosition + 1;
        }

        if ($tablesByFirstPosition === []) {
            return $draft;
        }

        $kept = [];
        $skipUntil = -1;
        foreach ($items as $itemPosition => $item) {
            if ($itemPosition <= $skipUntil) {
                continue;
            }

            if (isset($tablesByFirstPosition[$itemPosition])) {
                [$skipUntil, $table] = $tablesByFirstPosition[$itemPosition];
                $kept[] = $table;
                continue;
            }

            $kept[] = $item;
        }

        return $draft->withItems($kept);
    }

    /**
     * The first line of a label whose amount stands on its last line: a single segment right above a tabular line, at
     * the left edge of its label, going on there. It starts the candidate; TableBuilder joins the two.
     *
     * @param list<FlowItem> $items
     */
    private function isLabelWrappingAboveATabularLine(array $items, int $position, LinePitches $pitches): bool
    {
        $item = $items[$position];
        $next = $items[$position + 1] ?? null;

        if ($item->line === null || $next?->line === null || $next->pageIndex !== $item->pageIndex || !TableLine::isTabular($next->line)) {
            return false;
        }

        $segments = TableLine::segmentsOf($item->line);
        $nextLabel = TableLine::segmentsOf($next->line)[0];
        $distance = $next->line->top - $item->line->top;

        return count($segments) === 1
            && $distance > 0.0 && $distance <= self::MAX_CONTINUATION_DISTANCE_IN_LINE_PITCHES * $pitches->pitchFor($next)
            && abs($segments[0]->left - $nextLabel->left) <= TableBuilder::ANCHOR_TOLERANCE
            && TableLine::wrapsOnto($segments[0]->text, $nextLabel->text);
    }

    /**
     * The box around the lines of the table, so that VectorFigureStage can tell a table from the drawing around it.
     * The list is never empty: a candidate starts with the tabular line at its position.
     *
     * @param non-empty-list<TableLine> $lines
     */
    private function boundsOf(array $lines): FlowBounds
    {
        return FlowBounds::around(array_values(array_filter(array_map(static fn(TableLine $line) => $line->item->line, $lines))));
    }

    /**
     * @param non-empty-list<TableRow> $rows
     */
    private function hasAColumnOfAmounts(array $rows): bool
    {
        foreach ($rows[0]->cells as $cell) {
            if ($cell->alignment === CellAlignment::Right) {
                return true;
            }
        }

        return false;
    }

    /**
     * The candidate at a position and its rows. A candidate that takes lines for labels that wrap below their rows and
     * is refused is tried again without them: the lines that rule adds must never cost a table. Only then is the full
     * candidate built with the columns of single cells; the shortened one never is.
     *
     * @param list<FlowItem> $items
     * @param bool           $isInsideARefusedCandidate the layout is doubtful (text in columns, captions of a figure): a
     *                                                  table found there must have a column of amounts
     *
     * @return array{non-empty-list<TableLine>, ?non-empty-list<TableRow>} the lines and the rows, null when refused
     */
    private function tableAt(array $items, int $position, LinePitches $pitches, bool $isInsideARefusedCandidate): array
    {
        $lines = $this->candidateAt($items, $position, $pitches, true);
        $rows = $this->acceptedRows($this->builder->build($lines), $isInsideARefusedCandidate);

        if ($rows !== null) {
            return [$lines, $rows];
        }

        $linesWithoutWraps = $this->candidateAt($items, $position, $pitches, false);

        if ($this->kindsOf($linesWithoutWraps) !== $this->kindsOf($lines)) {
            $rowsWithoutWraps = $this->acceptedRows($this->builder->build($linesWithoutWraps), $isInsideARefusedCandidate);

            if ($rowsWithoutWraps !== null) {
                return [$linesWithoutWraps, $rowsWithoutWraps];
            }
        }

        if ($this->isCutAtAWrappedLabel($items, $lines, $pitches)) {
            return [$lines, null];
        }

        return [$lines, $this->acceptedRows($this->builder->buildWithSparseColumns($lines), $isInsideARefusedCandidate)];
    }

    /**
     * Whether the last row of the candidate wraps below it and more rows follow: the candidate was cut there (only the
     * rows below tell the wrapped label apart), and a column of one cell would seal the stump off as a table of its own.
     *
     * @param list<FlowItem>            $items
     * @param non-empty-list<TableLine> $lines
     */
    private function isCutAtAWrappedLabel(array $items, array $lines, LinePitches $pitches): bool
    {
        $row = $lines[array_key_last($lines)];
        [$wrap, $below] = array_slice($items, $row->position + 1, 2) + [null, null];

        if ($row->item->line === null || $wrap?->line === null || $below?->line === null
            || $wrap->pageIndex !== $row->item->pageIndex || $below->pageIndex !== $row->item->pageIndex) {
            return false;
        }

        $segments = TableLine::segmentsOf($wrap->line);
        $distance = $wrap->line->top - $row->item->line->top;

        return count($segments) === 1
            && $distance > 0.0 && $distance <= self::MAX_CONTINUATION_DISTANCE_IN_LINE_PITCHES * $pitches->pitchFor($wrap)
            && abs($segments[0]->left - $row->segments[0]->left) <= TableBuilder::ANCHOR_TOLERANCE
            && $segments[0]->bold === $row->segments[0]->bold
            && $below->line->top - $wrap->line->top <= self::MAX_ROW_DISTANCE_IN_LINE_PITCHES * $pitches->pitchFor($below)
            && $this->isARowLike($row, TableLine::segmentsOf($below->line));
    }

    /**
     * A row of the same table: its label at the same edge and an amount that ends where an amount of the row ends (a
     * numbered note below a table has neither).
     *
     * @param non-empty-list<LayoutRun> $segments
     */
    private function isARowLike(TableLine $row, array $segments): bool
    {
        if (abs($segments[0]->left - $row->segments[0]->left) > TableBuilder::ANCHOR_TOLERANCE) {
            return false;
        }

        $amountsOfTheRow = array_filter(array_slice($row->segments, 1), static fn(LayoutRun $segment): bool => AmountText::isNumberWithoutLetters($segment->text));

        return array_any(array_slice($segments, 1), static fn(LayoutRun $segment): bool => AmountText::isNumberWithoutLetters($segment->text)
            && array_any($amountsOfTheRow, static fn(LayoutRun $amount): bool => abs($amount->right - $segment->right) <= TableBuilder::ANCHOR_TOLERANCE));
    }

    /**
     * @param non-empty-list<TableLine> $lines
     *
     * @return list<bool> for each line whether it is a continuation line
     */
    private function kindsOf(array $lines): array
    {
        return array_map(static fn(TableLine $line): bool => $line->isContinuation, $lines);
    }

    /**
     * @param ?non-empty-list<TableRow> $rows what the builder made of a candidate
     *
     * @return ?non-empty-list<TableRow> the rows, null when they are no table here
     */
    private function acceptedRows(?array $rows, bool $isInsideARefusedCandidate): ?array
    {
        if ($rows !== null && $isInsideARefusedCandidate && !$this->hasAColumnOfAmounts($rows)) {
            return null;
        }

        return $rows !== null && !$this->tableEnd->isAListOfNotes($rows) ? $rows : null;
    }

    /**
     * @param list<FlowItem> $items
     * @param bool           $withWrappedLabels whether a line below a row at the label text of that row is a continuation
     *
     * @return non-empty-list<TableLine>
     */
    private function candidateAt(array $items, int $position, LinePitches $pitches, bool $withWrappedLabels): array
    {
        $lines = [TableLine::row($position, $items[$position])];
        $lastKept = 0;
        $firstColumnLefts = [];
        $laterColumnLefts = [];
        $this->rememberLefts($lines[0], $firstColumnLefts, $laterColumnLefts);
        /** @var ?LayoutRun $openLabel a label row (with its continuation lines) that no tabular row has followed yet */
        $openLabel = null;

        for ($next = $position + 1, $count = count($items); $next < $count; ++$next) {
            $item = $items[$next];
            $previous = $lines[array_key_last($lines)]->item;

            if ($item->line === null || $previous->line === null || $item->pageIndex !== $previous->pageIndex) {
                break;
            }

            $distance = $item->line->top - $previous->line->top;
            $pitch = $pitches->pitchFor($item);

            if ($distance <= 0.0 || $distance > self::MAX_ROW_DISTANCE_IN_LINE_PITCHES * $pitch || $this->tableEnd->isAt($lines, $item, $pitches)) {
                break;
            }

            if ($withWrappedLabels && $openLabel === null && $this->isWrappedLabelWithTheRestOfAReference($item->line, $lines, $distance)) {
                $lines[] = TableLine::continuation($next, $item);
                $lastKept = $lastKept === array_key_last($lines) - 1 ? array_key_last($lines) : $lastKept;
                continue;
            }

            if (TableLine::isTabular($item->line)) {
                if ($openLabel !== null && !$this->isGroupTitle($openLabel)) {
                    break;
                }

                $openLabel = null;
                $lines[] = TableLine::row($next, $item);
                $lastKept = array_key_last($lines);
                $this->rememberLefts($lines[$lastKept], $firstColumnLefts, $laterColumnLefts);
                continue;
            }

            $segments = TableLine::segmentsOf($item->line);

            if (count($segments) !== 1) {
                break;
            }

            if ($this->isContinuationLine($segments[0], $lines, $distance, $pitch, $firstColumnLefts, $laterColumnLefts, $withWrappedLabels)) {
                $lines[] = TableLine::continuation($next, $item);

                if ($openLabel !== null) {
                    $openLabel = $this->labelGoingOn($openLabel, $segments[0]);
                }

                if ($lastKept === array_key_last($lines) - 1) {
                    $lastKept = array_key_last($lines);
                }
                continue;
            }

            // At most one label row before the next tabular row: two of them are text after the table.
            if ($openLabel === null && $this->isLabelRow($segments[0], $firstColumnLefts)) {
                $lines[] = TableLine::row($next, $item);
                $openLabel = $segments[0];
                continue;
            }

            break;
        }

        return array_slice($lines, 0, $lastKept + 1);
    }

    /**
     * The next line of a wrapped cell: close below the line before, at the left edge of a later column, or of the first
     * column when it goes on with the label above, or anywhere under a cell above that breaks a word with a hyphen.
     *
     * @param non-empty-list<TableLine> $lines the candidate so far
     * @param list<float>               $firstColumnLefts
     * @param list<float>               $laterColumnLefts
     * @param bool                      $withWrappedLabels whether a label that wraps below its row counts
     */
    private function isContinuationLine(LayoutRun $segment, array $lines, float $distance, float $pitch, array $firstColumnLefts, array $laterColumnLefts, bool $withWrappedLabels): bool
    {
        if ($distance > self::MAX_CONTINUATION_DISTANCE_IN_LINE_PITCHES * $pitch) {
            return false;
        }

        $above = $lines[array_key_last($lines)];

        foreach ($above->segments as $segmentAbove) {
            if (TableLine::goesOnWithTheHyphenatedWordOf($segmentAbove, $segment)) {
                return true;
            }
        }

        return $this->isNearOneOf($segment->left, $laterColumnLefts)
            || ($this->isNearOneOf($segment->left, $firstColumnLefts) && $this->continuesTheTextAbove($above, $segment->text))
            || ($withWrappedLabels && $this->wrapsBelowItsRow($segment, $lines, $distance));
    }

    /**
     * A label that wraps below its row: closer to the line above than rows are to each other, at the left edge of the
     * label text of its row, in the weight of that row (a bold line is a group title), with no value in it (a bare
     * number there is the end of the label, "ab" / "2023": a value stands in a column of its own; it is no wrap under
     * a row that starts with a number itself, the axis of a chart: "0,5" under "1,0"). Needs two
     * rows that follow each other to know the row pitch.
     *
     * @param non-empty-list<TableLine> $lines
     */
    private function wrapsBelowItsRow(LayoutRun $segment, array $lines, float $distance): bool
    {
        $rowPitch = $this->rowPitchOf($lines);
        $row = $this->lastRowOf($lines);

        return $rowPitch !== null
            && $row !== null
            && $distance <= $this->maxShareOfTheRowPitchBelow($row) * $rowPitch
            && (!AmountText::isNumberWithoutLetters($segment->text) || !AmountText::isNumberWithoutLetters($row->segments[0]->text))
            && preg_match(LabelCode::STARTS_A_ROW_PATTERN, $segment->text) !== 1
            && $segment->bold === $row->segments[0]->bold
            && $this->isAtTheLabelTextOf($row, $segment->left);
    }

    /**
     * The second line of a label whose footnote reference breaks too (bl-afp page 172: "1,10" stands as "1,1" in the
     * row and "0" on the wrapped line): the label rest as a wrapped label and a rest of the reference at the left edge
     * of the references of the row above. The rest of a column of values or a rest at another edge is a row.
     *
     * @param non-empty-list<TableLine> $lines
     */
    private function isWrappedLabelWithTheRestOfAReference(LayoutLine $line, array $lines, float $distance): bool
    {
        $segments = TableLine::segmentsOf($line);
        $row = $this->lastRowOf($lines);

        if (count($segments) !== 2 || $row === null) {
            return false;
        }

        $reference = $row->segments[array_key_last($row->segments)];

        return TableLine::isTheRestOfReferences($reference->text, $segments[1]->text)
            && abs($segments[1]->left - $reference->left) <= TableBuilder::ANCHOR_TOLERANCE
            && $this->wrapsBelowItsRow($segments[0], $lines, $distance);
    }

    private function maxShareOfTheRowPitchBelow(TableLine $row): float
    {
        return LabelCode::isIndicator($row->runsOf($row->segments[0])[0]->text)
            ? self::MAX_SHARE_OF_THE_ROW_PITCH_FOR_A_CONTINUATION_BELOW_A_CODE
            : self::MAX_SHARE_OF_THE_ROW_PITCH_FOR_A_CONTINUATION;
    }

    /**
     * The smallest top-to-top distance of two tabular rows that follow each other directly, null with fewer than two.
     * Pairs with a bold row do not count while others exist: the header lines of a table stand closer together than its
     * rows (bl-afp page 164: 15 against 19 to 20), and a total row is no evidence about the pitch either.
     *
     * @param non-empty-list<TableLine> $lines
     */
    private function rowPitchOf(array $lines): ?float
    {
        $pitch = null;
        $pitchWithoutBoldRows = null;

        for ($index = 1, $count = count($lines); $index < $count; ++$index) {
            $above = $lines[$index - 1];
            $line = $lines[$index];

            if ($above->isTabularRow() && $line->isTabularRow() && $above->item->line !== null && $line->item->line !== null) {
                $distance = $line->item->line->top - $above->item->line->top;
                $pitch = min($pitch ?? INF, $distance);

                if (!$this->isBold($above) && !$this->isBold($line)) {
                    $pitchWithoutBoldRows = min($pitchWithoutBoldRows ?? INF, $distance);
                }
            }
        }

        return $pitchWithoutBoldRows ?? $pitch;
    }

    private function isBold(TableLine $line): bool
    {
        return array_all($line->segments, static fn(LayoutRun $segment): bool => $segment->bold);
    }

    /**
     * The last tabular row, null when more than MAX_CONTINUATION_LINES lines follow it or another kind of line does.
     *
     * @param non-empty-list<TableLine> $lines
     */
    private function lastRowOf(array $lines): ?TableLine
    {
        for ($index = count($lines) - 1, $continuations = 0; $index >= 0; --$index, ++$continuations) {
            if ($lines[$index]->isTabularRow()) {
                return $continuations < self::MAX_CONTINUATION_LINES ? $lines[$index] : null;
            }

            if (!$lines[$index]->isContinuation) {
                return null;
            }
        }

        return null;
    }

    /**
     * Whether a left edge is that of the label text of a row: of its first segment, or of the second one when the first
     * is a bare number, or, when the first word is a code, of the word after it (its own run, or estimated inside a fragment that holds both).
     */
    private function isAtTheLabelTextOf(TableLine $row, float $left): bool
    {
        if (isset($row->segments[1]) && preg_match(self::BARE_NUMBER_PATTERN, $row->segments[0]->text) === 1) {
            return abs($left - $row->segments[1]->left) <= TableBuilder::ANCHOR_TOLERANCE;
        }

        $runs = $row->runsOf($row->segments[0]);
        $first = $runs[0];

        if (preg_match(LabelCode::LEADING_PATTERN, $first->text, $code) !== 1) {
            return abs($left - $row->segments[0]->left) <= TableBuilder::ANCHOR_TOLERANCE;
        }

        if (isset($runs[1]) && $first->text === $code[0]) {
            return abs($left - $runs[1]->left) <= TableBuilder::ANCHOR_TOLERANCE;
        }

        $estimate = $first->left + ($first->right - $first->left) * (mb_strlen($code[0]) + self::CHARACTERS_OF_THE_SPACE_AFTER_A_CODE) / mb_strlen($first->text);

        return abs($left - $estimate) <= self::ESTIMATED_EDGE_TOLERANCE_FACTOR * TableBuilder::ANCHOR_TOLERANCE;
    }

    /**
     * A row of its own with a single segment at the left edge of the first column, such as a group title.
     *
     * @param list<float> $firstColumnLefts
     */
    private function isLabelRow(LayoutRun $segment, array $firstColumnLefts): bool
    {
        return $this->isNearOneOf($segment->left, $firstColumnLefts);
    }

    /**
     * A label row inside a table titles the rows below it: it is bold, or short and without a sentence end. A paragraph
     * between two groups of rows, or a sentence that introduces them ("Nachstehend sind ... aufgeführt:"), is text.
     */
    private function isGroupTitle(LayoutRun $label): bool
    {
        return $label->bold || (mb_strlen($label->text) <= self::MAX_GROUP_TITLE_LENGTH && !SentenceEnd::isAt($label->text));
    }

    private function labelGoingOn(LayoutRun $label, LayoutRun $continuation): LayoutRun
    {
        $text = $label->text . ' ' . $continuation->text;

        return new LayoutRun(
            $text,
            min($label->left, $continuation->left),
            max($label->right, $continuation->right),
            $label->bold && $continuation->bold,
            $label->italic && $continuation->italic,
            parts: EmphasisPart::joined(EmphasisPart::partsOf($label), EmphasisPart::partsOf($continuation), $text) ?? [],
        );
    }

    /**
     * A line in the first column continues the label above it when that ends in a hyphenated word or the line starts
     * in lower case ("Projektierung ... (ohne bau-" / "liche Massnahmen)"); otherwise it is a row of its own.
     */
    private function continuesTheTextAbove(TableLine $above, string $text): bool
    {
        return preg_match('/\p{L}-$/u', $above->segments[0]->text) === 1 || preg_match('/^\p{Ll}/u', $text) === 1;
    }

    /**
     * @param list<float> $firstColumnLefts
     * @param list<float> $laterColumnLefts
     */
    private function rememberLefts(TableLine $line, array &$firstColumnLefts, array &$laterColumnLefts): void
    {
        foreach ($line->segments as $index => $segment) {
            if ($index === 0) {
                $firstColumnLefts[] = $segment->left;
            } else {
                $laterColumnLefts[] = $segment->left;
            }
        }
    }

    /**
     * @param list<float> $lefts
     */
    private function isNearOneOf(float $left, array $lefts): bool
    {
        foreach ($lefts as $candidate) {
            if (abs($left - $candidate) <= TableBuilder::ANCHOR_TOLERANCE) {
                return true;
            }
        }

        return false;
    }
}
