<?php

declare(strict_types=1);

namespace PdfReader\Structure;

use PdfReader\Layout\LayoutLine;

/**
 * The pieces of a line that stand apart from each other: a gap between two runs is wider than the space between two words. A
 * word in another style is a run of its own too, but no such piece.
 *
 * @internal Helper of the columns from the text, not part of the public API.
 */
final readonly class PiecesOfALine
{
    /**
     * In heights of the line. On the pages of the corpora every value from 0.4 to 0.8 parts the same columns: below it a
     * value and its spread ("7.54 (7.72±0.16)", arxiv-resnet p7) stand apart, above it the first real columns stay joined.
     */
    private const float MIN_GAP_IN_LINE_HEIGHTS = 0.6;

    /**
     * @param list<array{left: float, right: float}> $pieces from left to right
     */
    private function __construct(private array $pieces) {}

    public static function of(LayoutLine $line): self
    {
        $pieces = [];

        foreach ($line->runs as $run) {
            $before = array_pop($pieces);

            if ($before === null) {
                $pieces = [['left' => $run->left, 'right' => $run->right]];
            } elseif ($run->left - $before['right'] < self::MIN_GAP_IN_LINE_HEIGHTS * $line->height) {
                $pieces[] = ['left' => $before['left'], 'right' => max($before['right'], $run->right)];
            } else {
                array_push($pieces, $before, ['left' => $run->left, 'right' => $run->right]);
            }
        }

        return new self($pieces);
    }

    /**
     * @return list<array{left: float, right: float}> from left to right
     */
    public function gaps(): array
    {
        $gaps = [];

        for ($index = 1; $index < count($this->pieces); ++$index) {
            $gaps[] = ['left' => $this->pieces[$index - 1]['right'], 'right' => $this->pieces[$index]['left']];
        }

        return $gaps;
    }

    public function hasAGapAt(float $place): bool
    {
        return array_any($this->gaps(), static fn(array $gap): bool => $gap['left'] <= $place && $gap['right'] >= $place);
    }

    public function isLeftOf(float $place): bool
    {
        return array_all($this->pieces, static fn(array $piece): bool => $piece['right'] <= $place);
    }

    public function isRightOf(float $place): bool
    {
        return array_all($this->pieces, static fn(array $piece): bool => $piece['left'] >= $place);
    }

    public function hasTextOver(float $place): bool
    {
        return array_any($this->pieces, static fn(array $piece): bool => $piece['left'] < $place && $piece['right'] > $place);
    }
}
