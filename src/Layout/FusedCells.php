<?php

declare(strict_types=1);

namespace PdfReader\Layout;

use PdfReader\Structure\AmountText;

/**
 * pdftohtml writes cells of neighbouring columns as one text when spaces are all that stand between them
 * ("20 300 679 847  19 613 457 323"): two or more spaces tell the cells apart. Only a text of nothing but numbers is
 * cut, because a justified line has double spaces too. The XML gives no positions inside a text, so the edges of the
 * cells are estimated from the widths of the characters.
 *
 * @internal Helper of the layout reader, not part of the public API.
 */
final readonly class FusedCells
{
    private const BETWEEN_CELLS = '/[\s\x{00A0}]{2,}/u';

    /** A number, with signs and marks but without letters, or the dash of an empty cell. */
    private const CELL_PATTERN = '/^(?:\P{L}*\d\P{L}*|[-–—]+)$/u';

    /** Spaces, points, commas and apostrophes are about half as wide as a digit. */
    private const NARROW_CHARACTERS = '/[\s\x{00A0}.,\'’‘ʹ´]/u';

    private const NARROW_CHARACTER_WIDTH = 0.5;

    public function __construct(private AmountText $amountText) {}

    /**
     * @param string $rawText the text of the fragment with its spaces as pdftohtml wrote them
     *
     * @return non-empty-list<TextFragment> one fragment for each cell; the given one when it is not several cells
     */
    public function of(string $rawText, TextFragment $fragment): array
    {
        $parts = preg_split(self::BETWEEN_CELLS, $rawText, -1, PREG_SPLIT_OFFSET_CAPTURE | PREG_SPLIT_NO_EMPTY) ?: [];

        if (count($parts) < 2 || array_any($parts, fn(array $part): bool => !$this->isCell($part[0]))) {
            return [$fragment];
        }

        $unit = ($fragment->right - $fragment->left) / self::widthInDigits($rawText);
        $lastIndex = count($parts) - 1;
        $cells = [];

        foreach ($parts as $index => [$text, $byteOffset]) {
            $left = $fragment->left + $unit * self::widthInDigits(substr($rawText, 0, $byteOffset));

            $cells[] = new TextFragment(
                trim($text),
                $index > 0 || $fragment->spaceBefore,
                $index < $lastIndex || $fragment->spaceAfter,
                $fragment->top,
                $left,
                // The last cell ends where the text ends, as a cell that pdftohtml kept apart does.
                $index < $lastIndex ? $left + $unit * self::widthInDigits($text) : $fragment->right,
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
