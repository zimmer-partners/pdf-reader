<?php

declare(strict_types=1);

namespace PdfReader\Layout;

/**
 * Brings the two reports of poppler about rotated text together: pdftotext knows the words and their boxes, pdftohtml
 * delivers fragments without a width that know the style. All places are in pixels of the layout.
 *
 * @internal Helper of the layout reader, not part of the public API.
 */
final class RotatedTextMatcher
{
    /** Both programs measure the same page, but pdftohtml writes whole pixels. */
    private const float TOLERANCE_IN_PIXELS = 1.0;

    /**
     * A rotated line is as thick as its letters are high: 0.94 to 1.08 times the height of its fragment in the lines of
     * one word of the public corpora (both ends in bs-budget-2027, pages 236 and 31). The band leaves room for other
     * fonts. It keeps out boxes that a fragment only seems to turn; on the tabs of bs-budget-2027 an upright digit has
     * 0.57 (page 23) and an upright word 3.27 (page 265).
     */
    private const float MIN_THICKNESS_IN_HEIGHTS = 0.7;
    private const float MAX_THICKNESS_IN_HEIGHTS = 1.3;

    /**
     * @param list<TextFragment> $fragmentsWithoutWidth the fragments of the page that pdftohtml gives no width, their texts trimmed and not blank
     */
    public function match(PageWordBoxes $boxes, array $fragmentsWithoutWidth, float $pageWidth, float $pageHeight): RotatedTextOfPage
    {
        $rotatedLines = $this->findRotatedLines($boxes, $fragmentsWithoutWidth);
        $uprightLines = array_values(array_diff_key($boxes->lines, array_flip(array_map(static fn(RotatedLine $line): int => $line->index, $rotatedLines))));
        $isInARotatedLine = $this->idsOfTheFragmentsIn($rotatedLines);
        $upright = [];
        $outside = [];
        $unplaced = [];

        foreach ($fragmentsWithoutWidth as $index => $fragment) {
            if (isset($isInARotatedLine[spl_object_id($fragment)])) {
                continue;
            }

            if ($this->isUpright($fragment, $uprightLines)) {
                $upright[] = $index;
            } elseif ($this->startsOutside($fragment, $pageWidth, $pageHeight)) {
                $outside[] = $index;
            } else {
                $unplaced[] = $index;
            }
        }

        $words = array_merge(...array_map(static fn(RotatedLine $line): array => $line->words(), $rotatedLines));

        return new RotatedTextOfPage($words, $upright, $outside, $unplaced);
    }

    /**
     * The lines that run up or down, each with the fragments that start in it; a fragment belongs to one line at most.
     *
     * @param list<TextFragment> $fragmentsWithoutWidth
     *
     * @return list<RotatedLine> in the order of the page
     */
    public function findRotatedLines(PageWordBoxes $boxes, array $fragmentsWithoutWidth): array
    {
        $directions = $this->findDirectionsOfLinesOfSeveralWords($boxes->lines, $fragmentsWithoutWidth);
        $lineIndexesByFragment = $this->findTurnedWords($boxes->lines, $directions, $fragmentsWithoutWidth);

        foreach ($lineIndexesByFragment as $fragmentIndex => $lineIndex) {
            $direction = $this->findDirectionByTheStartOf($fragmentsWithoutWidth[$fragmentIndex], $boxes->lines[$lineIndex]);

            if ($direction !== null) {
                $directions[$lineIndex] ??= $direction;
            }
        }

        ksort($directions);
        $fragmentsByLine = [];

        foreach ($fragmentsWithoutWidth as $fragmentIndex => $fragment) {
            $lineIndex = $lineIndexesByFragment[$fragmentIndex] ?? $this->findIndexOfTheLineAt($fragment, $boxes->lines, $directions);

            if ($lineIndex !== null) {
                $fragmentsByLine[$lineIndex][] = $fragment;
            }
        }

        return array_map(
            static fn(int $index, TextDirection $direction): RotatedLine => new RotatedLine($index, $boxes->lines[$index], $direction, $fragmentsByLine[$index] ?? []),
            array_keys($directions),
            array_values($directions),
        );
    }

