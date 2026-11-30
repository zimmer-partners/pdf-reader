<?php

declare(strict_types=1);

namespace PdfReader\Structure;

use PdfReader\Document\FootnoteMarker;
use PdfReader\Layout\LayoutLine;
use PdfReader\Document\TextBlock;

/**
 * Finds headings that are counted with letters instead of numbers and set like the text around them: "A. Antrag" and
 * "B. Begründung" (26.5406.01), or "a. Gegenstand der Datenbearbeitung", "b. Art und Weise ..." below a numbered
 * heading (26.5151.02). Their style tells nothing, so their place on the page and their order must:
 *
 * - the line stands alone: a gap, a block or the edge of the page above and below it (a gap smaller than a blank line
 *   counts, see LinePitches), it is short and no sentence;
 * - the letters count up from A (or a) through the document, at least to B, and other text stands between two of them.
 *   Lettered lines that follow each other directly are the items of a list, which ListDetector takes.
 *
 * Known limit: a lettered heading that wraps onto a second line does not stand alone and is not found; the run then
 * does not start or ends there.
 *
 * Such a heading is one level below the heading before the first of its run, or level 1 when there is none.
 *
 * @internal Helper of the structure stages, not part of the public API.
 */
final class LetteredHeadingFinder
{
    private const MAX_HEADING_LENGTH = 120;
    private const MIN_RUN = 2;
    private const MAX_RUNS_OF_A_LINE = 2;
    private const LETTER_PATTERN = '/^(?:(?<upper>[A-Z])\.|(?<lower>[a-z])(?<sign>[.)]))\s+\p{L}/u';

    /**
     * @param list<int>       $lineIndexes the positions of the lines that may be headings
     * @param array<int, int> $levels      the headings found so far: position => level
     *
     * @return array<int, int> position => level of the lettered headings
     */
    public function find(StructureDraft $draft, array $lineIndexes, array $levels): array
    {
        $pitches = LinePitches::of($draft);

        /** @var array<string, list<array{int, int}>> $candidatesByStyle style of the letter => [position, ordinal] */
        $candidatesByStyle = [];
        foreach ($lineIndexes as $index) {
            $line = $draft->items[$index]->line;
            $letter = $line === null || isset($levels[$index]) ? null : $this->letterOf($line);

            if ($letter !== null && $this->standsAlone($draft, $index, $pitches)) {
                $candidatesByStyle[$letter[0]][] = [$index, $letter[1]];
            }
        }

        $found = [];
        foreach ($candidatesByStyle as $candidates) {
            $run = [];

            foreach ($candidates as [$index, $ordinal]) {
                $last = $run === [] ? null : $run[array_key_last($run)];

                if ($last !== null && $ordinal === $last[1] + 1 && $index > $last[0] + 1) {
                    $run[] = [$index, $ordinal];
                    continue;
                }

                $found += $this->levelsOfRun($run, $levels);
                $run = $ordinal === 1 ? [[$index, $ordinal]] : [];
            }

            $found += $this->levelsOfRun($run, $levels);
        }

        ksort($found);

        return $found;
    }

    /**
     * @return array{string, int}|null the style of the letter ("A.", "a." or "a)") and the position it stands for
     */
    private function letterOf(LayoutLine $line): ?array
    {
        $text = FootnoteMarker::strip($line->text);

        if (mb_strlen($text) > self::MAX_HEADING_LENGTH || count($line->runs) > self::MAX_RUNS_OF_A_LINE
            || SentenceEnd::isAtIgnoringClosingQuotes($text) || preg_match(self::LETTER_PATTERN, $text, $match) !== 1) {
            return null;
        }

        if ($match['upper'] !== '') {
            return ['A.', ord($match['upper']) - ord('A') + 1];
        }

        return ['a' . $match['sign'], ord($match['lower']) - ord('a') + 1];
    }

    private function standsAlone(StructureDraft $draft, int $index, LinePitches $pitches): bool
    {
        $current = $draft->items[$index];
        $above = $draft->items[$index - 1] ?? null;
        $below = $draft->items[$index + 1] ?? null;

        return ($above === null || $this->areApart($above, $current, $pitches))
            && ($below === null || $this->areApart($current, $below, $pitches));
    }

    private function areApart(FlowItem $upper, FlowItem $lower, LinePitches $pitches): bool
    {
        return $upper->line === null || $lower->line === null || $upper->pageIndex !== $lower->pageIndex
            || $pitches->isMoreThanALineApart($upper, $lower);
    }

    /**
     * @param list<array{int, int}> $run    [position, ordinal] of lettered lines that count up
     * @param array<int, int>       $levels the headings found so far
     *
     * @return array<int, int>
     */
    private function levelsOfRun(array $run, array $levels): array
    {
        if (count($run) < self::MIN_RUN) {
            return [];
        }

        $levelAbove = 0;
        foreach ($levels as $index => $level) {
            if ($index < $run[0][0]) {
                $levelAbove = $level;
            }
        }

        $level = min(TextBlock::MAX_HEADING_LEVEL, $levelAbove + 1);

        return array_fill_keys(array_column($run, 0), $level);
    }
}
