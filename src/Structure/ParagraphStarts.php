<?php

declare(strict_types=1);

namespace PdfReader\Structure;

use PdfReader\Layout\LayoutLine;
use PdfReader\Layout\LayoutRun;

/**
 * Says which lines of the flow start a paragraph, and measures the usual width of a line of a page. The one definition of
 * the signs of a paragraph start: ParagraphBuilder builds the paragraphs with it, and MarginGlossExtractor looks for the
 * paragraph a gloss stands beside with it, so that a note never tears a paragraph that the builder keeps whole.
 *
 * A line starts a paragraph when it follows a block, when it is quoted differently from the line above, or by the signs of
 * the layout: a bullet, a raised clause number, a numbered item after a sentence end or indented, a blank line, a short
 * line that ends a sentence, a style change over a page break or into the next column of a page, a row of far apart runs
 * that ends in a number (an entry of a list of contents or a row of an unread table is complete with its number; the rest
 * of its wrapped label and the code that stands a little below its name stay with it).
 *
 * @internal Helper of the structure stages, not part of the public API.
 */
final class ParagraphStarts
{
    /** From this many numbers in a row ("3", "4") a series of notes goes on at the next number, whatever the line above looks like. */
    private const int MIN_NOTES_BEFORE_THE_NEXT_NUMBER_NEEDS_NO_OTHER_SIGN = 2;
    private const BULLET_START_PATTERN = '/^(?:[a-z]\)|[•–-])\s+\S/u';
    private const NUMERAL_START_PATTERN = '/^\d{1,2}[.)]\s+\S/u';
    private const SHORT_LINE_SHARE_OF_USUAL_WIDTH = 0.85;
    private const USUAL_WIDTH_PERCENTILE = 0.9;
    /** Runs of a line are columns, not words of a sentence, when they stand this far apart (justified text has no gap that wide). */
    private const COLUMN_GAP_IN_FONT_SIZES = 3.0;
    /** Code (or label), name and number of an entry: a line with fewer runs is a label with a number, not a row. */
    private const MIN_RUNS_OF_A_ROW_WITH_A_NUMBER = 3;
    /** How many lines below a row are searched for the next row that gives the pitch of the rows (a label wraps onto up to two lines). */
    private const LINES_LOOKED_AHEAD_FOR_A_ROW = 3;
    /** Cells of a line that is a row of a table, not a wrapped label with a legend. */
    private const MIN_SEGMENTS_OF_A_ROW = 3;
    /** The code of an entry of a list of contents: "BVD-602", "PD-321", "JSD-501/3". */
    private const ENTRY_CODE_PATTERN = '/^\p{Lu}{2,5}-\d{2,4}(?:\/\d+)?$/u';
    /**
     * Without a row below, the pitch of the page stands for the pitch of the rows; a wrapped line is as far from its row as the
     * lines of the page are from each other (measured: 15 to 17 px against 15), and WrappedLabel asks for less than a pitch.
     */
    private const PITCH_MARGIN_OF_A_WRAPPED_LABEL = 1.25;
    private const NUMBER_RUN_PATTERN = '/^\d+$/u';
    private const YEAR_PATTERN = '/^(?:19|20)\d{2}$/u';
    private const HYPHENATED_END_PATTERN = '/\p{L}-$/u';

    /**
     * @param array<int, float> $usualWidths page index => the width of a typical full line
     */
    private function __construct(private readonly LinePitches $pitches, private readonly array $usualWidths, private readonly EmptiedPages $emptiedPages) {}

    /**
     * The starts among the items of a draft whose tables and notes are taken out, as ParagraphBuilder builds the paragraphs.
     *
     * Where tables of text cells took most of the lines of a page (a synopsis), its line pitch and usual width are measured
     * with those lines, too: the few lines left above it would otherwise be measured against each other. The lines of
     * explaining lists are running text and always count, however few they are; so do those of the footnotes (the lines
     * that the notes took), which count like the lines left in the draft. They also count in the usual width of a page: on a
     * page with few text lines and wide notes, narrower text lines can look short (no case in the corpora).
     *
     * @return array<int, true> the positions of the items that are lines and start a paragraph
     */
    public static function ofDraft(StructureDraft $draft): array
    {
        $takenLines = [...self::findTakenLinesOfPagesThatAreMostlyTables($draft), ...$draft->linesOfExplainingLists];
        $pitches = LinePitches::of($draft, $takenLines, $draft->linesOfFootnotes);
        $usualWidths = self::findUsualLineWidthPerPage([...$draft->itemsBeforeTheDrawnTables(), ...$takenLines, ...$draft->linesOfFootnotes]);

        return self::find($draft->items, $pitches, $usualWidths, emptiedPages: $draft->emptiedPages());
    }