    /**
     * Several words show the direction by their order. That they really run up or down is sure when all of them are as
     * thick as the line, or when a fragment starts where a line of this direction does (a small raised word is thinner).
     * Slanted text and signs above each other (a sum over its lower limit) are neither.
     *
     * @param list<BoxedLine>    $lines
     * @param list<TextFragment> $fragments
     *
     * @return array<int, TextDirection> by the index of the line
     */
    private function findDirectionsOfLinesOfSeveralWords(array $lines, array $fragments): array
    {
        $directions = [];

        foreach ($lines as $index => $line) {
            $direction = count($line->words) > 1 ? $this->findDirectionOfTheWords($line) : null;

            if ($direction === null) {
                continue;
            }

            if ($this->areAllWordsAsThickAs($line) || array_any($fragments, fn(TextFragment $fragment): bool => $this->findDirectionByTheStartOf($fragment, $line) === $direction)) {
                $directions[$index] = $direction;
            }
        }

        return $directions;
    }

    private function findDirectionOfTheWords(BoxedLine $line): ?TextDirection
    {
        $first = $line->words[0];
        $last = $line->words[count($line->words) - 1];
        $wayDown = ($last->top + $last->bottom - $first->top - $first->bottom) / 2;
        $wayAcross = ($last->left + $last->right - $first->left - $first->right) / 2;

        if (abs($wayDown) <= abs($wayAcross)) {
            return null;
        }

        return $wayDown < 0 ? TextDirection::QuarterTurnLeft : TextDirection::QuarterTurnRight;
    }

    private function areAllWordsAsThickAs(BoxedLine $line): bool
    {
        return array_all(
            $line->words,
            static fn(BoxedWord $word): bool => $word->left - $line->left <= self::TOLERANCE_IN_PIXELS && $line->right - $word->right <= self::TOLERANCE_IN_PIXELS,
        );
    }

    /**
     * The lines of one word that a fragment shows to be turned. The word alone does not show it, because the shape of its
     * box is no sign: "II." is taller than wide and a turned "1" is wider than tall. A fragment turns only the word whose
     * start it meets best, because upright text can stand over the start of a turned one.
     *
     * @param list<BoxedLine>           $lines
     * @param array<int, TextDirection> $directions the directions of the rotated lines of several words, by the index of the line
     * @param list<TextFragment>        $fragments
     *
     * @return array<int, int> the index of the line by the index of the fragment
     */
    private function findTurnedWords(array $lines, array $directions, array $fragments): array
    {
        $lineIndexes = [];
        $hasAFragment = [];

        foreach ($fragments as $fragmentIndex => $fragment) {
            $distances = $this->measureDistancesToTheStartsNear($fragment, $lines, $directions);
            $nearest = array_key_first($distances);

            if ($nearest === null || isset($directions[$nearest])) {
                continue;
            }

            // Of a text drawn twice a little beside itself, both fragments can be nearest to the same layer.
            $direction = $this->findDirectionByTheStartOf($fragment, $lines[$nearest]);
            $layerWithoutAFragment = array_find_key(
                $distances,
                fn(float $distance, int $index): bool => !isset($hasAFragment[$index]) && $this->findDirectionByTheStartOf($fragment, $lines[$index]) === $direction,
            );
            $lineIndex = $layerWithoutAFragment ?? $nearest;
            $lineIndexes[$fragmentIndex] = $lineIndex;
            $hasAFragment[$lineIndex] = true;
        }

        return $lineIndexes;
    }

    /**
     * How far a fragment lies from the starts of the words it can begin with, along the text.
     *
     * @param list<BoxedLine>           $lines
     * @param array<int, TextDirection> $directions the directions of the rotated lines of several words, by the index of the line
     *
     * @return array<int, float> by the index of the line, the nearest first
     */
    private function measureDistancesToTheStartsNear(TextFragment $fragment, array $lines, array $directions): array
    {
        $distances = [];

        foreach ($lines as $index => $line) {
            $direction = $directions[$index] ?? (count($line->words) === 1 ? $this->findDirectionByTheStartOf($fragment, $line) : null);

            if ($direction === null || !$this->liesAcross($fragment->left, $line)) {
                continue;
            }

            $start = $direction->positionAlong(RotatedLine::startOf($fragment));
            $distances[$index] = min(array_map(static fn(BoxedWord $word): float => abs($start - $direction->startOf($word)), $line->words));
        }

        asort($distances);

        return $distances;
    }

