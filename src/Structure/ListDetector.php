<?php

declare(strict_types=1);

namespace PdfReader\Structure;

use PdfReader\Completeness\RemovalReason;
use PdfReader\Completeness\RemovedText;
use PdfReader\Layout\LayoutLine;
use PdfReader\Document\TextBlock;

/**
 * Turns lines that start with a list marker into list items.
 *
 * Where a list starts: a marker line starts a list after a block, after a sentence end or colon, after a gap, or when
 * the line below it hangs (is indented further), so that a dash inside a wrapped sentence starts nothing. Inside a list
 * every marker line starts the next item.
 *
 * What belongs to an item: the marker line and the lines below it until a blank line (LinePitches::isABlankLineApart), the next
 * marker, a block or a line with less indentation than the marker. A line indented further than the marker (a hanging
 * indent) always continues the item. A line at the indentation of the marker continues it only while the item has no
 * hanging indent and the line before does not end a sentence. An item continues over a page break by the same rules,
 * but only when its last line on the page does not end a sentence.
 *
 * Where a list ends: below the last item a line that follows a sentence end is no continuation when it stands clearly
 * more than a line pitch below (a gap smaller than a blank line) or when the line before it is clearly short (the names
 * of the signers below the last question). Both only count when no further marker line follows before the next blank
 * line: inside a list such a line stays in its item, so that the list is not torn apart. A colon or a semicolon is no
 * such sentence end: it announces what follows (the title of an item above its text).
 *
 * Which items stay: bullets always; numbers and letters only in runs of at least two items of the same style and
 * indentation that count up by one from 1 (or a), so that dates ("11. Juni 1979") and single numbered lines stay
 * text. Items that do not stay remain lines for ParagraphBuilder. Every bullet shows as "•": a bullet written as a
 * letter (the small "o") is listed as removed text.
 *
 * An item whose marker line is part of a quote (QuoteDetector) is a quoted item; it ends where the quote ends.
 *
 * The level comes from the indentation of the markers: indentations closer than 2 pt share a level, the leftmost is
 * level 1, deeper ones count one level each, from the fourth on everything is level 4. The items of a list are ranked
 * page by page (a list runs over page breaks and the pages of a document may have alternating margins): pages with
 * alternating margins (bullets at 313 on odd and at 305 on even pages) keep one level. Each item of a page that stands at an indentation that an
 * earlier page of the list had (within the tolerance, the latest such item) takes the rank of that item. The other
 * items of the page are placed relative to the first matched item of the page: their rank within the page moved by the
 * difference between its earlier rank and its rank within the page. A page with no such indentation ranks its items
 * among themselves. If the matches would change the order of the page (a negative rank, or an item further right that
 * would get the same or a lower rank), the matches are ignored for that page and its items keep their ranks within the
 * page.
 *
 * Known limit: a sub-list that continues onto a page with the other margin and has no top item there is ranked as a top
 * list on that page when none of its indentations was seen before.
 */
final class ListDetector implements OrderedStage
{
    private const INDENT_TOLERANCE = 2.0;
    /** Pixels; the signature below 26.5439.01 stands 10 right of the text, spaces in front of a text are less. */
    private const CLEARLY_FURTHER_RIGHT = 8.0;
    private const MIN_ORDERED_RUN = 2;
    private const SHORT_LINE_SHARE_OF_TEXT_WIDTH = 0.85;

    /** A line that ends its paragraph is shorter than this share of the short line (about half the text width). */
    private const SHARE_OF_THE_USUAL_WIDTH_OF_A_LINE_THAT_ENDS_ITS_PARAGRAPH = 0.6;
    private const USUAL_RIGHT_EDGE_PERCENTILE = 0.9;
    /** How many lines below a line are searched for the next marker of the list. */
    private const MAX_LINES_TO_THE_NEXT_MARKER = 12;

    public function __construct(
        private readonly LineJoiner $lineJoiner,
    ) {}

    /**
     * Needs the notes, quotes, tables and graphics taken out, and leaves the other lines to ParagraphBuilder.
     */
    public function runsAfter(): array
    {
        return [FootnoteExtractor::class, QuoteDetector::class, TableDetector::class, ExplainingListDetector::class, VectorFigureStage::class];
    }

