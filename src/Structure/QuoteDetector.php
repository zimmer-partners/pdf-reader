<?php

declare(strict_types=1);

namespace PdfReader\Structure;

use PdfReader\Document\FootnoteMarker;
use PdfReader\Layout\LayoutLine;

/**
 * Marks the lines that quote another text, so that ListDetector and ParagraphBuilder build quoted blocks from them.
 * The letters of the Regierungsrat quote in two ways:
 *
 * - The text of the question or motion they answer: set apart from the body text (smaller, indented or both), from an
 *   opening guillemet to a closing one, usually behind the name of its author ("... Christoph Hochuli»"). It starts
 *   below a gap after body text, below a heading or at the top of a page, but only on a page that shows the body style
 *   (a page with another margin or an appendix in a small size, where every line stands apart, starts none), and has
 *   paragraphs, lists and page breaks of its own. Everything from its first line to
 *   the last line that ends with a closing guillemet is the quote, as long as no line in the body style comes between.
 * - Each question again above its answer: lines in italics that start with the number of the question ("1.", "5.1"),
 *   a letter ("a."), a bullet or a quotation mark. Other italics are no quote: the items of a law below their italic
 *   lead-in ("... regelt durch Verordnung:" / "a) ...;"), the name of a law, the formulas and the paragraphs
 *   of a draft law ("Keine Änderung anderer Erlasse.", "¹ Der Regierungsrat ..."), a note. A document set mostly in
 *   italics has no italic quotes.
 *
 * Indentation alone tells nothing: list items and signatures are indented, too. Runs after FootnoteExtractor (the notes
 * of a quoted text are gone by then) and before the stages that turn lines into blocks.
 */
final class QuoteDetector implements OrderedStage
{
    private const SIZE_TOLERANCE = 0.5;
    /** Pixels a line must stand right of the body text to count as indented. */
    private const CLEARLY_INDENTED = 8.0;
    private const MAX_LINES_OF_A_QUOTE = 400;
    private const MAX_ITALIC_SHARE_OF_A_DOCUMENT = 0.5;
    private const OPENING_GUILLEMET = '«';
    private const CLOSING_GUILLEMET_AT_THE_END_PATTERN = '/»[.,;]?$/u';
    /** The number of a sub-question ("5.1", "1.1.") or an opening quotation mark; simple numbers and bullets are list markers. */
    private const QUOTE_START_PATTERN = '/^(?:\d{1,2}(?:\.\d{1,2})+\.?\s+\S|[«"„“])/u';

    /**
     * The notes of a quoted text are gone, and the lines are marked before they become blocks.
     */
    public function runsAfter(): array
    {
        return [FootnoteExtractor::class];
    }

    public function runsBefore(): array
    {
        return [ListDetector::class, ParagraphBuilder::class];
    }

    public function apply(StructureDraft $draft): StructureDraft
    {
        $pitches = LinePitches::of($draft);
        $quotedPositions = $this->positionsBetweenGuillemets($draft, $pitches) + $this->positionsInItalics($draft, $pitches);

        if ($quotedPositions === []) {
            return $draft;
        }

        // A line in a cell of a drawn grid is the text of the cell, however it is set.
        // A stage with the conventions of the profile has judged the regions; without one before it they are judged here
        // for this question alone.
        $drawnGridLines = DrawnGridLines::of(GraphicRegionFilter::judgeRegionsUnlessAlreadyJudged($draft, new AmountText()));
        $items = [];

        foreach ($draft->items as $position => $item) {
            $isInACell = $item->line !== null && isset($drawnGridLines[spl_object_id($item->line)]);
            $items[] = isset($quotedPositions[$position]) && !$isInACell ? $item->asQuoted() : $item;
        }

        return $draft->withItems($items);
    }

    /**
     * @return array<int, true> the positions of the lines of quoted texts between guillemets
     */
    private function positionsBetweenGuillemets(StructureDraft $draft, LinePitches $pitches): array
    {
        $bodySize = GraphicRegionFilter::bodyFontSize($draft->items);
        $bodyLeft = $this->leftEdgeOfTheBody($draft, $bodySize);
        $standsApart = static fn(LayoutLine $line): bool => $line->fontSize < $bodySize - self::SIZE_TOLERANCE
            || $line->left > $bodyLeft + self::CLEARLY_INDENTED;

        $positions = [];
        $count = count($draft->items);

        for ($position = 0; $position < $count; ++$position) {
            $line = $draft->items[$position]->line;

            if ($line === null || !str_starts_with($line->text, self::OPENING_GUILLEMET) || !$standsApart($line)
                || !$this->startsBelowTheBody($draft, $position, $standsApart, $pitches)) {
                continue;
            }

            $last = $this->lastLineOfTheQuote($draft, $position, $standsApart);

            if ($last === null) {
                continue;
            }

            for ($quoted = $position; $quoted <= $last; ++$quoted) {
                if ($draft->items[$quoted]->line !== null) {
                    $positions[$quoted] = true;
                }
            }

            $position = $last;
        }

        return $positions;
    }

    /**
     * The quote starts a part of its own: below a gap after a line in the body style, or at the top of a page or below
     * a block (a heading) when its page shows the body style at all. A wrapped line of a list item that happens to start
     * with a guillemet follows its line directly; on a page where every line stands apart from the body text of the
     * document (another margin, an appendix in a small size) nothing tells a quote from the text.
     *
     * @param \Closure(LayoutLine): bool $standsApart
     */
    private function startsBelowTheBody(StructureDraft $draft, int $position, \Closure $standsApart, LinePitches $pitches): bool
    {
        $current = $draft->items[$position];
        $above = $draft->items[$position - 1] ?? null;

        if ($above?->line === null || $above->pageIndex !== $current->pageIndex) {
            return $this->pageShowsTheBodyStyle($draft, $current->pageIndex, $standsApart);
        }

        return !$standsApart($above->line) && $pitches->isMoreThanALineApart($above, $current);
    }

