<?php

declare(strict_types=1);

namespace PdfReader\Layout;

use PdfReader\Structure\AmountText;

/**
 * pdftohtml writes cells of neighbouring columns as one text when spaces are all that stand between them
 * ("20 300 679 847  19 613 457 323"): two or more spaces tell the cells apart. Only a text of nothing but numbers is
 * cut, because a justified line has double spaces too. The XML gives no positions inside a text, so the edges of the
 * cells are estimated from the widths of the characters and, where the page tells it, from the width of a digit.
 *
 * @internal Helper of the layout reader, not part of the public API.
 */
final readonly class FusedCells
{
    private const BETWEEN_CELLS = '/[\s\x{00A0}]{2,}/u';

    private const LEADING_SPACES = '/^[\s\x{00A0}]*/u';

    /** A number, with signs and marks but without letters, or the dash of an empty cell. */
    private const CELL_PATTERN = '/^(?:\P{L}*\d\P{L}*|[-–—]+)$/u';

    /** Spaces, points, commas and apostrophes are about half as wide as a digit. */
    private const NARROW_CHARACTERS = '/[\s\x{00A0}.,\'’‘ʹ´]/u';

    private const NARROW_CHARACTER_WIDTH = 0.5;

    public function __construct(private AmountText $amountText) {}

    /**
     * @param string $rawText    the text of the fragment with its spaces as pdftohtml wrote them
     * @param ?float $digitWidth the width of a digit set like the fragment, when the page tells it
     *
     * @return non-empty-list<TextFragment> one fragment for each cell; the given one when it is not several cells
     */
    public function of(string $rawText, TextFragment $fragment, ?float $digitWidth): array
    {
        $parts = preg_split(self::BETWEEN_CELLS, $rawText, -1, PREG_SPLIT_OFFSET_CAPTURE | PREG_SPLIT_NO_EMPTY) ?: [];

        if (count($parts) < 2 || array_any($parts, fn(array $part): bool => !$this->isCell($part[0]))) {
            return [$fragment];
        }

        $widthPerCharacter = ($fragment->right - $fragment->left) / self::widthInDigits($rawText);
        $areGapsWiderThanTheirSpaces = $digitWidth !== null && $digitWidth < $widthPerCharacter;
        $edges = $areGapsWiderThanTheirSpaces
            ? $this->estimateEdgesBySpacesOfGaps($rawText, $parts, $fragment, $digitWidth)
            : $this->estimateEdgesByCharacterWidths($rawText, $parts, $fragment, $widthPerCharacter);
        $lastIndex = count($parts) - 1;
        $cells = [];

        foreach ($parts as $index => [$text]) {
            [$left, $right] = $edges[$index];

            $cells[] = new TextFragment(
                trim($text),
                $index > 0 || $fragment->spaceBefore,
                $index < $lastIndex || $fragment->spaceAfter,
                $fragment->top,
                $left,
                // The last cell ends where the text ends, as a cell that pdftohtml kept apart does.
                $index < $lastIndex ? $right : $fragment->right,
                $fragment->height,
                $fragment->fontSize,
                $fragment->bold,
                $fragment->italic,
                $fragment->isMarginReference,
                $fragment->isDrawnTwice,
            );
        }

        return $cells;
    }

    /**
     * Every character, a space too, is taken to be as wide as its share of the whole text.
     *
     * @param non-empty-list<array{string, int}> $parts the cells with their byte offsets in the text
     *
     * @return non-empty-list<array{float, float}> the left and right edge of each cell
     */
    private function estimateEdgesByCharacterWidths(string $rawText, array $parts, TextFragment $fragment, float $widthPerCharacter): array
    {
        return array_map(static function (array $part) use ($rawText, $fragment, $widthPerCharacter): array {
            $left = $fragment->left + $widthPerCharacter * self::widthInDigits(substr($rawText, 0, $part[1]));

            return [$left, $left + $widthPerCharacter * self::widthInDigits($part[0])];
        }, $parts);
    }

    /**
     * The cells are as wide as their digits. pdftohtml writes a wider gap as more spaces, so the rest of the width is
     * shared by the gaps in proportion to their spaces. A space behind the last cell takes no share: the width of the
     * budget of Zurich holds none for it.
     *
     * @param non-empty-list<array{string, int}> $parts the cells with their byte offsets in the text, at least two
     *
     * @return non-empty-list<array{float, float}> the left and right edge of each cell
     */
    private function estimateEdgesBySpacesOfGaps(string $rawText, array $parts, TextFragment $fragment, float $digitWidth): array
    {
        $widths = array_map(static fn(array $part): float => $digitWidth * self::widthInDigits(trim($part[0])), $parts);
        $spaceCounts = $this->countSpacesOfEachGap($rawText, $parts);
        // A single leading space belongs to the first part, so its offset does not tell where the digits start.
        $textFromFirstCell = (string) preg_replace(self::LEADING_SPACES, '', $rawText);
        $leadingWidth = $digitWidth * (self::widthInDigits($rawText) - self::widthInDigits($textFromFirstCell));
        $widthPerSpace = ($fragment->right - $fragment->left - $leadingWidth - array_sum($widths)) / array_sum($spaceCounts);
        $left = $fragment->left + $leadingWidth;
        $edges = [];

        foreach ($widths as $index => $width) {
            $edges[] = [$left, $left + $width];
            $left += $width + $widthPerSpace * ($spaceCounts[$index] ?? 0);
        }

        return $edges;
    }

    /**
     * @param non-empty-list<array{string, int}> $parts the cells with their byte offsets in the text, at least two
     *
     * @return list<int> the number of spaces between each cell and the next one
     */
    private function countSpacesOfEachGap(string $rawText, array $parts): array
    {
        return array_map(static function (array $part, array $nextPart) use ($rawText): int {
            $end = $part[1] + strlen($part[0]);

            return mb_strlen(substr($rawText, $end, $nextPart[1] - $end));
        }, array_slice($parts, 0, -1), array_slice($parts, 1));
    }

    private function isCell(string $text): bool
    {
        return preg_match(self::CELL_PATTERN, trim($text)) === 1 || $this->amountText->isAmount($text);
    }

    /** The width of a text in digits, estimated from its characters. */
    public static function widthInDigits(string $text): float
    {
        return mb_strlen($text) - (1.0 - self::NARROW_CHARACTER_WIDTH) * (int) preg_match_all(self::NARROW_CHARACTERS, $text);
    }
}