    /**
     * Text turned to the left starts at the lower edge of its line and has its base line near the right edge; text turned
     * to the right starts at the upper edge with the base line near the left edge.
     */
    private function findDirectionByTheStartOf(TextFragment $fragment, BoxedLine $line): ?TextDirection
    {
        if (!$this->isAsHighAsTheLineIsThick($fragment, $line) || !$this->liesAcross($fragment->left, $line)) {
            return null;
        }

        $isBaseLineNearTheRightEdge = $line->right - $fragment->left < $fragment->left - $line->left;
        $direction = $isBaseLineNearTheRightEdge ? TextDirection::QuarterTurnLeft : TextDirection::QuarterTurnRight;
        $wayIntoTheLine = $direction->positionAlong(RotatedLine::startOf($fragment)) - $direction->startOf($line);
        $startsWithTheLine = $wayIntoTheLine >= -RotatedLine::toleranceBeforeTheBoxOf($fragment) && $wayIntoTheLine <= RotatedLine::toleranceAlongOf($fragment);

        return $startsWithTheLine ? $direction : null;
    }

    /**
     * The tolerances along the text are wider than an unreadably small speck is high, so its place shows nothing.
     */
    private function isAsHighAsTheLineIsThick(TextFragment $fragment, BoxedLine $line): bool
    {
        $thickness = $line->right - $line->left;

        return $fragment->height > PopplerXmlLayoutReader::MAX_UNREADABLE_HEIGHT
            && $thickness >= self::MIN_THICKNESS_IN_HEIGHTS * $fragment->height
            && $thickness <= self::MAX_THICKNESS_IN_HEIGHTS * $fragment->height;
    }

    /**
     * The rotated line that a fragment starts in, or nearly so. Where two lines overlap (a tab drawn twice, a little
     * beside itself), it is the one that the fragment overshoots the least.
     *
     * @param list<BoxedLine>           $lines
     * @param array<int, TextDirection> $directions the directions of the rotated lines, by the index of the line
     */
    private function findIndexOfTheLineAt(TextFragment $fragment, array $lines, array $directions): ?int
    {
        $overshoots = [];

        foreach ($directions as $index => $direction) {
            $position = $direction->positionAlong(RotatedLine::startOf($fragment));
            $wayBeforeTheStart = $direction->startOf($lines[$index]) - $position;
            $wayBehindTheEnd = $position - $direction->endOf($lines[$index]);
            $startsInTheLine = $wayBeforeTheStart <= RotatedLine::toleranceBeforeTheBoxOf($fragment) && $wayBehindTheEnd <= RotatedLine::toleranceAlongOf($fragment);

            if ($startsInTheLine && $this->liesAcross($fragment->left, $lines[$index])) {
                $overshoots[$index] = max($wayBeforeTheStart, $wayBehindTheEnd, 0.0);
            }
        }

        asort($overshoots);

        return array_key_first($overshoots);
    }

    /**
     * An upright character without a width stands at the upper edge of its word, as upright text does in pdftohtml.
     *
     * @param list<BoxedLine> $uprightLines
     */
    private function isUpright(TextFragment $fragment, array $uprightLines): bool
    {
        foreach ($uprightLines as $line) {
            foreach ($line->words as $word) {
                if ($this->liesAcross($fragment->left, $word) && abs($fragment->top - $word->top) <= self::TOLERANCE_IN_PIXELS) {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * @param list<RotatedLine> $lines
     *
     * @return array<int, true> by the id of the fragment object
     */
    private function idsOfTheFragmentsIn(array $lines): array
    {
        $ids = [];

        foreach ($lines as $line) {
            foreach ($line->fragments as $fragment) {
                $ids[spl_object_id($fragment)] = true;
            }
        }

        return $ids;
    }

    private function startsOutside(TextFragment $fragment, float $pageWidth, float $pageHeight): bool
    {
        $start = RotatedLine::startOf($fragment);

        return $fragment->left < 0.0 || $fragment->left > $pageWidth || $start < 0.0 || $start > $pageHeight;
    }

    private function liesAcross(float $left, BoxedLine|BoxedWord $box): bool
    {
        return $left >= $box->left - self::TOLERANCE_IN_PIXELS && $left <= $box->right + self::TOLERANCE_IN_PIXELS;
    }
}