    /**
     * @param \Closure(LayoutLine): bool $standsApart
     */
    private function pageShowsTheBodyStyle(StructureDraft $draft, int $pageIndex, \Closure $standsApart): bool
    {
        foreach ($draft->items as $item) {
            if ($item->pageIndex === $pageIndex && $item->line !== null && !$standsApart($item->line)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param \Closure(LayoutLine): bool $standsApart
     *
     * @return int|null the position of the last line that ends with a closing guillemet before the body text goes on
     */
    private function lastLineOfTheQuote(StructureDraft $draft, int $first, \Closure $standsApart): ?int
    {
        $last = null;
        $end = min(count($draft->items), $first + self::MAX_LINES_OF_A_QUOTE);

        for ($position = $first; $position < $end; ++$position) {
            $line = $draft->items[$position]->line;

            if ($line === null) {
                continue;
            }

            if (!$standsApart($line)) {
                break;
            }

            if (preg_match(self::CLOSING_GUILLEMET_AT_THE_END_PATTERN, FootnoteMarker::strip($line->text)) === 1) {
                $last = $position;
            }
        }

        return $last;
    }

    /**
     * Where most lines in the size of the body text start.
     */
    private function leftEdgeOfTheBody(StructureDraft $draft, float $bodySize): float
    {
        $counts = [];
        foreach ($draft->items as $item) {
            if ($item->line !== null && abs($item->line->fontSize - $bodySize) <= self::SIZE_TOLERANCE) {
                $key = (string) round($item->line->left);
                $counts[$key] = ($counts[$key] ?? 0) + 1;
            }
        }

        return $counts === [] ? 0.0 : (float) array_search(max($counts), $counts, false);
    }

    /**
     * @return array<int, true> the positions of the lines of quotes in italics
     */
    private function positionsInItalics(StructureDraft $draft, LinePitches $pitches): array
    {
        $positions = [];
        $group = [];
        $italicCharacters = 0;
        $allCharacters = 0;
        $emptiedPages = $draft->emptiedPages();

        foreach ($draft->items as $position => $item) {
            $line = $item->line;
            $isItalic = $line !== null && $this->isInItalics($line);

            if ($line !== null) {
                $allCharacters += mb_strlen($line->text);
                $italicCharacters += $isItalic ? mb_strlen($line->text) : 0;
            }

            $lastOfTheGroup = $group === [] ? null : $group[array_key_last($group)];

            if ($isItalic && $lastOfTheGroup === $position - 1 && $this->continuesTheGroup($draft->items[$lastOfTheGroup], $item, $pitches, $emptiedPages)) {
                $group[] = $position;
                continue;
            }

            $positions += $this->quotedPositionsOf($draft, $group);
            $group = $isItalic ? [$position] : [];
        }

        $positions += $this->quotedPositionsOf($draft, $group);

        return $italicCharacters > self::MAX_ITALIC_SHARE_OF_A_DOCUMENT * $allCharacters ? [] : $positions;
    }

    /**
     * Every piece of the line with letters is in italics; a number or a marker in front may be upright.
     */
    private function isInItalics(LayoutLine $line): bool
    {
        $hasItalicLetters = false;

        foreach ($line->runs as $run) {
            if (preg_match('/\p{L}/u', $run->text) !== 1) {
                continue;
            }

            if (!$run->italic) {
                return false;
            }

            $hasItalicLetters = true;
        }

        return $hasItalicLetters;
    }

    /**
     * The next italic line, which follows the last line of the group in the flow, goes on with it without a blank line,
     * or at the top of the next page (not over an emptied scan page).
     */
    private function continuesTheGroup(FlowItem $previous, FlowItem $current, LinePitches $pitches, EmptiedPages $emptiedPages): bool
    {
        \assert($previous->line !== null && $current->line !== null);

        if ($previous->pageIndex !== $current->pageIndex) {
            return !SentenceEnd::isAt($previous->line->text) && !$emptiedPages->standsBetween($previous, $current);
        }

        $distance = $current->line->top - $previous->line->top;

        return $distance > 0.0 && !$pitches->isABlankLineApart($previous, $current);
    }

    /**
     * @param list<int> $group positions of italic lines that belong together
     *
     * @return array<int, true>
     */
    private function quotedPositionsOf(StructureDraft $draft, array $group): array
    {
        if ($group === []) {
            return [];
        }

        $firstLine = $draft->items[$group[0]]->line;
        $above = $draft->items[$group[0] - 1] ?? null;
        \assert($firstLine !== null);

        // An italic line right above the group that announces it is its lead-in ("Der Regierungsrat regelt durch
        // Verordnung:"): one italic text, no question.
        if ($above?->line !== null && $this->isInItalics($above->line) && SentenceEnd::announcesWhatFollows($above->line->text)) {
            return [];
        }

        $startsLikeAQuote = ListMarker::ofLine($firstLine) !== null
            || preg_match(self::QUOTE_START_PATTERN, FootnoteMarker::strip($firstLine->text)) === 1;

        return $startsLikeAQuote ? array_fill_keys($group, true) : [];
    }
}
