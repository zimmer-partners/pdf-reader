<?php

declare(strict_types=1);

namespace PdfReader\Structure;

use PdfReader\Document\BlockKind;
use PdfReader\Document\FootnoteMarker;
use PdfReader\Layout\LayoutLine;
use PdfReader\Layout\LayoutRun;
use PdfReader\Document\TextBlock;
use PdfReader\Document\TocEntry;

/**
 * Takes the footnotes out of the running text and appends them at the end of the document.
 *
 * A footnote at the foot of a page starts with a line in the footnote area of the text frame of the page (below the body text, above the footer), set smaller than the body text,
 * whose first word is a number that occurs as a marker in the text of the same page. The following small lines close
 * below belong to it, up to the next footnote.
 *
 * A footnote can also stand away from the foot, below the text it belongs to: the notes of a quoted question below its
 * last line (26.5151.02, on the page after the markers) or the note of a table directly below it. Such a footnote
 * starts with a raised number in a line smaller than the body text of its page, and a marker with that number stands
 * before it in a line set larger than the footnote, at most two pages back, on a page without a footnote of that number
 * at its foot. The size matters: the paragraphs of a law start with raised numbers, too, in the size of their text.
 * The notes below a table of indicators are set larger than its rows and smaller than the body text of the document
 * (bs-budget 2027): there a number with a marker of the same page counts, plain or raised, in a line of at most two
 * runs, the number and its text (a row of a table has a run for each cell).
 *
 * Numbers may start again on every page, so the footnotes are numbered through the whole document in the order they
 * stand in the PDF and the markers are rewritten to that number. A marker without a footnote becomes its plain number
 * again (as before part B), a footnote without a marker stays text. A footnote that continues on the next page is not
 * joined (known limit). Headings and tables of contents show no markers: the markers they lose are listed as removed
 * text (StrippedMarkers).
 *
 * Must run before ListDetector: markers are only rewritten inside lines, headings and tables of contents, not inside
 * list items.
 *
 * @phpstan-type Footnote array{page: int, printed: int, text: string, position: int, atTheFoot: bool, lines: list<FlowItem>}
 */
final class FootnoteExtractor implements OrderedStage
{
    private const SIZE_TOLERANCE = 0.5;
    private const MAX_LINE_DISTANCE_IN_LINE_HEIGHTS = 2.0;
    /** A footnote away from the foot stands at most this many pages after its marker. */
    private const MAX_PAGES_AFTER_THE_MARKER = 2;
    /** A note away from the foot is the number and its text; a row of a table has a run for each cell. */
    private const MAX_RUNS_OF_A_NOTE = 2;

    public function __construct(private readonly LineJoiner $lineJoiner) {}

    /**
     * Rewrites the markers inside headings, so the headings must be found first. It does not have to follow
     * TableOfContentsDetector: with the two swapped in the standard profile, the 8 documents of the library corpus and the
     * 166 of bs-docs are byte-identical (checked 2026-12-18), so no evidence asks for that order. It also rewrites the
     * markers of a table of contents block that an earlier stage made, which is why the stage still knows that block kind.
     */
    public function runsAfter(): array
    {
        return [HeadingDetector::class];
    }

    public function runsBefore(): array
    {
        return [TableDetector::class, ListDetector::class];
    }

    public function apply(StructureDraft $draft): StructureDraft
    {
        $bodySize = $this->bodyFontSize($draft);

        if ($bodySize === null) {
            return $draft;
        }

        $bodySizeByPage = $this->bodyFontSizeByPage($draft);

        $markersByPage = $this->markerNumbersByPage($draft);

        [$kept, $footnotes] = $this->takeFootnotesAtTheFoot($draft, $bodySize, $bodySizeByPage, $markersByPage);
        [$kept, $footnotes, $claimedMarkers] = $this->takeFootnotesAwayFromTheFoot($kept, $footnotes, $bodySize, $bodySizeByPage, $markersByPage);

        // Headings and contents entries show no markers: their markers are listed as removed text.
        $strippedMarkers = array_merge([], ...array_map(StrippedMarkers::ofHeadingOrContents(...), array_values($kept)));

        return $draft
            ->withItems($this->withFootnotesAtTheEnd($kept, $footnotes, $claimedMarkers))
            ->withLinesOfFootnotes($this->linesOfFootnotes($footnotes))
            ->withAddedRemovedTexts($strippedMarkers);
    }