    public function runsBefore(): array
    {
        return [ParagraphBuilder::class];
    }

    public function apply(StructureDraft $draft): StructureDraft
    {
        $pitches = LinePitches::of($draft);
        $rightEdges = $this->usualRightEdgePerPage($draft->itemsBeforeTheDrawnTables());

        /** @var array<int, array{ListItemCandidate, int}> $itemsByFirstPosition */
        $itemsByFirstPosition = [];
        foreach ($this->lists($this->candidates($draft, $pitches, $rightEdges)) as $list) {
            $kept = $this->withoutStrayOrderedItems($list);

            foreach ($this->indentationRanks($kept) as $index => $rank) {
                $itemsByFirstPosition[$kept[$index]->firstPosition] = [$kept[$index], $rank + 1];
            }
        }

        if ($itemsByFirstPosition === []) {
            return $draft;
        }

        $items = [];
        $removedTexts = [];
        $skipUntil = -1;

        foreach ($draft->items as $position => $item) {
            if ($position <= $skipUntil) {
                continue;
            }

            if (isset($itemsByFirstPosition[$position])) {
                [$candidate, $level] = $itemsByFirstPosition[$position];
                $block = TextBlock::listItem($candidate->marker->label, $level, $candidate->text);
                $items[] = FlowItem::ofBlock($item->quoted ? $block->asQuote() : $block, $candidate->pageIndex, printedPage: $item->printedPage);
                $letter = $candidate->marker->letterOfTheBullet;
                $removedText = $letter === null ? null : RemovedText::tryToList($candidate->pageIndex + 1, $letter, RemovalReason::BulletWrittenAsALetter);

                if ($removedText !== null) {
                    $removedTexts[] = $removedText;
                }

                $skipUntil = $candidate->lastPosition;
                continue;
            }

            $items[] = $item;
        }

        return $draft->withItems($items)->withAddedRemovedTexts($removedTexts);
    }

    /**
     * @param list<FlowItem> $items
     *
     * @return array<int, float> page index => where a typical full line ends
     */
    private function usualRightEdgePerPage(array $items): array
    {
        $rights = [];
        foreach ($items as $item) {
            if ($item->line !== null) {
                $rights[$item->pageIndex][] = $item->line->right;
            }
        }

        $usual = [];
        foreach ($rights as $pageIndex => $pageRights) {
            sort($pageRights);
            $usual[$pageIndex] = $pageRights[(int) floor(self::USUAL_RIGHT_EDGE_PERCENTILE * (count($pageRights) - 1))];
        }

        return $usual;
    }

    /**
     * @param array<int, float> $rightEdges
     *
     * @return list<ListItemCandidate>
     */
    private function candidates(StructureDraft $draft, LinePitches $pitches, array $rightEdges): array
    {
        $items = $draft->items;
        $rows = RowsOfDrawnGrids::of($draft);
        $candidates = [];
        $isInList = false;
        $position = 0;
        $count = count($items);

        while ($position < $count) {
            $line = $items[$position]->line;
            $marker = $line === null ? null : ListMarker::ofLine($line);

            if ($marker === null || !($isInList || $this->mayStartAList($items, $position, $pitches, $rightEdges, $rows))) {
                $isInList = false;
                ++$position;
                continue;
            }

            $candidate = $this->candidateAt($draft, $position, $marker, $pitches, $rightEdges);
            $candidates[] = $candidate;
            $isInList = true;
            $position = $candidate->lastPosition + 1;
        }

        return $candidates;
    }

    /**
     * @param list<FlowItem>    $items
     * @param array<int, float> $rightEdges
     */
    private function mayStartAList(array $items, int $position, LinePitches $pitches, array $rightEdges, RowsOfDrawnGrids $rows): bool
    {
        $current = $items[$position];
        $line = $current->line;
        $previous = $items[$position - 1] ?? null;
        \assert($line !== null);

        if ($previous?->line === null || $this->endsASentence($previous->line->text) || $rows->mayAListBeginBelow($previous, $line)) {
            return true;
        }

        if ($previous->pageIndex === $current->pageIndex && $pitches->isABlankLineApart($previous, $current)) {
            return true;
        }

        // A line that stops far short of the usual right edge ends its paragraph ("Beilagen" above its dashes); a dash inside
        // a wrapped sentence follows a line that reaches the edge.
        $rightEdge = $rightEdges[$previous->pageIndex] ?? 0.0;

        if ($previous->pageIndex === $current->pageIndex && $rightEdge > $line->left
            && $previous->line->right - $line->left < self::SHORT_LINE_SHARE_OF_TEXT_WIDTH * ($rightEdge - $line->left) * self::SHARE_OF_THE_USUAL_WIDTH_OF_A_LINE_THAT_ENDS_ITS_PARAGRAPH) {
            return true;
        }

        $next = $items[$position + 1] ?? null;

        return $next?->line !== null && $next->pageIndex === $current->pageIndex && $next->line->left > $line->left + self::INDENT_TOLERANCE;
    }

