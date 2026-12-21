<?php

declare(strict_types=1);

namespace PdfReader\Structure;

use PdfReader\Layout\LayoutLine;
use PdfReader\Layout\LayoutRun;
use PdfReader\Layout\Region;
use PdfReader\Layout\RegionKind;

/**
 * Finds the glosses of a document: short notes in the margin beside the body text (a few words that name what the
 * paragraph beside them is about, hyphenated at the line end, one to a few lines). The reader makes one line of a body
 * line and the gloss beside it, so a gloss would be woven into the paragraph, word by word.
 *
 * A page has glosses on one side (right of the body text, or left of it: bound reports set them on the outer margin) when
 *  - its body text has edges (BodyEdges: of its own, or of a page beside it);
 *  - the space from the edge to the outermost text of the page on that side is narrower than the body text (a wider one is
 *    a column of the page, charts beside text set in its other half);
 *  - runs stand beyond the edge, a good half line height away from it and not more than ten line heights (a chart label
 *    far from the text is no gloss), of at most six words and forty characters, that
 *    are no numbers (the first line of a gloss has a word of three letters, and fewer than half
 *    of its characters are digits) and stand on a line with at least forty characters of body text on its other side;
 *  - two lines of them share their left or their right edge (left-aligned or right-aligned glosses);
 *  - the lines are no part of a table (the column analysis found none there) and the gloss has no footnote marker.
 * The lines below the first line of a gloss that carry nothing else (the gloss is longer than the text beside it) are part
 * of it when they follow with at most one and two thirds line heights of the smaller of the two lines (a bullet line is taller
 * than its gloss line; a gloss that starts beside the next bullet is another one); a line that goes on may be a number
 * ("2032/33"). A chain of more than eight lines or of more than 160 characters is no gloss (a sidebar). A page with glosses on both sides keeps the side with more
 * gloss lines. On the left more than half of the glosses of a page must wrap (have at least two lines): the terms of a
 * glossary and the labels of a form stand left of their text, one line each, and are no glosses. That is decided on the
 * glosses near the text; on a page that passes, the lines of the gloss column far from the text are glosses, too (the short
 * tags of a report that has a few that wrap).
 *
 * @internal Stage helper of the standard profile; the class is not part of the public API.
 */
final class MarginGlossFinder
{
    private const MIN_OFFSET_IN_LINE_HEIGHTS = 0.5;
    private const MAX_GAP_TO_THE_EDGE_IN_LINE_HEIGHTS = 10.0;
    private const MAX_GAP_WITHIN_A_GLOSS_IN_LINE_HEIGHTS = 3.0;
    private const MAX_WORDS = 6;
    private const MAX_CHARACTERS = 40;
    /** One less than a long run of BodyEdges: a longer line would be taken for body text and move the edge of the page. */
    private const MAX_CHARACTERS_OF_A_CONTINUATION = 44;
    private const MAX_WORDS_OF_A_CONTINUATION = 10;
    private const MIN_CHARACTERS_BESIDE = 40;
    private const MAX_DIGIT_SHARE = 0.5;
    private const WORD_PATTERN = '/\p{L}{3}/u';
    private const SHARED_EDGE_TOLERANCE_PIXELS = 4.0;
    private const MAX_DISTANCE_IN_LINE_HEIGHTS = 1.65;
    private const MAX_DISTANCE_TO_A_CUTTING_LINE_IN_LINE_HEIGHTS = 2.5;
    private const MAX_LINES = 8;
    private const MAX_GLOSS_CHARACTERS = 160;
    private const MIN_LINES_OF_A_WRAPPED_GLOSS = 2;
    private const MAX_WORDS_OF_A_COLUMN_HEADING = 3;
    private const MIN_LINES_SHARING_AN_EDGE = 2;
    private const FOOTNOTE_MARKER_PATTERN = '/[\x{E000}\x{E001}]/u';

    public function __construct(private readonly LineJoiner $lineJoiner) {}

