<?php

declare(strict_types=1);

namespace PdfReader\Structure;

use PdfReader\Completeness\RemovalReason;
use PdfReader\Layout\LayoutLine;
use PdfReader\Layout\LayoutRun;
use PdfReader\Layout\PageNumberMark;
use PdfReader\Layout\PageNumberZone;
use PdfReader\Profile\Conventions;

/**
 * Removes page numbers and running headers by the page numbering scheme of the document (PageNumberAnalysis).
 *
 * The page number analysis marks the fragment that carries the number of a page. The line that holds the mark is
 * removed when
 *  - it is only the mark;
 *  - the mark is labelled ("Seite 1/8"), stands at the end of a line in the footer and the rest of the line is a note
 *    ("Publiziert am ... auf: grosserrat.bs.ch Seite 1/8"): the note is part of the footer and goes with it;
 *  - the mark stands at an end of a longer line (a running header with its page number and a title that changes per
 *    chapter), the number is the expected number of the page and, on at least two other pages of the section, the rest
 *    of the line (digits ignored) recurs in the same zone or the rest of a marked line stands in its place and style
 *    (MarkedLineRest: a chapter of a single odd page has its title once, in the place of the titles of the other
 *    chapters). Otherwise the line stays.
 *
 * A number that no mark names is never taken for a page number: a line that carries a bare number at one end and no
 * mark (a table of contents entry in the foot of a page) stays, unless the same text, number included, stands on enough
 * pages (a header "Anhang 2"). A line outside the text frame (in a zone, or reaching out of a side of the frame) that
 * has the form of a printer's slug (PrintersSlug: the layout file, its page, date and time of the output, left by a page
 * placed into the page) goes as well. Every other line in a zone
 * goes by the repetition rule of RepeatedLines.
 *
 * @internal Stage of the standard profile; the class is not part of the public API.
 */
final class PageNumberRemover implements OrderedStage
{
    /** Positions of a mark and of a line are fragments of the same page: this much (pixels) is rounding. */
    private const POSITION_TOLERANCE_PX = 1.5;

    private const MIN_OTHER_PAGES_WITH_THE_REST = 2;

    private readonly string $labelledPageNumberPattern;
    private readonly string $bareNumberAtAnEndPattern;

    public function __construct(Conventions $conventions = new Conventions())
    {
        // Capitals are as good as the page word ("SEITE 5" in the head of a chapter).
        $this->labelledPageNumberPattern = preg_replace('/\/u$/', '/iu', $conventions->labelledPageNumberPattern()) ?? $conventions->labelledPageNumberPattern();
        $digits = '\d{1,' . $conventions->maxPageNumberDigits . '}';
        $this->bareNumberAtAnEndPattern = '/(?:^|\s)' . $digits . '$|^' . $digits . '(?:\s|$)/u';
    }

    /**
     * Runs first: the lines that the other stages read have no page numbers and running headers left.
     */
    public function runsAfter(): array
    {
        return [];
    }

    public function runsBefore(): array
    {
        return [MarginGlossExtractor::class, HeadingDetector::class, AmountGridTableDetector::class, TextCellTableDetector::class];
    }

    public function apply(StructureDraft $draft): StructureDraft
    {
        $markedLines = $this->findMarkedLines($draft);
        $linesWithARepeatedRest = $this->findMarkedLinesWithARestRepeatedInTheSection($draft, $markedLines);
        $repeatedLines = RepeatedLines::of($draft);
        $zone = ZoneOfLine::of($draft);

        $kept = [];
        $removed = [];
        foreach ($draft->items as $position => $item) {
            $mark = $markedLines[$position] ?? null;
            $reason = $mark === null
                ? $this->findReasonForRemovingAnUnmarkedLine($item, $repeatedLines, $zone)
                : $this->findReasonForRemovingAMarkedLine($draft, $item, $mark, isset($linesWithARepeatedRest[$position]));

            if ($reason === null) {
                $kept[] = $item;
                continue;
            }

            $entry = RemovedFlowItem::of($item, $reason);
            if ($entry !== null) {
                $removed[] = $entry;
            }
        }

        return $draft->withItems($kept)->withAddedRemovedTexts($removed);
    }