    /**
     * The item that the marker line at the position begins, with the lines that go on with it (never over an emptied
     * scan page: its text comes in later).
     *
     * @param array<int, float> $rightEdges
     */
    private function candidateAt(StructureDraft $draft, int $position, ListMarker $marker, LinePitches $pitches, array $rightEdges): ListItemCandidate
    {
        $items = $draft->items;
        $emptiedPages = $draft->emptiedPages();
        $markerItem = $items[$position];
        $markerLine = $markerItem->line;
        \assert($markerLine !== null);

        $text = $marker->text;
        $lastPosition = $position;
        $hasHangingIndent = false;
        $textLeft = $marker->isOrdered() ? $this->textLeftOf($markerLine) : null;

        for ($next = $position + 1, $count = count($items); $next < $count; ++$next) {
            $line = $items[$next]->line;

            if ($line === null || ListMarker::ofLine($line) !== null || $items[$next]->quoted !== $markerItem->quoted
                || $emptiedPages->standsBetween($items[$lastPosition], $items[$next])
                || !$this->continuesItem($items[$lastPosition], $items[$next], $markerLine->left, $textLeft, $hasHangingIndent, $pitches)
                || $this->standsBelowTheEndOfTheList($items, $next, $pitches, $rightEdges)) {
                break;
            }

            $hasHangingIndent = $hasHangingIndent || $line->left > $markerLine->left + self::INDENT_TOLERANCE;
            $text = $this->lineJoiner->join($text, $line->text);
            $lastPosition = $next;
        }

        return new ListItemCandidate($marker, $text, $markerLine->left, $position, $lastPosition, $markerItem->pageIndex);
    }

    /**
     * Where the text of an item starts when the marker stands apart from it: "a." at 149 and the text at 181 are two
     * runs. Null when the marker and the text are one run, so that the start of the text is not known.
     */
    private function textLeftOf(LayoutLine $markerLine): ?float
    {
        $firstRun = $markerLine->runs[0] ?? null;
        $secondRun = $markerLine->runs[1] ?? null;

        return $firstRun !== null && $secondRun !== null && ListMarker::isOnlyAMarker(trim($firstRun->text)) ? $secondRun->left : null;
    }

    private function continuesItem(FlowItem $previous, FlowItem $current, float $markerLeft, ?float $textLeft, bool $hasHangingIndent, LinePitches $pitches): bool
    {
        $before = $previous->line;
        $line = $current->line;
        \assert($before !== null && $line !== null);

        if ($previous->pageIndex === $current->pageIndex && $pitches->isABlankLineApart($previous, $current)) {
            return false;
        }

        // Like a paragraph, an item that ends a sentence at the foot of a page ends there (a slide title may follow).
        if ($previous->pageIndex !== $current->pageIndex && $this->endsASentence($before->text)) {
            return false;
        }

        if ($textLeft !== null && $line->left > $textLeft + self::CLEARLY_FURTHER_RIGHT && $this->endsASentence($before->text)) {
            return false;
        }

        if ($line->left > $markerLeft + self::INDENT_TOLERANCE) {
            return true;
        }

        if ($line->left < $markerLeft - self::INDENT_TOLERANCE || $hasHangingIndent) {
            return false;
        }

        return !$this->endsASentence($before->text);
    }

