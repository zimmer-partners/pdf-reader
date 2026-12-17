<?php

declare(strict_types=1);

namespace PdfReader\Structure;

use PdfReader\Document\TextBlock;
use PdfReader\Layout\LayoutLine;
use PdfReader\Layout\LayoutRun;
use PdfReader\Layout\Region;
use PdfReader\Layout\RegionKind;

/**
 * Takes the glosses out of the text: short notes that stand in the right margin beside the body text (a few words that
 * name what the paragraph beside them is about, hyphenated at the line end, one to a few lines). The reader makes one
 * line of a body line and the gloss beside it ("Damit auch bei Projektverzögerungen ... Investitionsprogramm"), so a
 * gloss would be woven into the paragraph, word by word. The stage cuts the gloss runs off their lines, joins the lines
 * of one gloss and puts it, as a custom block of the kind TextBlock::MARGIN_NOTE, before the paragraph it stands beside.
 *
 * A page has glosses when
 *  - its body text ends at an edge (the furthest right edge of its long runs; at least eight of them);
 *  - at least two runs stand beyond that edge, a good half line height away from it, of at most six words and forty
 *    characters, that are no numbers (fewer than half of the characters are digits, and the first line has a word of three letters) and stand on a line whose text before them has at least forty characters;
 *  - two of those runs share their left or their right edge (left-aligned or right-aligned glosses);
 *  - the lines are no part of a table (the column analysis found none there) and the gloss has no footnote marker.
 * The lines below the first line of a gloss that carry nothing else (the gloss is longer than the text beside it) are part
 * of it when they follow with at most one and a half line heights (so is a line with a short text before the gloss); a chain of more than four lines is no gloss.
 *
 * The block goes before the first line of the paragraph the gloss begins beside, by the same signs as ParagraphBuilder (a
 * blank line, a short line that ends a sentence, a list marker, another style), so that no paragraph is torn.
 *
 * @internal Stage of the standard profile; the class is not part of the public API.
 */
final class MarginGlossExtractor implements StructureStage
{
    private const MIN_CHARACTERS_OF_A_LONG_RUN = 45;
    private const MIN_LONG_RUNS_OF_A_PAGE = 8;
    private const MIN_OFFSET_IN_LINE_HEIGHTS = 0.5;
    private const MAX_WORDS = 6;
    private const MAX_CHARACTERS = 40;
    private const MIN_CHARACTERS_BESIDE = 40;
    private const MAX_DIGIT_SHARE = 0.5;
    private const WORD_PATTERN = '/\p{L}{3}/u';
    private const SHARED_EDGE_TOLERANCE_PIXELS = 4.0;
    private const MAX_DISTANCE_IN_LINE_HEIGHTS = 1.5;
    private const MAX_LINES = 4;
    private const MIN_GLOSSES_SHARING_AN_EDGE = 2;
    private const BLANK_LINE_IN_PITCHES = 1.5;
    private const SHORT_LINE_SHARE_OF_USUAL_WIDTH = 0.85;
    private const USUAL_WIDTH_PERCENTILE = 0.9;
    private const MIN_PITCH_IN_LINE_HEIGHTS = 0.5;
    private const MAX_PITCH_IN_LINE_HEIGHTS = 2.5;
    private const BULLET_OR_NUMERAL_START_PATTERN = '/^(?:[a-z]\)|[•–-]|\d{1,2}[.)])\s+\S/u';
    private const FOOTNOTE_MARKER_PATTERN = '/[\x{E000}\x{E001}]/u';

    public function __construct(private readonly LineJoiner $lineJoiner) {}

