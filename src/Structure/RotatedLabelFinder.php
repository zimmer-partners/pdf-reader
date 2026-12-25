<?php

declare(strict_types=1);

namespace PdfReader\Structure;

use PdfReader\Layout\Median;
use PdfReader\Layout\RotatedWord;
use PdfReader\Layout\TextDirection;

/**
 * Groups the rotated words of a page into labels. Lines of the same direction that stand side by side, close to each
 * other and overlapping along the way they run, are one label; so are lines that only a line between them connects.
 *
 * @internal Helper of the structure stages, not part of the public API.
 */
final readonly class RotatedLabelFinder
{
    /**
     * The widest gap between two lines of one label, in letter heights (spec of step 9Bc, "Labels"; the two lines of the
     * form hint of w9 p1 are such a label, "Measured", section 3).
     */
    private const float MAX_GAP_BETWEEN_LINES_IN_LETTER_HEIGHTS = 1.0;

    public function __construct(private LineJoiner $lineJoiner) {}

    /**
     * @param list<RotatedWord> $rotatedWords the words of the page; the words of a line in reading order
     *
     * @return list<RotatedLabel> top to bottom, then left to right
     */
    public function findOnPage(int $pageIndex, array $rotatedWords): array
    {
        $labels = array_map($this->joinLines(...), $this->groupTouchingLines($this->buildLines($pageIndex, $rotatedWords)));
        usort($labels, static fn(RotatedLabel $a, RotatedLabel $b): int => [$a->top, $a->left] <=> [$b->top, $b->left]);

        return $labels;
    }

    /**
     * @param list<RotatedWord> $rotatedWords
     *
     * @return list<RotatedLabel> each line as a label of its own, in the order of pdftotext
     */
    private function buildLines(int $pageIndex, array $rotatedWords): array
    {
        $wordsByLine = [];

        foreach ($rotatedWords as $word) {
            $wordsByLine[$word->lineIndex][] = $word;
        }

        ksort($wordsByLine);

        return array_values(array_map(static fn(array $words): RotatedLabel => self::buildLine($pageIndex, $words), $wordsByLine));
    }

    /**
     * A turned line runs up or down the page, so its extent across is the thickness of the line: its letter height.
     *
     * @param non-empty-list<RotatedWord> $words of one line
     */
    private static function buildLine(int $pageIndex, array $words): RotatedLabel
    {
        $textsOfLines = RotatedWord::textsOfLines($words);
        \assert($textsOfLines !== []);
        $left = min(array_column($words, 'left'));
        $right = max(array_column($words, 'right'));

        return new RotatedLabel(
            $pageIndex,
            $textsOfLines[0],
            $left,
            min(array_column($words, 'top')),
            $right,
            max(array_column($words, 'bottom')),
            $words[0]->direction,
            $right - $left,
            $textsOfLines,
        );
    }

    /**
     * @param list<RotatedLabel> $lines
     *
     * @return list<non-empty-list<RotatedLabel>>
     */
    private function groupTouchingLines(array $lines): array
    {
        $groups = [];

        foreach ($lines as $line) {
            $group = [$line];
            $otherGroups = [];

            // A line that touches several groups connects them to one.
            foreach ($groups as $candidate) {
                if (array_any($candidate, static fn(RotatedLabel $other): bool => self::belongTogether($line, $other))) {
                    $group = [...$candidate, ...$group];
                } else {
                    $otherGroups[] = $candidate;
                }
            }

            $groups = [...$otherGroups, $group];
        }

        return $groups;
    }

    /**
     * The gap is measured in the height of the smaller letters: large letters would reach over a gap that clearly
     * separates the small text beside them. MarginGlossFinder measures the lines of a gloss in the same way.
     */
    private static function belongTogether(RotatedLabel $line, RotatedLabel $other): bool
    {
        $overlapAlongTheRun = min($line->bottom, $other->bottom) - max($line->top, $other->top);
        $smallerLetterHeight = min($line->letterHeight, $other->letterHeight);

        return $line->direction === $other->direction
            && $overlapAlongTheRun > 0.0
            && $line->sidewaysGapTo($other->left, $other->right) <= self::MAX_GAP_BETWEEN_LINES_IN_LETTER_HEIGHTS * $smallerLetterHeight;
    }

    /**
     * @param non-empty-list<RotatedLabel> $lines of one label
     */
    private function joinLines(array $lines): RotatedLabel
    {
        usort($lines, static fn(RotatedLabel $a, RotatedLabel $b): int => self::readingPlaceOf($a) <=> self::readingPlaceOf($b));
        $textsOfLines = array_column($lines, 'text');

        return new RotatedLabel(
            $lines[0]->pageIndex,
            $this->joinTexts($textsOfLines),
            min(array_column($lines, 'left')),
            min(array_column($lines, 'top')),
            max(array_column($lines, 'right')),
            max(array_column($lines, 'bottom')),
            $lines[0]->direction,
            Median::of(array_column($lines, 'letterHeight')),
            $textsOfLines,
        );
    }

    /**
     * Text turned left has its next line on the right, text turned right on the left. Lines on the same base line are
     * read in the direction of the text.
     *
     * @return array{float, float} grows in reading order
     */
    private static function readingPlaceOf(RotatedLabel $line): array
    {
        return $line->direction === TextDirection::QuarterTurnLeft ? [$line->left, -$line->bottom] : [-$line->right, $line->top];
    }

    /**
     * @param non-empty-list<string> $textsOfLines
     */
    private function joinTexts(array $textsOfLines): string
    {
        $text = array_shift($textsOfLines);

        foreach ($textsOfLines as $textOfALine) {
            $text = $this->lineJoiner->join($text, $textOfALine);
        }

        return $text;
    }
}