    /**
     * Why a line that holds a page number mark leaves the flow, null when it stays.
     */
    private function findReasonForRemovingAMarkedLine(StructureDraft $draft, FlowItem $item, PageNumberMark $mark, bool $isRestRepeated): ?RemovalReason
    {
        return match (true) {
            $this->isOnlyMarks($draft, $item), $this->isMarkTheWholeLine($item, $mark) => RemovalReason::PageNumber,
            $this->isRemovedWithItsMark($draft, $item, $mark, $isRestRepeated) => RemovalReason::RunningHeaderOrFooter,
            default => null,
        };
    }

    /**
     * Why an item without a page number mark leaves the flow, null when it stays.
     */
    private function findReasonForRemovingAnUnmarkedLine(FlowItem $item, RepeatedLines $repeatedLines, ZoneOfLine $zone): ?RemovalReason
    {
        if ($zone->isRunningPageNumber($item)) {
            return RemovalReason::PageNumber;
        }

        $line = $item->line;
        if ($line !== null && $zone->isOutsideTheFrame($item) && PrintersSlug::isTheFormOf($line->text)) {
            return RemovalReason::PrintersSlug;
        }

        $isRepeatedInTheZone = $line !== null && $zone->contains($item) && $repeatedLines->includes($line->text)
            && (!$this->carriesBareNumber($line) || $repeatedLines->includesExactly($line->text));

        return $isRepeatedInTheZone ? RemovalReason::RunningHeaderOrFooter : null;
    }

    /**
     * The line consists of page numbers only (the printed numbers of a spread, or a printed number and one that lies
     * under it: a layer of the page before that is still in the file): the line is no text.
     */
    private function isOnlyMarks(StructureDraft $draft, FlowItem $item): bool
    {
        $line = $item->line;
        $numbers = $draft->pageNumberingScheme?->numbersOfPage($item->pageIndex);

        if ($line === null || $line->runs === [] || $numbers === null) {
            return false;
        }

        $marks = [...$numbers->marks, ...$numbers->coveredMarks];

        foreach ($line->runs as $run) {
            $isMark = false;

            foreach ($marks as $mark) {
                $isMark = $isMark || ($run->left >= $mark->left - self::POSITION_TOLERANCE_PX && $run->right <= $mark->right + self::POSITION_TOLERANCE_PX && $line->top < $mark->top + $mark->height && $line->top + $line->height > $mark->top);
            }

            if (!$isMark) {
                return false;
            }
        }

        return true;
    }

    /**
     * @return array<int, PageNumberMark> position of the item => the mark its line holds
     */
    private function findMarkedLines(StructureDraft $draft): array
    {
        $pageNumberingScheme = $draft->pageNumberingScheme;

        if ($pageNumberingScheme === null) {
            return [];
        }

        $positionsOfPages = [];
        foreach ($draft->items as $position => $item) {
            if ($item->line !== null) {
                $positionsOfPages[$item->pageIndex][] = $position;
            }
        }

        $marked = [];
        foreach ($positionsOfPages as $pageIndex => $positions) {
            foreach ($pageNumberingScheme->numbersOfPage($pageIndex)->marks as $mark) {
                $position = $this->findLineOfMark($draft, $positions, $mark);

                if ($position !== null) {
                    $marked[$position] = $mark;
                }
            }
        }

        return $marked;
    }

    /**
     * The narrowest line of the page that contains the fragment of the mark.
     *
     * @param list<int> $positions the positions of the lines of the page
     */
    private function findLineOfMark(StructureDraft $draft, array $positions, PageNumberMark $mark): ?int
    {
        $middle = $mark->top + $mark->height / 2;
        $best = null;
        $bestWidth = INF;

        foreach ($positions as $position) {
            $line = $draft->items[$position]->line;

            if ($line === null || $middle < $line->top - self::POSITION_TOLERANCE_PX || $middle > $line->top + $line->height + self::POSITION_TOLERANCE_PX
                || $mark->left < $line->left - self::POSITION_TOLERANCE_PX || $mark->right > $line->right + self::POSITION_TOLERANCE_PX) {
                continue;
            }

            if ($line->width() < $bestWidth) {
                $best = $position;
                $bestWidth = $line->width();
            }
        }

        return $best;
    }