    /**
     * @param array<int, float>            $bodySizeByPage
     * @param array<int, array<int, true>> $markersByPage  page index => printed numbers of the markers inside the lines of that page
     *
     * @return array{array<int, FlowItem>, list<Footnote>} the items that stay, by their position in the draft, and the footnotes
     */
    private function takeFootnotesAtTheFoot(StructureDraft $draft, float $bodySize, array $bodySizeByPage, array $markersByPage): array
    {
        $footnotes = [];
        $kept = [];
        $openFootnote = null;
        $previousFootnoteLine = null;
        $startFootnoteLine = null;

        foreach ($draft->items as $position => $item) {
            $line = $item->line;

            if ($line !== null && $this->isInFootnoteStyle($draft, $item, $line, $bodySize)) {
                $start = FootnoteMarker::leadingNumber($line->text);

                if ($start !== null && isset($markersByPage[$item->pageIndex][$start[0]]) && $this->isSmallOnItsPage($item, $line, $bodySize, $bodySizeByPage)) {
                    $footnotes[] = ['page' => $item->pageIndex, 'printed' => $start[0], 'text' => trim($start[1]), 'position' => $position, 'atTheFoot' => true, 'lines' => [$item]];
                    $openFootnote = array_key_last($footnotes);
                    $previousFootnoteLine = $line;
                    $startFootnoteLine = $line;
                    continue;
                }

                // A line that looks like the start of a footnote but has no marker is text, never a continuation.
                if ($start === null && $openFootnote !== null && $previousFootnoteLine !== null && $startFootnoteLine !== null
                    && $this->continuesFootnote($footnotes[$openFootnote]['page'], $startFootnoteLine, $previousFootnoteLine, $item, $line)) {
                    $footnotes[$openFootnote] = $this->withContinuationLine($footnotes[$openFootnote], $item, $line);
                    $previousFootnoteLine = $line;
                    continue;
                }
            }

            $openFootnote = null;
            $previousFootnoteLine = null;
            $startFootnoteLine = null;
            $kept[$position] = $item;
        }

        return [$kept, $footnotes];
    }