    /**
     * @return list<MarginGloss> the glosses of the document in the order of the flow
     */
    public function findAll(StructureDraft $draft): array
    {
        $positionsByPage = RegionLines::collectPositionsByPage($draft->items);
        $edges = BodyEdges::ofPages($draft->items, $positionsByPage);
        $glosses = [];
        $isRightTable = false;
        $isLeftTable = false;
        $emptiedPages = $draft->emptiedPages();
        $previousPageIndex = -1;

        foreach ($positionsByPage as $pageIndex => $positions) {
            // A table of two columns does not go on over an emptied scan page: its text comes in later.
            $isAfterAScanPage = $emptiedPages->standsBetweenPages($previousPageIndex, $pageIndex);
            $previousPageIndex = $pageIndex;

            if ($isAfterAScanPage || !isset($edges[$pageIndex])) {
                $isRightTable = false;
                $isLeftTable = false;
            }

            if (!isset($edges[$pageIndex])) {
                continue;
            }

            $regions = $draft->columnRegions[$pageIndex] ?? [];
            $rightEdge = new MarginEdge(MarginSide::Right, $edges[$pageIndex]->right);
            $leftEdge = new MarginEdge(MarginSide::Left, $edges[$pageIndex]->left);
            $isRightAMargin = $this->isAMargin($draft->items, $positions, $rightEdge, $edges[$pageIndex]);
            $isLeftAMargin = $this->isAMargin($draft->items, $positions, $leftEdge, $edges[$pageIndex]);
            $right = $isRightAMargin ? $this->findOfSide($draft->items, $positions, $rightEdge, $regions, false) : [];
            $leftNearTheText = $isLeftAMargin ? $this->findOfSide($draft->items, $positions, $leftEdge, $regions, false) : [];
            // A table of two columns goes on over the page break: the next page, if it has chains, is part of it.
            $isRightTable = $right === null || ($isRightTable && $right !== []);
            $isLeftTable = $leftNearTheText === null || ($isLeftTable && $leftNearTheText !== []);
            $onTheRight = $isRightTable ? [] : $right;
            $onTheLeft = $isLeftTable || !$isLeftAMargin ? [] : $this->findGlossesOfTheLeft($draft->items, $positions, $leftEdge, $regions, $leftNearTheText);

            array_push($glosses, ...($this->countLines($onTheLeft) > $this->countLines($onTheRight) ? $onTheLeft : $onTheRight));
        }

        return $glosses;
    }

    /**
     * @param list<FlowItem> $items
     * @param list<int>      $positions the positions of the line items of the page
     * @param list<Region>   $regions
     *
     * @param bool         $usesTheGlossColumn whether the runs of the gloss column of the left margin are glosses however far they stand
     *                                         from the text
     *
     * @return ?list<MarginGloss> null where the page holds a table of two columns beside which the glosses would stand
     */
    private function findOfSide(array $items, array $positions, MarginEdge $edge, array $regions, bool $usesTheGlossColumn): ?array
    {
        $edge = $usesTheGlossColumn ? $edge->withGlossColumn($this->findGlossColumn($items, $positions, $edge, $regions)) : $edge;
        $chains = $this->collectChains($items, $positions, $edge, $regions);

        foreach ($chains as $chain) {
            if ($this->standsBelowColumnHeadings($items, $positions, $chain, $edge)) {
                return null;
            }
        }

        $chains = array_values(array_filter($chains, fn(array $chain): bool => !$this->isCutByOtherMarginLines($items, $positions, $chain, $chains, $edge)));
        $chains = $this->withoutLongStacks($chains);
        $chains = array_values(array_filter($chains, fn(array $chain): bool => !$this->hasAFootnoteMarker($chain) && mb_strlen($this->textOfChain($chain)) <= self::MAX_GLOSS_CHARACTERS));

        if (!$this->hasTwoLinesSharingAnEdge($chains)) {
            return [];
        }

        return array_map(fn(array $chain): MarginGloss => $this->buildGloss($items, $chain, $edge->side), $chains);
    }