    /**
     * For every page and zone the keys of the lines in it, the rest of the line (without the mark) for a line that holds
     * a mark and the whole text for the others.
     *
     * @param array<int, PageNumberMark> $markedLines
     *
     * @return array<int, array<string, array<string, true>>> page index => zone => key => true
     */
    private function collectRestKeys(StructureDraft $draft, array $markedLines): array
    {
        $keys = [];
        $zoneOfLine = ZoneOfLine::of($draft);

        foreach ($draft->items as $position => $item) {
            if ($item->line === null || !$zoneOfLine->contains($item)) {
                continue;
            }

            if (isset($markedLines[$position])) {
                $zone = $markedLines[$position]->zone;
                $text = $this->findRestOfLine($item->line, $markedLines[$position]);
            } else {
                $zone = $zoneOfLine->isInFooter($item) ? PageNumberZone::Footer : PageNumberZone::Header;
                $text = $item->line->text;
            }

            if ($text !== null && trim($text) !== '') {
                $keys[$item->pageIndex][$zone->value][RepeatedLines::keyOf($text)] = true;
            }
        }

        return $keys;
    }

    private function isRemovedWithItsMark(StructureDraft $draft, FlowItem $item, PageNumberMark $mark, bool $isRestRepeated): bool
    {
        $line = $item->line;

        if ($line === null) {
            return false;
        }

        if ($this->isMarkTheWholeLine($item, $mark)) {
            return true;
        }

        $isAtTheEnd = $mark->right >= $line->right - self::POSITION_TOLERANCE_PX;

        if ($isAtTheEnd && $mark->isLabelled && $mark->zone === PageNumberZone::Footer) {
            return true;
        }

        return $isRestRepeated && $this->isRunningHeader($draft, $item, $mark);
    }

    /**
     * The mark covers its line from end to end: the line is nothing but the fragment of the page number (bare or labelled).
     */
    private function isMarkTheWholeLine(FlowItem $item, PageNumberMark $mark): bool
    {
        $line = $item->line;

        return $line !== null && $mark->left <= $line->left + self::POSITION_TOLERANCE_PX && $mark->right >= $line->right - self::POSITION_TOLERANCE_PX;
    }

    /**
     * The mark stands at an end of its line and names the expected number of a page of a section (the rest of the line is
     * judged by findMarkedLinesWithARestRepeatedInTheSection).
     */
    private function isRunningHeader(StructureDraft $draft, FlowItem $item, PageNumberMark $mark): bool
    {
        $line = $item->line;
        $numbers = $draft->pageNumberingScheme?->numbersOfPage($item->pageIndex);
        $isAtAnEnd = $line !== null && ($mark->right >= $line->right - self::POSITION_TOLERANCE_PX || $mark->left <= $line->left + self::POSITION_TOLERANCE_PX);

        return $isAtAnEnd && $numbers !== null && $numbers->sectionIndex !== null && in_array($mark->number, $numbers->expectedNumbers, true);
    }

    /**
     * The marked lines whose rest (the runs beside the mark) recurs on at least two other pages of the same section: as
     * text in the same zone, or as the rest of a marked line in the same place and style.
     *
     * @param array<int, PageNumberMark> $markedLines
     *
     * @return array<int, true> position of the item => true
     */
    private function findMarkedLinesWithARestRepeatedInTheSection(StructureDraft $draft, array $markedLines): array
    {
        $restKeys = $this->collectRestKeys($draft, $markedLines);
        $restsOfMarkedLines = $this->collectRestsOfMarkedLines($draft, $markedLines);
        $found = [];

        foreach ($restsOfMarkedLines as $position => $rest) {
            $pageIndex = $rest->pageIndex;
            $key = RepeatedLines::keyOf($rest->text);
            $zone = $markedLines[$position]->zone->value;
            $pagesWithTheRest = [];

            foreach ($restKeys as $otherPageIndex => $keysOfZones) {
                if (isset($keysOfZones[$zone][$key])) {
                    $pagesWithTheRest[$otherPageIndex] = true;
                }
            }

            foreach ($restsOfMarkedLines as $other) {
                if ($rest->standsInThePlaceOf($other)) {
                    $pagesWithTheRest[$other->pageIndex] = true;
                }
            }

            if ($this->countOtherPagesOfTheSection($draft, $pageIndex, array_keys($pagesWithTheRest)) >= self::MIN_OTHER_PAGES_WITH_THE_REST) {
                $found[$position] = true;
            }
        }

        return $found;
    }