    /**
     * @param array<int, FlowItem> $items          by their position in the draft
     * @param list<Footnote>       $footnotes      the footnotes at the foot of the pages
     * @param array<int, float>    $bodySizeByPage
     * @param array<int, array<int, true>> $markersByPage page index => printed numbers of the markers inside the lines of that page
     *
     * @return array{array<int, FlowItem>, list<Footnote>, array<int, array<int, int>>} the items that stay, all footnotes,
     *                                                                                    and for the markers that belong to a footnote away from the foot: position of the item => printed number => position of the footnote
     */
    private function takeFootnotesAwayFromTheFoot(array $items, array $footnotes, float $bodySize, array $bodySizeByPage, array $markersByPage): array
    {
        $numbersAtTheFootByPage = [];
        foreach ($footnotes as $footnote) {
            $numbersAtTheFootByPage[$footnote['page']][$footnote['printed']] = true;
        }

        $kept = [];
        $claimedMarkers = [];
        $positions = array_keys($items);
        $positionIndexes = array_flip($positions);

        // Printed number => the markers with that number seen since the last footnote of that number, as [position, page index, font size].
        $openMarkers = [];
        $openFootnote = null;
        $previousFootnoteLine = null;
        $startFootnoteLine = null;

        foreach ($items as $position => $item) {
            $line = $item->line;

            $isSmallOnItsPage = $line !== null && $this->isSmallOnItsPage($item, $line, $bodySize, $bodySizeByPage);

            if ($line !== null && ($isSmallOnItsPage || $this->isBelowTheBodySize($line, $bodySize))) {
                $start = $this->startOfANote($line, $isSmallOnItsPage);

                // Below the body size alone, a line between numbered lines without markers is a row of a list, no note.
                if ($start !== null && !$isSmallOnItsPage && $this->isBetweenNumberedLinesWithoutMarkers($items, $positions, $positionIndexes[$position], $line, $markersByPage)) {
                    $start = null;
                }

                $markersInReach = $start === null ? [] : array_values(array_filter(
                    $openMarkers[$start[0]] ?? [],
                    static fn(array $marker): bool => $marker[1] >= $item->pageIndex - self::MAX_PAGES_AFTER_THE_MARKER,
                ));
                $markers = $this->markersOfTheNearestPage(array_values(array_filter(
                    $markersInReach,
                    fn(array $marker): bool => $this->markerFitsTheNote($marker, $item, $line, $isSmallOnItsPage),
                )));
                $markers = $this->addMarkersOfRepeatedLines($markers, $markersInReach, $items);

                if ($start !== null && $markers !== []) {
                    $footnotes[] = ['page' => $item->pageIndex, 'printed' => $start[0], 'text' => trim($start[1]), 'position' => $position, 'atTheFoot' => false, 'lines' => [$item]];
                    foreach ($markers as [$markerPosition]) {
                        $claimedMarkers[$markerPosition][$start[0]] = $position;
                    }
                    unset($openMarkers[$start[0]]);
                    $openFootnote = array_key_last($footnotes);
                    $previousFootnoteLine = $line;
                    $startFootnoteLine = $line;
                    continue;
                }

                // Here `$start !== null` means that no marker of the page fits the number (the "1 Ziff. 3 GOG)." that ends a note),
                // unless the line starts with a raised marker or with the number after the open note: both are evidence of a note start.
                $mayContinueTheOpenNote = FootnoteMarker::leadingNumber($line->text) === null
                    || ($start !== null && $this->isNoSignOfANewNote($line, $start[0], $footnotes[$openFootnote ?? 0]['printed'] ?? null));

                if ($mayContinueTheOpenNote && $openFootnote !== null && $previousFootnoteLine !== null && $startFootnoteLine !== null
                    && $this->continuesFootnote($footnotes[$openFootnote]['page'], $startFootnoteLine, $previousFootnoteLine, $item, $line)) {
                    $footnotes[$openFootnote] = $this->withContinuationLine($footnotes[$openFootnote], $item, $line);
                    $previousFootnoteLine = $line;
                    continue;
                }
            }

            $openFootnote = null;
            $previousFootnoteLine = null;
            $startFootnoteLine = null;
            $kept[$position] = $item;

            if ($line === null) {
                continue;
            }

            foreach (FootnoteMarker::numbersAfterTheStart($line->text) as $number) {
                if (!isset($numbersAtTheFootByPage[$item->pageIndex][$number])) {
                    $openMarkers[$number][] = [$position, $item->pageIndex, $line->fontSize];
                }
            }
        }

        return [$kept, $footnotes, $claimedMarkers];
    }

    private function isNoSignOfANewNote(LayoutLine $line, int $number, ?int $openNoteNumber): bool
    {
        return !FootnoteMarker::startsWithMarker($line->text) && $number !== ($openNoteNumber ?? -1) + 1;
    }

    /**
     * Smaller than the body text of the document, though not smaller than the text of its page: the notes below a table
     * of indicators are set larger than the rows (bs-budget 2027 p120) and a page of such tables has them as its body.
     */
    private function isBelowTheBodySize(LayoutLine $line, float $bodySize): bool
    {
        return $line->fontSize < $bodySize - self::SIZE_TOLERANCE;
    }

    /**
     * @return array{int, string}|null the number and the rest of a line that starts a note: a raised number in a line
     *                                 smaller than its page, or a number, plain or raised, in a line that is only smaller
     *                                 than the body of the document and is no row of a table (a note has one text after its number)
     */
    private function startOfANote(LayoutLine $line, bool $isSmallOnItsPage): ?array
    {
        if ($isSmallOnItsPage) {
            return FootnoteMarker::startsWithMarker($line->text) ? FootnoteMarker::leadingNumber($line->text) : null;
        }

        return count($line->runs) <= self::MAX_RUNS_OF_A_NOTE ? FootnoteMarker::leadingNumber($line->text) : null;
    }

    /**
     * A line next to a numbered line of the same size and page without a marker of that number belongs to a list of
     * numbered lines (the rows "23 Forellenweg", "24 Gartenweg" of a street list in 26.0939.01), where only a few
     * numbers happen to be markers on the page, not to a run of notes.
     *
     * @param array<int, FlowItem>     $items          by their position in the draft
     * @param list<int>                $positions      the keys of $items in order
     * @param array<int, array<int, true>> $markersByPage
     */
    private function isBetweenNumberedLinesWithoutMarkers(array $items, array $positions, int $index, LayoutLine $line, array $markersByPage): bool
    {
        foreach ([$index - 1, $index + 1] as $neighbourIndex) {
            $neighbour = isset($positions[$neighbourIndex]) ? $items[$positions[$neighbourIndex]] : null;
            $neighbourLine = $neighbour?->line;
            $start = $neighbourLine === null ? null : FootnoteMarker::leadingNumber($neighbourLine->text);

            if ($neighbour !== null && $neighbourLine !== null && $start !== null
                && $neighbour->pageIndex === $items[$positions[$index]]->pageIndex
                && abs($neighbourLine->fontSize - $line->fontSize) <= self::SIZE_TOLERANCE
                && !isset($markersByPage[$neighbour->pageIndex][$start[0]])) {
                return true;
            }
        }

        return false;
    }

