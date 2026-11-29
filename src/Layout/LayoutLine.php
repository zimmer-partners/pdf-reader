<?php

declare(strict_types=1);

namespace PdfReader\Layout;

/**
 * One line of text on a PDF page with the facts that tell headings from body text. The text is the texts of the runs,
 * separated by single spaces; lines built without runs (in tests) have none.
 */
final readonly class LayoutLine
{
    /**
     * @param list<LayoutRun> $runs the pieces of the line from left to right
     */
    public function __construct(
        public string $text,
        public float $fontSize,
        public bool $bold,
        public float $top,
        public float $left,
        public float $right,
        public float $height,
        public array $runs = [],
    ) {
    }

    /**
     * Lines with the same key look alike: used to find the body style and to rank heading styles.
     */
    public function styleKey(): string
    {
        return sprintf('%.0f|%d', $this->fontSize, $this->bold ? 1 : 0);
    }

    /**
     * The widest gap between two runs of the line; 0 for a line without runs or with one run. Labels at the same height
     * (the street names of a map) form a row with huge gaps, a sentence has none.
     */
    public function largestGapBetweenRuns(): float
    {
        $largest = 0.0;

        for ($index = 1; $index < count($this->runs); ++$index) {
            $largest = max($largest, $this->runs[$index]->left - $this->runs[$index - 1]->right);
        }

        return $largest;
    }

    public function width(): float
    {
        return $this->right - $this->left;
    }
}