    /**
     * @param list<int> $pageIndexes
     */
    private function countOtherPagesOfTheSection(StructureDraft $draft, int $pageIndex, array $pageIndexes): int
    {
        $sectionIndex = $draft->pageNumberingScheme?->numbersOfPage($pageIndex)->sectionIndex;

        return count(array_filter(
            $pageIndexes,
            static fn(int $other): bool => $other !== $pageIndex && $draft->pageNumberingScheme?->numbersOfPage($other)->sectionIndex === $sectionIndex,
        ));
    }

    /**
     * The rest of every marked line that has one (runs beside the mark, not only the mark).
     *
     * @param array<int, PageNumberMark> $markedLines
     *
     * @return array<int, MarkedLineRest> position of the item => its rest
     */
    private function collectRestsOfMarkedLines(StructureDraft $draft, array $markedLines): array
    {
        $rests = [];

        foreach ($markedLines as $position => $mark) {
            $item = $draft->items[$position];
            $runs = $item->line === null ? null : $this->findRunsOfTheRest($item->line, $mark);

            $rest = $runs === null || $runs === [] ? null : MarkedLineRest::of($item->pageIndex, $mark, $runs);

            if ($rest !== null && trim($rest->text) !== '') {
                $rests[$position] = $rest;
            }
        }

        return $rests;
    }

    /**
     * The texts of the runs that lie beside the mark; null when the runs cannot be told from the mark (a run that
     * reaches over it, or a line without runs).
     */
    private function findRestOfLine(LayoutLine $line, PageNumberMark $mark): ?string
    {
        $runs = $this->findRunsOfTheRest($line, $mark);

        return $runs === null ? null : implode(' ', array_map(static fn(LayoutRun $run): string => $run->text, $runs));
    }

    /**
     * The runs that lie beside the mark; null when the runs cannot be told from the mark (a run that reaches over it, or
     * a line without runs).
     *
     * @return ?list<LayoutRun>
     */
    private function findRunsOfTheRest(LayoutLine $line, PageNumberMark $mark): ?array
    {
        if ($line->runs === []) {
            return null;
        }

        $rest = [];

        foreach ($line->runs as $run) {
            $isBesideTheMark = $run->right <= $mark->left + self::POSITION_TOLERANCE_PX || $run->left >= $mark->right - self::POSITION_TOLERANCE_PX;
            $isInsideTheMark = $run->left >= $mark->left - self::POSITION_TOLERANCE_PX && $run->right <= $mark->right + self::POSITION_TOLERANCE_PX;

            if ($isInsideTheMark) {
                continue;
            }

            if (!$isBesideTheMark) {
                return null;
            }

            $rest[] = $run;
        }

        return $rest;
    }

    /**
     * The line has words and ends in a bare number ("... 303") or starts with one, and is no labelled page number: a
     * number that the page numbering scheme did not name, so the repetition rule leaves the line alone. A line of numbers only is not
     * one of them: it has nothing but the page numbers to be repeated.
     */
    private function carriesBareNumber(LayoutLine $line): bool
    {
        $lastRun = $line->runs === [] ? $line->text : $line->runs[array_key_last($line->runs)]->text;

        if (preg_match($this->labelledPageNumberPattern, trim($line->text)) === 1 || preg_match($this->labelledPageNumberPattern, trim($lastRun)) === 1) {
            return false;
        }

        return preg_match('/\p{L}/u', $line->text) === 1 && preg_match($this->bareNumberAtAnEndPattern, trim($line->text)) === 1;
    }
}