    /**
     * The line at the position follows a sentence end with a small gap or below a clearly short line, and no marker
     * line follows it before the next blank line: the list is over, the line is text of its own (a signature).
     *
     * @param list<FlowItem>    $items
     * @param array<int, float> $rightEdges
     */
    private function standsBelowTheEndOfTheList(array $items, int $position, LinePitches $pitches, array $rightEdges): bool
    {
        $previous = $items[$position - 1];
        $current = $items[$position];
        $before = $previous->line;
        $line = $current->line;
        \assert($before !== null && $line !== null);

        if ($previous->pageIndex !== $current->pageIndex || !$this->endsASentence($before->text)
            || SentenceEnd::announcesWhatFollows($before->text)) {
            return false;
        }

        $rightEdge = $rightEdges[$previous->pageIndex] ?? 0.0;
        $isShort = $rightEdge > $line->left
            && $before->right - $line->left < self::SHORT_LINE_SHARE_OF_TEXT_WIDTH * ($rightEdge - $line->left);

        return ($isShort || $pitches->isMoreThanALineApart($previous, $current)) && !$this->aMarkerLineFollows($items, $position, $pitches);
    }

    /**
     * @param list<FlowItem> $items
     */
    private function aMarkerLineFollows(array $items, int $position, LinePitches $pitches): bool
    {
        $last = min(count($items) - 1, $position + self::MAX_LINES_TO_THE_NEXT_MARKER);

        for ($next = $position + 1; $next <= $last; ++$next) {
            $line = $items[$next]->line;

            if ($line === null || $items[$next]->pageIndex !== $items[$next - 1]->pageIndex || $pitches->isABlankLineApart($items[$next - 1], $items[$next])) {
                return false;
            }

            if (ListMarker::ofLine($line) !== null) {
                return true;
            }
        }

        return false;
    }

    private function endsASentence(string $text): bool
    {
        return SentenceEnd::isAt($text);
    }

    /**
     * Candidates that follow each other directly form one list.
     *
     * @param list<ListItemCandidate> $candidates
     *
     * @return list<non-empty-list<ListItemCandidate>>
     */
    private function lists(array $candidates): array
    {
        $lists = [];
        $previous = null;

        foreach ($candidates as $candidate) {
            if ($previous !== null && $previous->isFollowedDirectlyBy($candidate)) {
                $lists[array_key_last($lists)][] = $candidate;
            } else {
                $lists[] = [$candidate];
            }

            $previous = $candidate;
        }

        return $lists;
    }

    /**
     * @param non-empty-list<ListItemCandidate> $list
     *
     * @return list<ListItemCandidate> the bullets and the numbered or lettered items that count up from 1 (or a)
     */
    private function withoutStrayOrderedItems(array $list): array
    {
        $ranks = $this->indentationRanks($list);
        $keep = [];
        $sequences = [];

        foreach ($list as $index => $candidate) {
            if ($candidate->marker->isOrdered()) {
                $sequences[$candidate->marker->style . '|' . $ranks[$index]][] = $index;
            } else {
                $keep[$index] = true;
            }
        }

        foreach ($sequences as $indexes) {
            $run = [];

            foreach ($indexes as $index) {
                $ordinal = $list[$index]->marker->ordinal;

                if ($run !== [] && $ordinal === $list[$run[array_key_last($run)]]->marker->ordinal + 1) {
                    $run[] = $index;
                    continue;
                }

                $this->keepRun($keep, $run);
                $run = $ordinal === 1 ? [$index] : [];
            }

            $this->keepRun($keep, $run);
        }

        ksort($keep);

        return array_values(array_intersect_key($list, $keep));
    }

    /**
     * @param array<int, true> $keep
     * @param list<int>        $run
     */
    private function keepRun(array &$keep, array $run): void
    {
        if (count($run) >= self::MIN_ORDERED_RUN) {
            foreach ($run as $index) {
                $keep[$index] = true;
            }
        }
    }