    public function apply(StructureDraft $draft): StructureDraft
    {
        $positionsByPage = RegionLines::collectPositionsByPage($draft->items);
        $strippedLines = []; // position => the line without its gloss runs, or null when the whole line is gloss
        $notesBefore = [];   // position of a paragraph start => the notes that stand before it

        $pageMetrics = [];

        foreach ($positionsByPage as $pageIndex => $positions) {
            $glosses = $this->findGlossesOfPage($draft, $pageIndex, $positions);

            foreach ($glosses as $gloss) {
                foreach ($gloss['lines'] as $position => $stripped) {
                    $strippedLines[$position] = $stripped;
                }
            }

            foreach ($glosses as $gloss) {
                $start = $this->findParagraphStart($draft->items, $positionsByPage, $gloss['firstPosition'], $strippedLines, $pageMetrics);
                $atStart = $draft->items[$start];
                $notesBefore[$start][] = FlowItem::ofBlock(TextBlock::custom(TextBlock::MARGIN_NOTE, $gloss['text']), $atStart->pageIndex, $atStart->pageHeight, null, $atStart->printedPage);
            }
        }

        if ($strippedLines === []) {
            return $draft;
        }

        $items = [];
        foreach ($draft->items as $position => $item) {
            foreach ($notesBefore[$position] ?? [] as $note) {
                $items[] = $note;
            }

            if (!array_key_exists($position, $strippedLines)) {
                $items[] = $item;
            } elseif ($strippedLines[$position] !== null) {
                $items[] = $item->withRewrittenLine($strippedLines[$position]);
            }
        }

        return $draft->withItems($items);
    }

    /**
     * @param list<int> $positions the positions of the line items of the page
     *
     * @return list<array{lines: array<int, ?LayoutLine>, firstPosition: int, text: string}> the glosses of the page; lines
     *         maps the position of each line of a gloss to the line without the gloss, or to null where nothing is left
     */
    private function findGlossesOfPage(StructureDraft $draft, int $pageIndex, array $positions): array
    {
        $edge = $this->findTextEdge($draft->items, $positions);

        if ($edge === null) {
            return [];
        }

        $regions = $draft->columnRegions[$pageIndex] ?? [];
        $chains = $this->collectChains($draft->items, $positions, $edge, $regions);
        $chains = array_values(array_filter($chains, static fn(array $chain): bool => count($chain) <= self::MAX_LINES));
        $chains = array_values(array_filter($chains, fn(array $chain): bool => !$this->hasAFootnoteMarker($chain)));

        if (!$this->twoGlossesShareAnEdge($chains)) {
            return [];
        }

        $glosses = [];
        foreach ($chains as $chain) {
            $lines = [];
            $texts = [];
            foreach ($chain as $position => $glossRuns) {
                $line = $draft->items[$position]->line;
                \assert($line !== null);
                $lines[$position] = $this->withoutRuns($line, $glossRuns);
                $texts[] = implode(' ', array_map(static fn(LayoutRun $run): string => $run->text, $glossRuns));
            }

            $text = array_shift($texts);
            foreach ($texts as $next) {
                $text = $this->lineJoiner->join($text, $next);
            }

            $glosses[] = ['lines' => $lines, 'firstPosition' => array_key_first($chain), 'text' => $text];
        }

        return $glosses;
    }

    /**
     * The right edge of the body text: the furthest right edge of the long runs of the page, when there are enough of them.
     *
     * @param list<FlowItem> $items
     * @param list<int>      $positions
     */
    private function findTextEdge(array $items, array $positions): ?float
    {
        $edge = null;
        $count = 0;

        foreach ($positions as $position) {
            foreach ($items[$position]->line->runs ?? [] as $run) {
                if (mb_strlen(trim($run->text)) >= self::MIN_CHARACTERS_OF_A_LONG_RUN) {
                    ++$count;
                    $edge = max($edge ?? $run->right, $run->right);
                }
            }
        }

        return $count >= self::MIN_LONG_RUNS_OF_A_PAGE ? $edge : null;
    }