    /**
     * A marker in a line of the footnote's page that is larger than the note. The markers in the rows of a table, which
     * are smaller than a note below it, count when they stand on the page of the note.
     *
     * @param array{int, int, float} $marker [position, page index, font size]
     */
    private function markerFitsTheNote(array $marker, FlowItem $item, LayoutLine $line, bool $isSmallOnItsPage): bool
    {
        return $isSmallOnItsPage ? $marker[2] > $line->fontSize + self::SIZE_TOLERANCE : $marker[1] === $item->pageIndex;
    }

    /**
     * The header of a table that goes over several pages is repeated on each of them, with its markers: a line of an
     * earlier page that has the very text of a line with a claimed marker has the same marker, and the same note.
     *
     * @param list<array{int, int, float}> $claimed  the markers of the nearest page
     * @param list<array{int, int, float}> $inReach  all markers with the number that the note could belong to
     * @param array<int, FlowItem>         $items    by their position in the draft
     *
     * @return list<array{int, int, float}>
     */
    private function addMarkersOfRepeatedLines(array $claimed, array $inReach, array $items): array
    {
        $claimedTexts = array_map(static fn(array $marker): ?string => $items[$marker[0]]->line?->text, $claimed);

        $repeated = array_filter($inReach, static fn(array $marker): bool => !in_array($marker, $claimed, true)
            && in_array($items[$marker[0]]->line?->text, $claimedTexts, true));

        return [...$claimed, ...array_values($repeated)];
    }

    /**
     * A note belongs to the markers of the nearest page that has one with its number: a marker two pages back has a
     * note of its own, the page between has its own marker for this one.
     *
     * @param list<array{int, int, float}> $markers [position, page index, font size]
     *
     * @return list<array{int, int, float}>
     */
    private function markersOfTheNearestPage(array $markers): array
    {
        if ($markers === []) {
            return [];
        }

        $nearestPage = max(array_map(static fn(array $marker): int => $marker[1], $markers));

        return array_values(array_filter($markers, static fn(array $marker): bool => $marker[1] === $nearestPage));
    }

    /**
     * Smaller than the body text of the document and of its page: on a page set in a small size throughout (an appendix)
     * a small line is body text.
     *
     * @param array<int, float> $bodySizeByPage
     */
    private function isSmallOnItsPage(FlowItem $item, LayoutLine $line, float $bodySize, array $bodySizeByPage): bool
    {
        return $line->fontSize < ($bodySizeByPage[$item->pageIndex] ?? $bodySize) - self::SIZE_TOLERANCE;
    }

    /**
     * Stands in the footnote area of the text frame (below the body text, above the footer) and is smaller than the body text.
     * A page without a footnote area (no frame, or a page that takes the frame of the document) has no footnotes at the foot.
     */
    private function isInFootnoteStyle(StructureDraft $draft, FlowItem $item, LayoutLine $line, float $bodySize): bool
    {
        return $draft->textFrames?->isInFootnoteArea($item->pageIndex, $line->top, $line->height) === true
            && $line->fontSize < $bodySize - self::SIZE_TOLERANCE;
    }

    /**
     * The line must be set in the size of the footnote's first line and lie below the previous line of the footnote.
     */
    private function continuesFootnote(int $footnotePage, LayoutLine $start, LayoutLine $previous, FlowItem $item, LayoutLine $line): bool
    {
        $distance = $line->top - $previous->top;

        return $item->pageIndex === $footnotePage
            && abs($line->fontSize - $start->fontSize) <= self::SIZE_TOLERANCE
            && $distance > 0.0
            && $distance <= self::MAX_LINE_DISTANCE_IN_LINE_HEIGHTS * $previous->height;
    }