    /**
     * The indentation rank of each marker, 0 for the leftmost, per page of the list (see the class comment).
     *
     * @param list<ListItemCandidate> $list
     *
     * @return list<int>
     */
    private function indentationRanks(array $list): array
    {
        $indexesByPage = [];
        foreach ($list as $index => $candidate) {
            $indexesByPage[$candidate->pageIndex][] = $index;
        }

        $ranks = [];
        $seenIndexes = [];
        foreach ($indexesByPage as $indexes) {
            $pageCandidates = array_map(static fn(int $index): ListItemCandidate => $list[$index], $indexes);
            $pageRanks = $this->indentationRanksAmong($pageCandidates);
            $anchoredRanks = [];
            foreach ($indexes as $position => $index) {
                $seenIndex = $this->indexSeenAtTheMarginOf($list[$index]->markerLeft, $list, $seenIndexes);
                $anchoredRanks[$position] = $seenIndex === null ? null : $ranks[$seenIndex];
            }

            foreach ($this->ranksOfAPage($pageRanks, $anchoredRanks) as $position => $rank) {
                $ranks[$indexes[$position]] = $rank;
            }

            array_push($seenIndexes, ...$indexes);
        }

        ksort($ranks);

        return array_values($ranks);
    }

    /**
     * The ranks of the items of one page: the rank of the earlier item at the same margin where there is one, the page
     * rank moved by the offset of the first such item for the others. When that would change the order of the page (an
     * item further right with the same or a lower rank, or a negative rank), the anchors are ignored and the items keep
     * their ranks within the page.
     *
     * @param array<int, int>      $pageRanks     the rank of each item among the items of its page, by position
     * @param array<int, int|null> $anchoredRanks the rank of the earlier item at the same margin, null where there is none
     *
     * @return array<int, int>
     */
    private function ranksOfAPage(array $pageRanks, array $anchoredRanks): array
    {
        $firstAnchored = null;
        foreach ($anchoredRanks as $position => $anchoredRank) {
            if ($anchoredRank !== null) {
                $firstAnchored = $position;
                break;
            }
        }

        if ($firstAnchored === null) {
            return $pageRanks;
        }

        $offset = $anchoredRanks[$firstAnchored] - $pageRanks[$firstAnchored];
        $moved = [];
        foreach ($pageRanks as $position => $pageRank) {
            $rankWithoutAnchor = $pageRank + $offset;
            $moved[$position] = $anchoredRanks[$position] ?? $rankWithoutAnchor;
        }

        return $this->keepsTheOrderOf($pageRanks, $moved) ? $moved : $pageRanks;
    }

    /**
     * Whether the moved ranks are not negative and rise strictly exactly where the page ranks rise.
     *
     * @param array<int, int> $pageRanks
     * @param array<int, int> $moved
     */
    private function keepsTheOrderOf(array $pageRanks, array $moved): bool
    {
        foreach ($pageRanks as $first => $firstRank) {
            foreach ($pageRanks as $second => $secondRank) {
                if ($moved[$first] < 0 || $moved[$second] < 0) {
                    return false;
                }

                if ($firstRank < $secondRank && $moved[$first] >= $moved[$second]) {
                    return false;
                }

                if ($firstRank === $secondRank && $moved[$first] !== $moved[$second]) {
                    return false;
                }
            }
        }

        return true;
    }

    /**
     * The latest earlier item at the same indentation (within the tolerance), null when there is none.
     *
     * @param list<ListItemCandidate> $list
     * @param list<int>               $seenIndexes
     */
    private function indexSeenAtTheMarginOf(float $left, array $list, array $seenIndexes): ?int
    {
        for ($position = count($seenIndexes) - 1; $position >= 0; --$position) {
            if (abs($list[$seenIndexes[$position]]->markerLeft - $left) <= self::INDENT_TOLERANCE) {
                return $seenIndexes[$position];
            }
        }

        return null;
    }

    /**
     * The rank of each candidate among the given candidates alone, 0 for the leftmost (indentations closer than the tolerance share a rank).
     *
     * @param list<ListItemCandidate> $list
     *
     * @return list<int>
     */
    private function indentationRanksAmong(array $list): array
    {
        $lefts = array_map(static fn(ListItemCandidate $candidate): float => $candidate->markerLeft, $list);
        $distinctLefts = array_unique($lefts);
        sort($distinctLefts);

        $rankByLeft = [];
        $rank = 0;
        $previousLeft = null;
        foreach ($distinctLefts as $left) {
            if ($previousLeft !== null && $left - $previousLeft > self::INDENT_TOLERANCE) {
                ++$rank;
            }

            $rankByLeft[(string) $left] = $rank;
            $previousLeft = $left;
        }

        return array_map(static fn(float $left): int => $rankByLeft[(string) $left], $lefts);
    }
}