    /**
     * Whether the space beside the body text, from its edge to the outermost text of the page on that side, is narrower than
     * the body text: a margin is. A wider space is a column of the page (charts beside text set in the other half), and the
     * titles of its charts are no glosses.
     *
     * @param list<FlowItem> $items
     * @param list<int>      $positions the positions of the line items of the page
     */
    private function isAMargin(array $items, array $positions, MarginEdge $edge, BodyEdges $body): bool
    {
        $outermost = $edge->position;

        foreach ($positions as $position) {
            foreach ($items[$position]->line->runs ?? [] as $run) {
                $outermost = $edge->side === MarginSide::Left ? min($outermost, $run->left) : max($outermost, $run->right);
            }
        }

        return abs($outermost - $edge->position) < $body->right - $body->left;
    }

    /**
     * The terms of a glossary or the labels of a form stand left of their text, too, but each in a line: a gloss of a report is
     * set in a narrow column and wraps, mostly. The page passes when more than half of the glosses wrap, near the text or
     * with those of the gloss column far from it (one tag alone, a page of tags with a few that wrap).
     *
     * @param list<FlowItem>    $items
     * @param list<int>         $positions
     * @param list<Region>      $regions
     * @param ?list<MarginGloss> $nearTheText the glosses of the page that stand near the text; null where they stand beside a table
     *
     * @return list<MarginGloss>
     */
    private function findGlossesOfTheLeft(array $items, array $positions, MarginEdge $edge, array $regions, ?array $nearTheText): array
    {
        $inTheColumn = $this->findOfSide($items, $positions, $edge, $regions, true) ?? [];

        return $this->hasMostlyWrappedGlosses($nearTheText ?? []) || $this->hasMostlyWrappedGlosses($inTheColumn) ? $inTheColumn : [];
    }

    /**
     * @param list<MarginGloss> $glosses
     */
    private function hasMostlyWrappedGlosses(array $glosses): bool
    {
        $wrapped = count(array_filter($glosses, static fn(MarginGloss $gloss): bool => count($gloss->linesWithoutGloss) >= self::MIN_LINES_OF_A_WRAPPED_GLOSS));

        return 2 * $wrapped > count($glosses);
    }

    /**
     * @param list<MarginGloss> $glosses
     */
    private function countLines(array $glosses): int
    {
        return array_sum(array_map(static fn(MarginGloss $gloss): int => count($gloss->linesWithoutGloss), $glosses));
    }

    /**
     * Whether the line above the chain is the heading row of a table of two columns ("Begriff  Erläuterung", bold, a word or
     * three in the column of the glosses and in the column of the text, a word of letters there: a bold row of totals, "Total
     * 256.3 0.0 256.3", is none): the lines below are its first column, not glosses.
     * So are those of the pages that follow with chains on that side (the table goes on over the page break, not over an
     * emptied scan page).
     *
     * @param list<FlowItem>                        $items
     * @param list<int>                             $positions the positions of the line items of the page
     * @param non-empty-array<int, list<LayoutRun>> $chain
     */
    private function standsBelowColumnHeadings(array $items, array $positions, array $chain, MarginEdge $edge): bool
    {
        $index = array_search(array_key_first($chain), $positions, true);
        $line = is_int($index) && $index > 0 ? $items[$positions[$index - 1]]->line : null;
        $split = $line === null ? null : $this->splitAtTheEdge($line, $edge, false);

        return $line !== null && $line->bold && $split !== null && $split['body'] !== []
            && preg_match(self::WORD_PATTERN, $this->textOf($split['body'])) === 1
            && preg_match_all('/\S+/u', $this->textOf($split['gloss'])) <= self::MAX_WORDS_OF_A_COLUMN_HEADING
            && preg_match_all('/\S+/u', $this->textOf($split['body'])) <= self::MAX_WORDS_OF_A_COLUMN_HEADING;
    }

