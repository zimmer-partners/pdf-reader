<?php

declare(strict_types=1);

namespace PdfReader\Layout;

/**
 * The boxes of a page by their height on it, so that not every one of them is looked at for every group of cells.
 *
 * @internal Helper of the drawn grid finder, not part of the public API.
 */
final readonly class DrawingBoxIndex
{
    /** The page is parted into so many stretches from top to bottom; a high box stands in all it reaches. */
    private const STRETCHES_PER_PAGE = 100;

    /** @var array<int, non-empty-list<DrawingBox>> */
    private array $boxesByStretch;

    /**
     * @param list<DrawingBox> $boxes
     * @param float            $pageHeight above 0, in the unit of the boxes
     */
    public function __construct(array $boxes, private float $pageHeight)
    {
        $boxesByStretch = [];

        foreach ($boxes as $box) {
            for ($stretch = $this->stretchAt($box->top), $last = $this->stretchAt($box->bottom); $stretch <= $last; ++$stretch) {
                $boxesByStretch[$stretch][] = $box;
            }
        }

        $this->boxesByStretch = $boxesByStretch;
    }

    /**
     * @return list<DrawingBox> those that reach into the heights or touch them, each once
     */
    public function findBetween(float $top, float $bottom): array
    {
        $first = $this->stretchAt($top);
        $found = [];

        for ($stretch = $first, $last = $this->stretchAt($bottom); $stretch <= $last; ++$stretch) {
            foreach ($this->boxesByStretch[$stretch] ?? [] as $box) {
                $isFoundBefore = $stretch > $first && $this->stretchAt($box->top) < $stretch;

                if (!$isFoundBefore && $box->top <= $bottom && $box->bottom >= $top) {
                    $found[] = $box;
                }
            }
        }

        return $found;
    }

    private function stretchAt(float $height): int
    {
        return (int) max(0.0, min(self::STRETCHES_PER_PAGE - 1.0, $height / $this->pageHeight * self::STRETCHES_PER_PAGE));
    }
}