    /**
     * @param Footnote $footnote
     *
     * @return Footnote
     */
    private function withContinuationLine(array $footnote, FlowItem $item, LayoutLine $line): array
    {
        $footnote['text'] = $this->lineJoiner->join($footnote['text'], $line->text);
        $footnote['lines'][] = $item;

        return $footnote;
    }

    /**
     * @param list<Footnote> $footnotes
     *
     * @return list<FlowItem> the line items of all notes in flow order: the notes by the position of their first line, each with its continuation lines
     */
    private function linesOfFootnotes(array $footnotes): array
    {
        usort($footnotes, static fn(array $first, array $second): int => $first['position'] <=> $second['position']);

        return array_merge(...array_map(static fn(array $footnote): array => $footnote['lines'], $footnotes));
    }

    /**
     * @param array<int, FlowItem>        $kept           by their position in the draft
     * @param list<Footnote>              $footnotes
     * @param array<int, array<int, int>> $claimedMarkers position of the item => printed number => position of the footnote
     *
     * @return list<FlowItem>
     */
    private function withFootnotesAtTheEnd(array $kept, array $footnotes, array $claimedMarkers): array
    {
        usort($footnotes, static fn(array $first, array $second): int => $first['position'] <=> $second['position']);

        $numberByPosition = [];
        $numbersAtTheFootByPage = [];
        foreach ($footnotes as $index => $footnote) {
            $numberByPosition[$footnote['position']] = $index + 1;
        }
        foreach ($footnotes as $index => $footnote) {
            if ($footnote['atTheFoot']) {
                $numbersAtTheFootByPage[$footnote['page']][$footnote['printed']] ??= $index + 1;
            }
        }

        $numbersOfRepeatedLines = $this->collectNumbersOfRepeatedLines($kept, $numbersAtTheFootByPage);

        $items = [];
        foreach ($kept as $position => $item) {
            $numbers = $numbersAtTheFootByPage[$item->pageIndex] ?? $numbersOfRepeatedLines[$position] ?? [];
            foreach ($claimedMarkers[$position] ?? [] as $printed => $footnotePosition) {
                $numbers[$printed] = $numberByPosition[$footnotePosition];
            }

            $items[] = $this->withRewrittenMarkers($item, $numbers);
        }

        foreach ($footnotes as $index => $footnote) {
            $items[] = FlowItem::ofBlock(TextBlock::footnote($index + 1, (string) $footnote['printed'], $this->withPlainNumbers($footnote['text'])), $footnote['page']);
        }

        return $items;
    }

    /**
     * The header of a table that goes over several pages is repeated on each page, with its markers, and the notes stand at
     * the foot of the last page only: a line on a page without notes that has the very text of a line of a later page with
     * notes (at most MAX_PAGES_AFTER_THE_MARKER pages on) has the markers of that line.
     *
     * @param array<int, FlowItem>       $kept
     * @param array<int, array<int, int>> $numbersAtTheFootByPage page index => printed number => number in the document
     *
     * @return array<int, array<int, int>> position of a line => printed number => number in the document
     */
    private function collectNumbersOfRepeatedLines(array $kept, array $numbersAtTheFootByPage): array
    {
        $laterLines = [];

        foreach ($kept as $item) {
            $text = $item->line?->text;

            if ($text !== null && isset($numbersAtTheFootByPage[$item->pageIndex]) && FootnoteMarker::numbersAfterTheStart($text) !== []) {
                $laterLines[$text][] = [$item->pageIndex, $numbersAtTheFootByPage[$item->pageIndex]];
            }
        }

        $numbers = [];

        foreach ($kept as $position => $item) {
            $text = $item->line?->text;

            if ($text === null || isset($numbersAtTheFootByPage[$item->pageIndex]) || !isset($laterLines[$text])) {
                continue;
            }

            foreach ($laterLines[$text] as [$page, $numbersOfPage]) {
                if ($page > $item->pageIndex && $page <= $item->pageIndex + self::MAX_PAGES_AFTER_THE_MARKER) {
                    $numbers[$position] = $numbersOfPage;
                    break;
                }
            }
        }

        return $numbers;
    }

    /**
     * A raised number inside the text of a note ("pro m2") is a unit or an exponent, no marker of another note.
     */
    private function withPlainNumbers(string $text): string
    {
        return FootnoteMarker::replace($text, static fn(int $printed): string => (string) $printed);
    }