    /**
     * Whether a line right above or below the chain has text in the margin that is no part of a gloss: the chain is a piece of
     * a longer text in the margin (a sidebar with a portrait caption), and a piece of it would be half a gloss.
     *
     * @param list<FlowItem>                                     $items
     * @param list<int>                                          $positions the positions of the line items of the page
     * @param non-empty-array<int, list<LayoutRun>>              $chain
     * @param list<non-empty-array<int, list<LayoutRun>>>        $chains    all chains of the page on this side
     */
    private function isCutByOtherMarginLines(array $items, array $positions, array $chain, array $chains, MarginEdge $edge): bool
    {
        $index = (int) array_search(array_key_first($chain), $positions, true);
        $lastIndex = (int) array_search(array_key_last($chain), $positions, true);

        foreach ([[$index - 1, $index], [$lastIndex + 1, $lastIndex]] as [$neighbourIndex, $chainIndex]) {
            $neighbour = isset($positions[$neighbourIndex]) ? $items[$positions[$neighbourIndex]]->line : null;
            $inChain = $items[$positions[$chainIndex]]->line;

            if ($neighbour === null || $inChain === null || $this->isInAChain($positions[$neighbourIndex], $chains)) {
                continue;
            }

            $distance = abs($neighbour->top - $inChain->top);

            if ($distance <= self::MAX_DISTANCE_TO_A_CUTTING_LINE_IN_LINE_HEIGHTS * min($neighbour->height, $inChain->height) && $this->splitAtTheEdge($neighbour, $edge, false) !== null) {
                return true;
            }
        }

        return false;
    }

    /**
     * Chains that follow each other line by line are one stack of margin text: a stack of more than eight lines is a piece of a
     * sidebar, none of its chains is a gloss (two glosses beside neighbouring bullets are a short stack).
     *
     * @param list<non-empty-array<int, list<LayoutRun>>> $chains in the order of the page
     *
     * @return list<non-empty-array<int, list<LayoutRun>>>
     */
    private function withoutLongStacks(array $chains): array
    {
        $kept = [];
        $stack = [];

        foreach ([...$chains, null] as $chain) {
            if ($chain !== null && $stack !== [] && array_key_first($chain) === array_key_last($stack[array_key_last($stack)]) + 1) {
                $stack[] = $chain;
                continue;
            }

            if (array_sum(array_map('count', $stack)) <= self::MAX_LINES) {
                array_push($kept, ...$stack);
            }

            $stack = $chain === null ? [] : [$chain];
        }

        return $kept;
    }

