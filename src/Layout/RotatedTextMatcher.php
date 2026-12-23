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
     * A rotated line is as thick as its letters are high (0.9 to 1.1 times the height of its fragment on real pages).
     * Of the boxes that a fragment only seems to turn, upright digits beside it reach 0.57 and an upright word 3.27.
     */
    private const float MIN_THICKNESS_IN_HEIGHTS = 0.7;
    private const float MAX_THICKNESS_IN_HEIGHTS = 1.5;

    /**
     * @param list<TextFragment> $fragmentsWithoutWidth the fragments of the page that pdftohtml gives no width
     */
    public function match(PageWordBoxes $boxes, array $fragmentsWithoutWidth, float $pageWidth, float $pageHeight): RotatedTextOfPage
    {
        $rotatedLines = $this->findRotatedLines($boxes, $fragmentsWithoutWidth);
        $indexesOfRotatedLines = array_map(static fn(RotatedLine $line): int => $line->index, $rotatedLines);
        $uprightLines = array_values(array_diff_key($boxes->lines, array_flip($indexesOfRotatedLines)));
        $fragmentsInRotatedLines = array_merge(...array_map(static fn(RotatedLine $line): array => $line->fragments, $rotatedLines));
        $upright = [];
        $outside = [];
        $unplaced = [];

        foreach ($fragmentsWithoutWidth as $index => $fragment) {
            if (in_array($fragment, $fragmentsInRotatedLines, true)) {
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
        $directions = array_filter(
            array_map(fn(BoxedLine $line): ?TextDirection => $this->findDirection($line, $fragmentsWithoutWidth), $boxes->lines),
            static fn(?TextDirection $direction): bool => $direction !== null,
        );
        $linesThatRunUpOrDown = array_intersect_key($boxes->lines, $directions);
        $fragmentsByLine = [];

        foreach ($fragmentsWithoutWidth as $fragment) {
            $lineIndex = $this->findIndexOfTheLineAt($fragment, $linesThatRunUpOrDown);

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
     * Several words show the direction by their order. One word shows it only together with its fragment, because the
     * shape of its box is no sign: "II." is taller than wide and a turned "1" is wider than tall.
     *
     * @param list<TextFragment> $fragmentsWithoutWidth
     */
    private function findDirection(BoxedLine $line, array $fragmentsWithoutWidth): ?TextDirection
    {
        if (count($line->words) > 1) {
            return $this->findDirectionOfTheWords($line);
        }

        foreach ($fragmentsWithoutWidth as $fragment) {
            $direction = $this->findDirectionByTheStartOf($fragment, $line);

            if ($direction !== null) {
                return $direction;
            }
        }

        return null;
    }

    /**
     * The words of a rotated line stand above each other. Words that also stand beside each other are upright, with one
     * of them set high (a full stop behind a piece of a large brace).
     */
    private function findDirectionOfTheWords(BoxedLine $line): ?TextDirection
    {
        $first = $line->words[0];
        $last = $line->words[count($line->words) - 1];
        $wayDown = ($last->top + $last->bottom - $first->top - $first->bottom) / 2;
        $wayAcross = ($last->left + $last->right - $first->left - $first->right) / 2;
        $areBesideEachOther = $first->right <= $last->left || $last->right <= $first->left;

        if ($areBesideEachOther || abs($wayDown) <= abs($wayAcross)) {
            return null;
        }

        return $wayDown < 0 ? TextDirection::QuarterTurnLeft : TextDirection::QuarterTurnRight;
    }

    /**
     * Text turned to the left starts at the lower edge of its line and has its base line near the right edge; text turned
     * to the right starts at the upper edge with the base line near the left edge.
     */
    private function findDirectionByTheStartOf(TextFragment $fragment, BoxedLine $line): ?TextDirection
    {
        $thickness = $line->right - $line->left;
        $hasTheHeightOfTheFragment = $thickness >= self::MIN_THICKNESS_IN_HEIGHTS * $fragment->height && $thickness <= self::MAX_THICKNESS_IN_HEIGHTS * $fragment->height;

        if (!$hasTheHeightOfTheFragment || !$this->liesAcross($fragment->left, $line)) {
            return null;
        }

        $isBaseLineNearTheRightEdge = $line->right - $fragment->left < $fragment->left - $line->left;
        $direction = $isBaseLineNearTheRightEdge ? TextDirection::QuarterTurnLeft : TextDirection::QuarterTurnRight;
        $startOfTheLine = $isBaseLineNearTheRightEdge ? $line->bottom : $line->top;
        $wayIntoTheLine = $direction->positionAlong(RotatedLine::startOf($fragment)) - $direction->positionAlong($startOfTheLine);
        $startsWithTheLine = $wayIntoTheLine >= -RotatedLine::toleranceBeforeTheBoxOf($fragment) && $wayIntoTheLine <= RotatedLine::toleranceAlongOf($fragment);

        return $startsWithTheLine ? $direction : null;
    }

    /**
     * Where two lines overlap (a tab drawn twice, a little beside itself), the fragment belongs to the one that it
     * overshoots the least.
     *
     * @param array<int, BoxedLine> $lines the lines that run up or down, by their index on the page
     */
    private function findIndexOfTheLineAt(TextFragment $fragment, array $lines): ?int
    {
        $start = RotatedLine::startOf($fragment);
        $indexOfTheNearest = null;
        $smallestDistance = RotatedLine::toleranceBeforeTheBoxOf($fragment);

        foreach ($lines as $index => $line) {
            $distance = max($line->top - $start, $start - $line->bottom, 0.0);
            $isNearer = $indexOfTheNearest === null ? $distance <= $smallestDistance : $distance < $smallestDistance;

            if ($isNearer && $this->liesAcross($fragment->left, $line)) {
                $indexOfTheNearest = $index;
                $smallestDistance = $distance;
            }
        }

        return $indexOfTheNearest;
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
