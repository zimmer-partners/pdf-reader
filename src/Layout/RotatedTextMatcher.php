<?php

declare(strict_types=1);

namespace PdfReader\Layout;

/**
 * Brings the two reports of poppler about rotated text together: pdftotext knows the words and their boxes, pdftohtml
 * delivers fragments that know the style, but have no width or one far too small for their letters. All places are in
 * pixels of the layout.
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
     * pdftohtml joins two lines to one fragment only when their starts lie at most about half the height of the fragment
     * apart. Measured with poppler 26.10 on pages made for this purpose, because the corpora hold too few such lines:
     * starts 0.44 heights apart are joined, starts 0.53 heights apart are not.
     */
    private const float MAX_DISTANCE_OF_JOINED_STARTS_IN_HEIGHTS = 0.5;

    /** One character as it is seen: a letter together with its combining marks. */
    private const string SINGLE_CHARACTER = '/^\X$/Du';

    /**
     * @param list<TextFragment> $narrowFragments the fragments of the page that are far too narrow (TextFragment::isFarTooNarrow()), their texts trimmed and not blank
     */
    public function match(PageWordBoxes $boxes, array $narrowFragments, float $pageWidth, float $pageHeight): RotatedTextOfPage
    {
        $rotatedLines = $this->findRotatedLines($boxes, $narrowFragments);
        $uprightLines = array_diff_key($boxes->lines, array_flip(array_map(static fn(RotatedLine $line): int => $line->index, $rotatedLines)));
        $uprightWords = array_merge(...array_values(array_map(static fn(BoxedLine $line): array => $line->words, $uprightLines)));
        $lineIndexesOfFragments = $this->findLineIndexesOf($narrowFragments, $rotatedLines);
        $upright = [];
        $outside = [];
        $unplaced = [];
        $squeezed = [];

        foreach (array_diff_key($narrowFragments, $lineIndexesOfFragments) as $index => $fragment) {
            if (array_any($uprightWords, fn(BoxedWord $word): bool => $this->isACharacterOf($fragment, $word))) {
                $upright[] = $index;
            } elseif ($this->startsOutside($fragment, $pageWidth, $pageHeight)) {
                $outside[] = $index;
            } elseif (!$fragment->hasNoWidth() && array_any($uprightWords, fn(BoxedWord $word): bool => $this->isSqueezedOver($fragment, $word))) {
                $squeezed[] = $index;
            } else {
                $unplaced[] = $index;
            }
        }

        $words = array_merge(...array_map(static fn(RotatedLine $line): array => $line->words(), $rotatedLines));

        return new RotatedTextOfPage($words, $upright, $outside, $unplaced, $squeezed, $lineIndexesOfFragments);
    }

    /**
     * The lines that run up or down, each with the fragments that start in it. A fragment without a width belongs to one
     * line at most, one with a width to all lines that pdftohtml joined in it.
     *
     * @param list<TextFragment> $narrowFragments
     *
     * @return list<RotatedLine> in the order of the page
     */
    public function findRotatedLines(PageWordBoxes $boxes, array $narrowFragments): array
    {
        $fragmentsWithoutWidth = array_filter($narrowFragments, static fn(TextFragment $fragment): bool => $fragment->hasNoWidth());
        $directions = $this->findDirectionsOfLinesOfSeveralWords($boxes->lines, $fragmentsWithoutWidth);
        $turnedWords = $this->findTurnedWords($boxes->lines, $directions, $fragmentsWithoutWidth);

        foreach ($turnedWords as $fragmentIndex => $lineIndex) {
            $direction = $this->findDirectionByTheStartOf($narrowFragments[$fragmentIndex], $boxes->lines[$lineIndex]);

            if ($direction !== null) {
                $directions[$lineIndex] ??= $direction;
            }
        }

        ksort($directions);
        $fragmentsByLine = $this->groupFragmentsByLine($narrowFragments, $turnedWords, $boxes->lines, $directions);

        return array_map(
            static fn(int $index, TextDirection $direction): RotatedLine => new RotatedLine($index, $boxes->lines[$index], $direction, $fragmentsByLine[$index] ?? []),
            array_keys($directions),
            array_values($directions),
        );
    }

    /**
     * @param list<TextFragment>        $narrowFragments
     * @param array<int, int>           $turnedWords the index of the line of one word that a fragment turns, by the index of the fragment
     * @param list<BoxedLine>           $lines
     * @param array<int, TextDirection> $directions  the directions of the rotated lines, by the index of the line
     *
     * @return array<int, list<TextFragment>> by the index of the line
     */
    private function groupFragmentsByLine(array $narrowFragments, array $turnedWords, array $lines, array $directions): array
    {
        $fragmentsByLine = [];

        foreach ($narrowFragments as $fragmentIndex => $fragment) {
            $lineIndexes = match (true) {
                isset($turnedWords[$fragmentIndex]) => [$turnedWords[$fragmentIndex]],
                $fragment->hasNoWidth() => $this->findIndexOfTheLineAt($fragment, $lines, $directions),
                default => $this->findIndexesOfTheLinesJoinedIn($fragment, $lines, $directions),
            };

            foreach ($lineIndexes as $lineIndex) {
                $fragmentsByLine[$lineIndex][] = $fragment;
            }
        }

        return $fragmentsByLine;
    }

    /**
     * Several words show the direction by their order. That they really run up or down is sure when all of them are as
     * thick as the line, or when a fragment starts where a line of this direction does (a small raised word is thinner).
     * Slanted text and signs above each other (a sum over its lower limit) are neither. A fragment with a width is no
     * such sign, because it can be the name of a glyph.
     *
     * @param list<BoxedLine>          $lines
     * @param array<int, TextFragment> $fragments those without a width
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
     * @param array<int, TextFragment>  $fragments  those without a width, by their index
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
     *
     * @return list<int> one index or none
     */
    private function findIndexOfTheLineAt(TextFragment $fragment, array $lines, array $directions): array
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

        return array_slice(array_keys($overshoots), 0, 1);
    }

    /**
     * The rotated lines that pdftohtml joined in a fragment with a width: the fragment reaches from the base line of the
     * first to that of the last, and its start lies within the extent of each line along the text, or little outside it.
     * It need not lie beside the start of the line: a line can begin before the fragment does. The first line has several
     * words, because such a fragment is no proof that a line of one word is turned.
     *
     * @param list<BoxedLine>           $lines
     * @param array<int, TextDirection> $directions the directions of the rotated lines, by the index of the line
     *
     * @return list<int> the indexes of the lines
     */
    private function findIndexesOfTheLinesJoinedIn(TextFragment $fragment, array $lines, array $directions): array
    {
        $crossed = array_filter(
            $directions,
            fn(TextDirection $direction, int $index): bool => $this->crossesTheBaseLineOf($lines[$index], $direction, $fragment)
                && $this->startsWithinTheExtentOf($lines[$index], $direction, $fragment),
            ARRAY_FILTER_USE_BOTH,
        );
        $directionOfTheFirst = array_find($crossed, fn(TextDirection $direction, int $index): bool => count($lines[$index]->words) > 1 && $this->liesAcross($fragment->left, $lines[$index]));

        return $directionOfTheFirst === null ? [] : array_keys($crossed, $directionOfTheFirst, true);
    }

    private function startsWithinTheExtentOf(BoxedLine $line, TextDirection $direction, TextFragment $fragment): bool
    {
        $position = $direction->positionAlong(RotatedLine::startOf($fragment));
        $overshoot = max($direction->startOf($line) - $position, $position - $direction->endOf($line));

        return $overshoot <= self::MAX_DISTANCE_OF_JOINED_STARTS_IN_HEIGHTS * $fragment->height;
    }

    /**
     * The base line lies in the right half of a line turned to the left and in the left half of one turned to the right.
     */
    private function crossesTheBaseLineOf(BoxedLine $line, TextDirection $direction, TextFragment $fragment): bool
    {
        $middle = ($line->left + $line->right) / 2;

        return $direction === TextDirection::QuarterTurnLeft
            ? $fragment->right >= $middle && $fragment->left <= $line->right
            : $fragment->right >= $line->left && $fragment->left <= $middle;
    }

    /**
     * An upright character without a width stands at the upper edge of its word, as upright text does in pdftohtml. Its
     * width is exactly 0: upright text never runs back, so a negative width is none of it. In the recorded corpora every
     * such fragment is a single character; several letters without a width have no place in an upright line.
     */
    private function isACharacterOf(TextFragment $fragment, BoxedWord $uprightWord): bool
    {
        return $fragment->right === $fragment->left
            && $this->liesAcross($fragment->left, $uprightWord)
            && abs($fragment->top - $uprightWord->top) <= self::TOLERANCE_IN_PIXELS
            && preg_match(self::SINGLE_CHARACTER, $fragment->text) === 1;
    }

    /**
     * The name of a glyph has the width of the sign it names. The sign is set at least as large as the text beside it, so
     * the word lies within the height of the fragment, and the whole width of the fragment lies in the word: on page 1 of
     * awesome-coverletter the fragments reach from 107 to 127 pixels, their words from 114.8 to 126.7, and the first
     * fragment stands at 587 to 598 pixels in a word from 586.9 to 688.0. Turned lines that pdftohtml joined do not fit:
     * a long turned word is higher than the fragment, and behind a short one the fragment reaches into the next line.
     */
    private function isSqueezedOver(TextFragment $fragment, BoxedWord $uprightWord): bool
    {
        return $this->liesAcross($fragment->left, $uprightWord)
            && $this->liesAcross($fragment->right, $uprightWord)
            && $uprightWord->top >= $fragment->top - self::TOLERANCE_IN_PIXELS
            && $uprightWord->bottom <= $fragment->top + $fragment->height + self::TOLERANCE_IN_PIXELS;
    }

    /**
     * @param list<TextFragment> $fragments
     * @param list<RotatedLine>  $lines
     *
     * @return array<int, list<int>> the indexes of the lines that a fragment is a piece of, by the index of the fragment;
     *                               a fragment in none of them is missing
     */
    private function findLineIndexesOf(array $fragments, array $lines): array
    {
        $lineIndexesByObjectId = [];

        foreach ($lines as $line) {
            foreach ($line->fragments as $fragment) {
                $lineIndexesByObjectId[spl_object_id($fragment)][] = $line->index;
            }
        }

        return array_filter(array_map(static fn(TextFragment $fragment): array => $lineIndexesByObjectId[spl_object_id($fragment)] ?? [], $fragments));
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