    /**
     * @param list<non-empty-array<int, list<LayoutRun>>> $chains
     */
    private function isInAChain(int $position, array $chains): bool
    {
        foreach ($chains as $chain) {
            if (isset($chain[$position])) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param list<FlowItem>              $items
     * @param non-empty-array<int, list<LayoutRun>> $chain position => the gloss runs of the line
     */
    private function buildGloss(array $items, array $chain, MarginSide $side): MarginGloss
    {
        $lines = [];
        $text = '';

        foreach ($chain as $position => $glossRuns) {
            $line = $items[$position]->line;
            \assert($line !== null);
            $lines[$position] = $this->withoutRuns($line, $glossRuns, $side);
            $lineText = $this->textOf($glossRuns);
            $text = $text === '' ? $lineText : $this->lineJoiner->join($text, $lineText);
        }

        return new MarginGloss($lines, array_key_first($chain), $text);
    }

    /**
     * @param list<FlowItem> $items
     * @param list<int>      $positions
     * @param list<Region>   $regions
     *
     * @return list<non-empty-array<int, list<LayoutRun>>> chains of consecutive lines: position => the gloss runs of the line
     */
    private function collectChains(array $items, array $positions, MarginEdge $edge, array $regions): array
    {
        $chains = [];
        $chain = [];

        foreach ($positions as $position) {
            $line = $items[$position]->line;
            \assert($line !== null);
            $continues = $chain !== [] && $this->isCloseToTheLastOf($chain, $position, $items, $line);
            $glossRuns = $this->isInTable($line, $regions) ? null : $this->findGlossRuns($line, $edge, $continues);

            // A gloss beside text that does not continue the one above is the start of another gloss.
            if ($chain !== [] && ($glossRuns === null || !$continues)) {
                $chains[] = $chain;
                $chain = [];
            }

            if ($glossRuns !== null) {
                $chain[$position] = $glossRuns;
            }
        }

        return $chain === [] ? $chains : [...$chains, $chain];
    }

    /**
     * @param non-empty-array<int, list<LayoutRun>> $chain
     * @param list<FlowItem>                        $items
     */
    private function isCloseToTheLastOf(array $chain, int $position, array $items, LayoutLine $line): bool
    {
        $last = $items[array_key_last($chain)]->line;
        \assert($last !== null);

        return array_key_last($chain) === $position - 1 && $line->top - $last->top <= self::MAX_DISTANCE_IN_LINE_HEIGHTS * min($line->height, $last->height);
    }

    /**
     * The left edge of the column the glosses of the left margin are set in: the edge that most of the short runs left of the
     * body text share (beside body text of a line). A gloss that starts there may stand far from the text.
     *
     * @param list<FlowItem> $items
     * @param list<int>      $positions
     * @param list<Region>   $regions
     */
    private function findGlossColumn(array $items, array $positions, MarginEdge $edge, array $regions): ?float
    {
        if ($edge->side !== MarginSide::Left) {
            return null;
        }

        $lefts = [];
        foreach ($positions as $position) {
            $line = $items[$position]->line;
            \assert($line !== null);
            $split = $this->isInTable($line, $regions) ? null : $this->splitAtTheEdge($line, $edge, false);
            $isCandidate = $split !== null && !$this->hasAGapWithinTheGloss($split['gloss'], $line->height)
                && $this->isCandidateOfTheColumn($split, isset($lefts[$position - 1]));

            if ($isCandidate) {
                $lefts[$position] = $split['gloss'][0]->left;
            }
        }

        return MarginEdge::findSharedLeftEdge(array_values($lefts));
    }

    /**
     * @param array{gloss: list<LayoutRun>, body: list<LayoutRun>} $split
     * @param bool                                                 $followsACandidate the line below the line of a candidate: no text needs to stand beside it
     */
    private function isCandidateOfTheColumn(array $split, bool $followsACandidate): bool
    {
        if ($split['body'] === []) {
            return $followsACandidate && $this->isShortNote($split['gloss'], false);
        }

        return mb_strlen(trim($this->textOf($split['body']))) >= self::MIN_CHARACTERS_BESIDE && $this->isShortNote($split['gloss'], true);
    }

    /**
     * @param list<Region> $regions
     */
    private function isInTable(LayoutLine $line, array $regions): bool
    {
        foreach ($regions as $region) {
            if (in_array($region->kind, [RegionKind::Table, RegionKind::TextCells, RegionKind::AmountGrid], true) && $line->top >= $region->top && $line->top <= $region->bottom) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param bool $continuesAGloss the line follows a line of a gloss closely: the text beside it may be as short as it
     *                              likes, even none, and the gloss may be a number
     *
     * @return ?list<LayoutRun> the gloss runs of the line: those beyond the edge of the body text, beside text of the
     *                          line (or alone on a line that continues a gloss)
     */
    private function findGlossRuns(LayoutLine $line, MarginEdge $edge, bool $continuesAGloss): ?array
    {
        $split = $this->splitAtTheEdge($line, $edge, !$continuesAGloss);

        if ($split === null || $line->text !== $this->textOf($line->runs) || $this->hasAGapWithinTheGloss($split['gloss'], $line->height)) {
            return null;
        }

        if ($split['body'] === []) {
            return $continuesAGloss && $this->isShortNote($split['gloss'], false) ? $split['gloss'] : null;
        }

        if (!$continuesAGloss && mb_strlen(trim($this->textOf($split['body']))) < self::MIN_CHARACTERS_BESIDE) {
            return null;
        }

        return $this->isShortNote($split['gloss'], !$continuesAGloss) ? $split['gloss'] : null;
    }

    /**
     * A gloss is one text in one column: the boxes of an organisation chart that stand beside each other are no gloss.
     *
     * @param list<LayoutRun> $glossRuns
     */
    private function hasAGapWithinTheGloss(array $glossRuns, float $lineHeight): bool
    {
        for ($index = 1; $index < count($glossRuns); ++$index) {
            if ($glossRuns[$index]->left - $glossRuns[$index - 1]->right > self::MAX_GAP_WITHIN_A_GLOSS_IN_LINE_HEIGHTS * $lineHeight) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param bool $limitsTheGap whether a gloss far from the edge is none (a chart label); a line that goes on a gloss is
     *                           measured by its own, perhaps small, height and needs no limit
     *
     * @return ?array{gloss: list<LayoutRun>, body: list<LayoutRun>} the runs beyond the edge (at the end of the line on the
     *         right, at its start on the left) and the runs of the body text; null when no run lies beyond the edge or a
     *         run of the body text reaches over it
     */
    private function splitAtTheEdge(LayoutLine $line, MarginEdge $edge, bool $limitsTheGap): ?array
    {
        $offset = self::MIN_OFFSET_IN_LINE_HEIGHTS * $line->height;
        $runs = $line->runs;

        $maxGap = $limitsTheGap ? self::MAX_GAP_TO_THE_EDGE_IN_LINE_HEIGHTS * $line->height : INF;

        if ($edge->side === MarginSide::Right) {
            $index = $this->findFirstIndex($runs, static fn(LayoutRun $run): bool => $run->left >= $edge->position + $offset);
            $body = $index === null ? [] : array_slice($runs, 0, $index);

            return $index === null || $runs[$index]->left - $edge->position > $maxGap || ($body !== [] && $body[array_key_last($body)]->right > $edge->position)
                ? null
                : ['gloss' => array_slice($runs, $index), 'body' => $body];
        }

        $count = 0;
        while (isset($runs[$count]) && $runs[$count]->right <= $edge->position - $offset) {
            ++$count;
        }

        $body = array_slice($runs, $count);
        $isTooFar = $count > 0 && $edge->position - $runs[$count - 1]->right > $maxGap && !$edge->isInTheGlossColumn($runs[0]->left);

        return $count === 0 || $isTooFar || ($body !== [] && $body[0]->left < $edge->position)
            ? null
            : ['gloss' => array_slice($runs, 0, $count), 'body' => $body];
    }

    /**
     * @param list<LayoutRun>                $runs
     * @param \Closure(LayoutRun): bool      $test
     */
    private function findFirstIndex(array $runs, \Closure $test): ?int
    {
        foreach ($runs as $index => $run) {
            if ($test($run)) {
                return $index;
            }
        }

        return null;
    }

    /**
     * The digits count only on the first line of a gloss: a line that goes on may be "2032/33 «BL200»". A line that goes on
     * may also be longer (the gloss has its words wrapped at the width of the column, not at six words).
     *
     * @param list<LayoutRun> $runs
     * @param bool            $isFirstLine whether the note is the first line of a gloss: it must hold a word and is no
     *                                     number
     */
    private function isShortNote(array $runs, bool $isFirstLine): bool
    {
        $text = trim($this->textOf($runs));
        $length = mb_strlen($text);
        $maxCharacters = $isFirstLine ? self::MAX_CHARACTERS : self::MAX_CHARACTERS_OF_A_CONTINUATION;
        $maxWords = $isFirstLine ? self::MAX_WORDS : self::MAX_WORDS_OF_A_CONTINUATION;

        if ($runs === [] || $length === 0 || $length > $maxCharacters || preg_match_all('/\S+/u', $text) > $maxWords) {
            return false;
        }

        return !$isFirstLine || (preg_match(self::WORD_PATTERN, $text) === 1 && preg_match_all('/\d/u', $text) / $length < self::MAX_DIGIT_SHARE);
    }

    /**
     * @param list<LayoutRun> $runs
     */
    private function textOf(array $runs): string
    {
        return implode(' ', array_map(static fn(LayoutRun $run): string => $run->text, $runs));
    }

    /**
     * @param array<int, list<LayoutRun>> $chain
     */
    private function textOfChain(array $chain): string
    {
        return implode(' ', array_map(fn(array $runs): string => $this->textOf($runs), $chain));
    }

    /**
     * @param array<int, list<LayoutRun>> $chain
     */
    private function hasAFootnoteMarker(array $chain): bool
    {
        foreach ($chain as $runs) {
            if (preg_match(self::FOOTNOTE_MARKER_PATTERN, $this->textOf($runs)) === 1) {
                return true;
            }
        }

        return false;
    }

    /**
     * Counts lines, not glosses: the two lines of one gloss that are set flush share an edge, too.
     *
     * @param list<array<int, list<LayoutRun>>> $chains
     */
    private function hasTwoLinesSharingAnEdge(array $chains): bool
    {
        $edges = [];
        foreach ($chains as $chain) {
            foreach ($chain as $runs) {
                if ($runs !== []) {
                    $edges[] = [$runs[0]->left, $runs[count($runs) - 1]->right];
                }
            }
        }

        foreach ($edges as $first => [$left, $right]) {
            $sharing = 1;
            foreach ($edges as $second => [$otherLeft, $otherRight]) {
                if ($first !== $second && (abs($left - $otherLeft) <= self::SHARED_EDGE_TOLERANCE_PIXELS || abs($right - $otherRight) <= self::SHARED_EDGE_TOLERANCE_PIXELS)) {
                    ++$sharing;
                }
            }

            if ($sharing >= self::MIN_LINES_SHARING_AN_EDGE) {
                return true;
            }
        }

        return false;
    }

    /**
     * The line without the gloss runs, with the style (size and weight) of the characters that are left: the gloss may be
     * set in another style, and a style of the rest that the gloss decided would tear the paragraph at the style change.
     * Position and height are those of the old line (the runs do not keep them).
     *
     * @param list<LayoutRun> $glossRuns the runs at the end of the line (right side) or at its start (left side)
     */
    private function withoutRuns(LayoutLine $line, array $glossRuns, MarginSide $side): ?LayoutLine
    {
        $kept = $side === MarginSide::Right
            ? array_slice($line->runs, 0, count($line->runs) - count($glossRuns))
            : array_slice($line->runs, count($glossRuns));

        if ($kept === []) {
            return null;
        }

        [$fontSize, $bold] = $this->findDominantStyle($kept, $line);

        return new LayoutLine($this->textOf($kept), $fontSize, $bold, $line->top, $kept[0]->left, $kept[array_key_last($kept)]->right, $line->height, $kept);
    }

    /**
     * The style that most characters of the runs have, like the layout reader measures it for a whole line; the style of the
     * old line wins a tie (the line is not restyled where the gloss decides nothing). A run without a known size has the
     * size of the old line.
     *
     * @param non-empty-list<LayoutRun> $runs
     *
     * @return array{0: float, 1: bool} font size and weight
     */
    private function findDominantStyle(array $runs, LayoutLine $line): array
    {
        $characters = [];
        $styles = [];

        foreach ($runs as $run) {
            $fontSize = $run->fontSize > 0.0 ? $run->fontSize : $line->fontSize;
            $key = $fontSize . '|' . ($run->bold ? 1 : 0);
            $characters[$key] = ($characters[$key] ?? 0) + mb_strlen($run->text);
            $styles[$key] = [$fontSize, $run->bold];
        }

        $ownKey = $line->fontSize . '|' . ($line->bold ? 1 : 0);
        $most = max($characters);

        if (($characters[$ownKey] ?? 0) === $most) {
            return [$line->fontSize, $line->bold];
        }

        return $styles[(string) array_search($most, $characters, true)];
    }
}