    /**
     * Markers in lines point to the document-wide number of their footnote, or become plain numbers when the page has no
     * such footnote. Headings and tables of contents show no markers; the lines that a heading keeps do, because a cell of a
     * table may show them (DrawnGridHeadingOpener).
     *
     * @param array<int, int> $numbersOfPage printed number => number in the document
     */
    private function withRewrittenMarkers(FlowItem $item, array $numbersOfPage): FlowItem
    {
        $line = $item->line;

        if ($line !== null) {
            $rewrite = static fn(string $text): string => FootnoteMarker::replace(
                $text,
                static fn(int $printed): string => isset($numbersOfPage[$printed]) ? FootnoteMarker::encode($numbersOfPage[$printed]) : (string) $printed,
            );
            $text = $rewrite($line->text);

            if ($text === $line->text) {
                return $item;
            }

            // The runs carry the same markers: TableDetector builds the cells of a table from them.
            $runs = array_map(static fn(LayoutRun $run): LayoutRun => $run->withText($rewrite($run->text)), $line->runs);

            return $item->withRewrittenLine(new LayoutLine($text, $line->fontSize, $line->bold, $line->top, $line->left, $line->right, $line->height, $runs));
        }

        $block = $item->block;

        if ($block?->kind === BlockKind::Heading) {
            $lines = array_map(fn(FlowItem $lineOfTheHeading): FlowItem => $this->withRewrittenMarkers($lineOfTheHeading, $numbersOfPage), $item->linesOfTheHeading);

            return FlowItem::ofBlock(TextBlock::heading(FootnoteMarker::strip($block->text), $block->level, $block->anchor), $item->pageIndex, $item->pageHeight, $item->bounds(), $item->printedPage)->withLinesOfTheHeading($lines);
        }

        if ($block?->kind === BlockKind::TableOfContents) {
            $entries = array_map(static fn(TocEntry $entry): TocEntry => new TocEntry(FootnoteMarker::strip($entry->title), $entry->level, $entry->anchor), $block->entries);

            return FlowItem::ofBlock(TextBlock::tableOfContents($block->text, $entries), $item->pageIndex, $item->pageHeight, $item->bounds(), $item->printedPage);
        }

        return $item;
    }

    /**
     * @return array<int, array<int, true>> page index => printed numbers of the markers inside the lines of that page
     */
    private function markerNumbersByPage(StructureDraft $draft): array
    {
        $numbers = [];

        foreach ($draft->items as $item) {
            foreach ($this->textsWithMarkers($item) as $text) {
                foreach (FootnoteMarker::numbersAfterTheStart($text) as $number) {
                    $numbers[$item->pageIndex][$number] = true;
                }
            }
        }

        return $numbers;
    }

    /**
     * @return list<string> the texts of a line, a heading or the entries of a table of contents
     */
    private function textsWithMarkers(FlowItem $item): array
    {
        if ($item->line !== null) {
            return [$item->line->text];
        }

        return StrippedMarkers::textsOfHeadingOrContents($item);
    }

    /**
     * The font size that carries the most characters of the remaining lines.
     */
    private function bodyFontSize(StructureDraft $draft): ?float
    {
        return $this->mostCommonFontSize($draft->items);
    }

    /**
     * @return array<int, float> page index => the font size that carries the most characters on that page
     */
    private function bodyFontSizeByPage(StructureDraft $draft): array
    {
        $itemsByPage = [];
        foreach ($draft->items as $item) {
            $itemsByPage[$item->pageIndex][] = $item;
        }

        $sizes = [];
        foreach ($itemsByPage as $pageIndex => $items) {
            $size = $this->mostCommonFontSize($items);
            if ($size !== null) {
                $sizes[$pageIndex] = $size;
            }
        }

        return $sizes;
    }

    /**
     * @param list<FlowItem> $items
     */
    private function mostCommonFontSize(array $items): ?float
    {
        $charactersBySize = [];

        foreach ($items as $item) {
            if ($item->line !== null) {
                $sizeKey = sprintf('%.1f', $item->line->fontSize);
                $charactersBySize[$sizeKey] = ($charactersBySize[$sizeKey] ?? 0) + mb_strlen($item->line->text);
            }
        }

        if ($charactersBySize === []) {
            return null;
        }

        arsort($charactersBySize);

        return (float) array_key_first($charactersBySize);
    }
}