    /**
     * @param list<FlowItem> $items
     * @param list<int>      $positions
     * @param list<Region>   $regions
     *
     * @return list<array<int, non-empty-list<LayoutRun>>> chains of consecutive lines: position => the gloss runs of the line
     */
    private function collectChains(array $items, array $positions, float $edge, array $regions): array
    {
        $chains = [];
        $chain = [];
        $lastPosition = null;
        $lastTop = 0.0;

        foreach ($positions as $position) {
            $line = $items[$position]->line;
            \assert($line !== null);
            $isInTable = $this->isInTable($line, $regions);
            $continues = $chain !== [] && $lastPosition === $position - 1 && $line->top - $lastTop <= self::MAX_DISTANCE_IN_LINE_HEIGHTS * $line->height;
            $withBody = $isInTable ? null : $this->findGlossRunsBesideText($line, $edge, $continues);
            $alone = $isInTable || $withBody !== null ? null : $this->findGlossRunsAlone($line, $edge);

            if ($withBody !== null || ($alone !== null && $continues)) {
                if ($withBody !== null && !$continues && $chain !== []) {
                    $chains[] = $chain;
                    $chain = [];
                }
                $chain[$position] = $withBody ?? $alone;
                $lastPosition = $position;
                $lastTop = $line->top;
                continue;
            }

            if ($chain !== []) {
                $chains[] = $chain;
            }
            $chain = [];
            $lastPosition = null;
        }

        if ($chain !== []) {
            $chains[] = $chain;
        }

        return $chains;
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
     * @param bool $continuesAGloss the line follows a line of a gloss closely: the text beside it may be as short as it likes
     *
     * @return ?non-empty-list<LayoutRun> the runs beyond the text edge of a line that has text before them
     */
    private function findGlossRunsBesideText(LayoutLine $line, float $edge, bool $continuesAGloss): ?array
    {
        $index = $this->findFirstRunBeyondTheEdge($line, $edge);

        if ($index === null || $index === 0 || $line->runs[$index - 1]->right > $edge) {
            return null;
        }

        $before = trim(implode(' ', array_map(static fn(LayoutRun $run): string => $run->text, array_slice($line->runs, 0, $index))));

        if (!$continuesAGloss && mb_strlen($before) < self::MIN_CHARACTERS_BESIDE) {
            return null;
        }

        $runs = array_slice($line->runs, $index);

        return $this->isShortNote($runs, !$continuesAGloss) && $line->text === $this->textOf($line->runs) ? $runs : null;
    }

    /**
     * @return ?non-empty-list<LayoutRun> the runs of a line that is nothing but gloss
     */
    private function findGlossRunsAlone(LayoutLine $line, float $edge): ?array
    {
        if ($this->findFirstRunBeyondTheEdge($line, $edge) !== 0) {
            return null;
        }

        return $this->isShortNote($line->runs, false) && $line->text === $this->textOf($line->runs) ? $line->runs : null;
    }

    private function findFirstRunBeyondTheEdge(LayoutLine $line, float $edge): ?int
    {
        foreach ($line->runs as $index => $run) {
            if ($run->left >= $edge + self::MIN_OFFSET_IN_LINE_HEIGHTS * $line->height) {
                return $index;
            }
        }

        return null;
    }

    /**
     * @param list<LayoutRun> $runs
     * @param bool            $needsAWord whether the note must hold a word of three letters (the first line of a gloss; a line
     *                                    that goes on may be "2032/33 «BL200»")
     */
    private function isShortNote(array $runs, bool $needsAWord): bool
    {
        $text = trim($this->textOf($runs));
        $length = mb_strlen($text);

        if ($runs === [] || $length === 0 || $length > self::MAX_CHARACTERS || preg_match_all('/\S+/u', $text) > self::MAX_WORDS) {
            return false;
        }

        return (!$needsAWord || preg_match(self::WORD_PATTERN, $text) === 1) && preg_match_all('/\d/u', $text) / $length < self::MAX_DIGIT_SHARE;
    }

    /**
     * @param list<LayoutRun> $runs
     */
    private function textOf(array $runs): string
    {
        return implode(' ', array_map(static fn(LayoutRun $run): string => $run->text, $runs));
    }

    /**
     * @param array<int, non-empty-list<LayoutRun>> $chain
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
     * @param list<array<int, non-empty-list<LayoutRun>>> $chains
     */
    private function twoGlossesShareAnEdge(array $chains): bool
    {
        $edges = [];
        foreach ($chains as $chain) {
            foreach ($chain as $runs) {
                $edges[] = [$runs[0]->left, $runs[array_key_last($runs)]->right];
            }
        }

        foreach ($edges as $first => [$left, $right]) {
            $sharing = 1;
            foreach ($edges as $second => [$otherLeft, $otherRight]) {
                if ($first !== $second && (abs($left - $otherLeft) <= self::SHARED_EDGE_TOLERANCE_PIXELS || abs($right - $otherRight) <= self::SHARED_EDGE_TOLERANCE_PIXELS)) {
                    ++$sharing;
                }
            }

            if ($sharing >= self::MIN_GLOSSES_SHARING_AN_EDGE) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param non-empty-list<LayoutRun> $glossRuns the last runs of the line
     */
    private function withoutRuns(LayoutLine $line, array $glossRuns): ?LayoutLine
    {
        $kept = array_slice($line->runs, 0, count($line->runs) - count($glossRuns));

        if ($kept === []) {
            return null;
        }

        return new LayoutLine($this->textOf($kept), $line->fontSize, $line->bold, $line->top, $line->left, $kept[array_key_last($kept)]->right, $line->height, $kept);
    }

    /**
     * Where the paragraph begins that the gloss starts beside: the first line going back that follows no line of the same
     * paragraph, over a page break too (the note then takes the page of that line, so the order of the pages holds). The
     * lines that carry a gloss are measured without it.
     *
     * @param list<FlowItem>                          $items
     * @param array<int, list<int>>                   $positionsByPage
     * @param array<int, ?LayoutLine>                 $strippedLines
     * @param array<int, array{float, float}>         $pageMetrics    page index => pitch and usual width, filled when needed
     */
    private function findParagraphStart(array $items, array $positionsByPage, int $firstPosition, array $strippedLines, array &$pageMetrics): int
    {
        $start = $firstPosition;

        while (true) {
            $before = $start - 1;
            while ($before >= 0 && array_key_exists($before, $strippedLines) && $strippedLines[$before] === null) {
                --$before;
            }

            $beforeLine = $before >= 0 ? ($strippedLines[$before] ?? $items[$before]->line) : null;
            $line = $strippedLines[$start] ?? $items[$start]->line;

            if ($beforeLine === null || $line === null) {
                return $start;
            }

            $pageIndex = $items[$start]->pageIndex;

            if ($items[$before]->pageIndex !== $pageIndex) {
                if (SentenceEnd::isAt($beforeLine->text) || $beforeLine->styleKey() !== $line->styleKey() || preg_match(self::BULLET_OR_NUMERAL_START_PATTERN, $line->text) === 1) {
                    return $start;
                }
            } else {
                $pageMetrics[$pageIndex] ??= $this->measurePage($items, $positionsByPage[$pageIndex], $strippedLines);
                [$pitch, $usualWidth] = $pageMetrics[$pageIndex];

                if ($this->startsParagraph($beforeLine, $line, $pitch, $usualWidth)) {
                    return $start;
                }
            }

            $start = $before;
        }
    }

    /**
     * @param list<FlowItem>          $items
     * @param list<int>               $positions
     * @param array<int, ?LayoutLine> $strippedLines
     *
     * @return array{float, float} the line pitch and the usual width of the lines of the page
     */
    private function measurePage(array $items, array $positions, array $strippedLines): array
    {
        $lines = [];
        foreach ($positions as $position) {
            $line = array_key_exists($position, $strippedLines) ? $strippedLines[$position] : $items[$position]->line;
            if ($line !== null) {
                $lines[] = $line;
            }
        }

        return [$this->findPitch($lines), $this->findUsualWidth($lines)];
    }

    private function startsParagraph(LayoutLine $before, LayoutLine $line, float $pitch, float $usualWidth): bool
    {
        if ($before->styleKey() !== $line->styleKey() || preg_match(self::BULLET_OR_NUMERAL_START_PATTERN, $line->text) === 1) {
            return true;
        }

        if ($pitch > 0.0 && $line->top - $before->top > self::BLANK_LINE_IN_PITCHES * $pitch) {
            return true;
        }

        return $usualWidth > 0.0 && $before->width() < self::SHORT_LINE_SHARE_OF_USUAL_WIDTH * $usualWidth && SentenceEnd::isAt($before->text);
    }

    /**
     * @param list<LayoutLine> $lines
     */
    private function findPitch(array $lines): float
    {
        $distances = [];
        $previous = null;
        foreach ($lines as $line) {
            if ($previous !== null) {
                $distance = $line->top - $previous->top;
                if ($distance >= self::MIN_PITCH_IN_LINE_HEIGHTS * $line->height && $distance <= self::MAX_PITCH_IN_LINE_HEIGHTS * $line->height) {
                    $distances[] = $distance;
                }
            }
            $previous = $line;
        }

        if ($distances === []) {
            return 0.0;
        }

        sort($distances);

        return $distances[intdiv(count($distances), 2)];
    }

    /**
     * @param list<LayoutLine> $lines
     */
    private function findUsualWidth(array $lines): float
    {
        $widths = array_map(static fn(LayoutLine $line): float => $line->width(), $lines);

        if ($widths === []) {
            return 0.0;
        }

        sort($widths);

        return $widths[(int) floor(self::USUAL_WIDTH_PERCENTILE * (count($widths) - 1))];
    }
}