    /**
     * @return list<FlowItem> the lines that tables of text cells took, of the pages where they took more lines than are left
     */
    private static function findTakenLinesOfPagesThatAreMostlyTables(StructureDraft $draft): array
    {
        $lines = array_filter($draft->itemsBeforeTheDrawnTables(), static fn(FlowItem $item): bool => $item->line !== null);
        $left = array_count_values(array_map(static fn(FlowItem $item): int => $item->pageIndex, $lines));
        $taken = array_count_values(array_map(static fn(FlowItem $item): int => $item->pageIndex, $draft->linesOfTextCellTables));

        return array_values(array_filter($draft->linesOfTextCellTables, static fn(FlowItem $item): bool => $taken[$item->pageIndex] > ($left[$item->pageIndex] ?? 0)));
    }

    /**
     * @param array<int, FlowItem> $items        the flow in order; the keys are kept (the result names them)
     * @param array<int, float>    $usualWidths  page index => the width of a typical full line
     * @param array<int, true>     $forcedStarts the keys of lines that start a paragraph for a reason of the caller (the
     *                                           paragraph that goes on from them is measured from them)
     * @param EmptiedPages         $emptiedPages the scan pages whose content was taken out of the layout: their text
     *                                           stands between, so no paragraph goes on over them
     *
     * @return array<int, true> the keys of the items that are lines and start a paragraph
     */
    public static function find(array $items, LinePitches $pitches, array $usualWidths, array $forcedStarts = [], EmptiedPages $emptiedPages = new EmptiedPages()): array
    {
        return new self($pitches, $usualWidths, $emptiedPages)->findIn($items, $forcedStarts);
    }

    /**
     * @param array<int, FlowItem> $items
     * @param array<int, true>     $forcedStarts
     *
     * @return array<int, true>
     */
    private function findIn(array $items, array $forcedStarts): array
    {
        $starts = [];
        $previous = null;
        $paragraph = OpenParagraph::none();

        foreach ($items as $position => $item) {
            $line = $item->line;

            if ($line === null) {
                $previous = null;
                continue;
            }

            if ($previous === null || isset($forcedStarts[$position]) || $previous->quoted !== $item->quoted
                || $this->startsAfter($previous, $item, $paragraph, $this->findNextRowBelow($items, $position))) {
                $starts[$position] = true;
                $paragraph = $paragraph->startedBy($line);
            }

            $previous = $item;
        }

        return $starts;
    }

    /**
     * The width of a typical full line of each page: a high percentile of the widths of its lines.
     *
     * @param list<FlowItem> $items the lines of the page as they will be read (the lines taken by other stages included)
     *
     * @return array<int, float> page index => the width of a typical full line
     */
    public static function findUsualLineWidthPerPage(array $items): array
    {
        $widths = [];
        foreach ($items as $item) {
            if ($item->line !== null) {
                $widths[$item->pageIndex][] = $item->line->width();
            }
        }

        $usual = [];
        foreach ($widths as $pageIndex => $pageWidths) {
            sort($pageWidths);
            $usual[$pageIndex] = $pageWidths[(int) floor(self::USUAL_WIDTH_PERCENTILE * (count($pageWidths) - 1))];
        }

        return $usual;
    }

    private function startsAfter(FlowItem $previous, FlowItem $current, OpenParagraph $paragraph, ?LayoutLine $nextRow): bool
    {
        $before = $previous->line;
        $line = $current->line;
        \assert($before !== null && $line !== null);

        $endsSentence = SentenceEnd::isAt($before->text);

        if (preg_match(self::BULLET_START_PATTERN, $line->text) === 1) {
            return true;
        }

        // The next number of a series of notes ("4 Rahmenausgabe ...", then "5 Rahmenausgabe ...") starts its own paragraph,
        // though the note before it ends without a full stop. One number is no series: a sentence can break before "2 Millionen",
        // so the note above must have ended (a sentence end, a short line) or the series have two members already.
        if ($paragraph->isFollowedBy($line) && ($endsSentence || $this->isShort($before, $current) || $paragraph->seriesLength >= self::MIN_NOTES_BEFORE_THE_NEXT_NUMBER_NEEDS_NO_OTHER_SIGN)) {
            return true;
        }

        // A hyphenated word goes on, whatever stands raised in front of its rest.
        if ($current->beginsWithRaisedNumber && preg_match(self::HYPHENATED_END_PATTERN, $before->text) !== 1) {
            return true;
        }

        // "12. März 2025" at the start of a line is a wrapped date, a numbered item follows a sentence end or is indented.
        if (preg_match(self::NUMERAL_START_PATTERN, $line->text) === 1 && ($endsSentence || $line->left !== $paragraph->left)) {
            return true;
        }

        // An entry of a list of contents ("BVD-661   Mobilität   119") is complete with its number; the next line is another entry or text.
        if (self::isARowEndingInANumber($before) && !$this->isTheWrappedLabelOfTheRow($previous, $current, $nextRow)) {
            return true;
        }

        $isSetLikeTheParagraph = in_array($line->styleKey(), [$before->styleKey(), $paragraph->styleKey], true);

        if ($previous->pageIndex !== $current->pageIndex) {
            if ($this->emptiedPages->standsBetween($previous, $current)) {
                return true;
            }

            return $endsSentence || !$isSetLikeTheParagraph;
        }

        // The flow goes up into the next column of the page (the line stands wholly above the one before): as over a page
        // break, only into a line set like the paragraph. A sentence end alone ends nothing here ("nach Art." / "728a OR"), as
        // on the same page.
        if ($line->top + $line->height <= $before->top && !$isSetLikeTheParagraph) {
            return true;
        }

        return $this->startsAfterOnTheSamePage($previous, $current, $endsSentence);
    }

    private function startsAfterOnTheSamePage(FlowItem $previous, FlowItem $current, bool $endsSentence): bool
    {
        $before = $previous->line;
        \assert($before !== null);

        if ($this->pitches->isABlankLineApart($previous, $current)
            || (self::isRowOfColumnHeadings($before) && $this->pitches->isABlankLineApartByLineHeight($previous, $current))) {
            return true;
        }

        $isShort = $this->isShort($before, $current);

        if ($this->pitches->isMoreThanALineApart($previous, $current) && ($endsSentence || $isShort)) {
            return true;
        }

        return $endsSentence && $isShort;
    }

    /**
     * Whether the line is clearly shorter than a full line of the page of the line below it.
     */
    private function isShort(LayoutLine $line, FlowItem $below): bool
    {
        $usualWidth = $this->usualWidths[$below->pageIndex] ?? 0.0;

        return $usualWidth > 0.0 && $line->width() < self::SHORT_LINE_SHARE_OF_USUAL_WIDTH * $usualWidth;
    }

    /**
     * Whether the line is cut into at least three runs, far apart, and ends in a run that is only a number: code, name and page
     * number of an entry. A sentence has no such gaps, and justified text has no gap that wide. A year ends no entry: the years of
     * a column heading ("Anhang  2025  2024") are followed by the second line of the heading.
     */
    private static function isARowEndingInANumber(LayoutLine $line): bool
    {
        if (count($line->runs) < self::MIN_RUNS_OF_A_ROW_WITH_A_NUMBER || $line->largestGapBetweenRuns() <= self::COLUMN_GAP_IN_FONT_SIZES * $line->fontSize) {
            return false;
        }

        $last = trim($line->runs[array_key_last($line->runs)]->text);

        return preg_match(self::NUMBER_RUN_PATTERN, $last) === 1 && preg_match(self::YEAR_PATTERN, $last) !== 1;
    }

    /**
     * The next line below the one at the position that is a row (at least three cells), within the next few lines
     * of its page: the rows of a table whose labels wrap are further apart than the lines of the page.
     *
     * @param array<int, FlowItem> $items
     */
    private function findNextRowBelow(array $items, int $position): ?LayoutLine
    {
        $page = $items[$position]->pageIndex;

        for ($next = $position + 1; $next <= $position + self::LINES_LOOKED_AHEAD_FOR_A_ROW; ++$next) {
            $line = ($items[$next] ?? null)?->line;

            if ($line === null || $items[$next]->pageIndex !== $page) {
                return null;
            }

            $segments = TableLine::segmentsOf($line);

            if (count($segments) >= self::MIN_SEGMENTS_OF_A_ROW) {
                return $line;
            }
        }

        return null;
    }

    /**
     * Whether the line is the rest of the label of the row above it (the same evidence as TableDetector has): a row of an unread
     * table whose label wraps has its number on its first line. The line holds no value itself. The pitch of the rows is the
     * distance from the row to the next row below the line, when there is one (a row with a wrapped label is higher than
     * the lines of the page), else the pitch of the page.
     */
    private function isTheWrappedLabelOfTheRow(FlowItem $previous, FlowItem $current, ?LayoutLine $nextRow): bool
    {
        $line = $current->line;
        $row = $previous->line;
        \assert($line !== null && $row !== null);

        if ($previous->pageIndex !== $current->pageIndex) {
            return false;
        }

        $segments = TableLine::segmentsOf($line);

        // The code of an entry may stand a little below its name ("BVD-602" under "Bau- und Gastgewerbeinspektorat  103").
        if (count($segments) === 1 && (preg_match(LabelCode::WHOLE_PATTERN, $segments[0]->text) === 1 || preg_match(self::ENTRY_CODE_PATTERN, $segments[0]->text) === 1)) {
            return true;
        }

        if (array_any(array_slice($segments, 1), static fn(LayoutRun $segment): bool => AmountText::isNumberWithoutLetters($segment->text))) {
            return false;
        }

        // Without a row below (the stages before may have taken it) the pitch of the page is all there is: the lines of a wrapped
        // label are as far apart as the lines of the page, so the pitch gets a margin of its own.
        $pitch = $this->pitches->pitchFor($current);
        $rowPitch = $nextRow !== null ? max($pitch, $nextRow->top - $row->top) : self::PITCH_MARGIN_OF_A_WRAPPED_LABEL * $pitch;

        // The line may carry more on its right (a legend): its first segment is the label.
        return WrappedLabel::isBelowItsRow($segments[0], TableLine::row(0, $previous), $line->top - $row->top, $rowPitch);
    }

    private static function isRowOfColumnHeadings(LayoutLine $line): bool
    {
        return $line->bold && $line->largestGapBetweenRuns() > self::COLUMN_GAP_IN_FONT_SIZES * $line->fontSize;
    }
}
