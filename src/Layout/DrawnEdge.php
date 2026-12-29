<?php

declare(strict_types=1);

namespace PdfReader\Layout;

/**
 * A horizontal or vertical edge that can be seen on a page, in points: a line, or a border along which the colour of the
 * page changes. A horizontal edge runs from $start to $end along x at the height $position, a vertical one along y.
 *
 * @internal Helper of the drawn grid finder, not part of the public API.
 */
final readonly class DrawnEdge
{
    /**
     * @param bool $hasAFillOnIt whether a filled rectangle that was painted after the line lies across it and is shorter
     */
    public function __construct(
        public bool $isHorizontal,
        public float $position,
        public float $start,
        public float $end,
        public bool $hasAFillOnIt = false,
    ) {}

    public function box(): DrawingBox
    {
        return $this->isHorizontal
            ? new DrawingBox($this->start, $this->position, $this->end, $this->position)
            : new DrawingBox($this->position, $this->start, $this->position, $this->end);
    }

    /**
     * Whether an edge of the other direction crosses this one or ends at it, to within the distance.
     */
    public function isMeeting(self $crossing, float $distance): bool
    {
        return $this->start - $distance <= $crossing->position && $crossing->position <= $this->end + $distance
            && $crossing->start - $distance <= $this->position && $this->position <= $crossing->end + $distance;
    }
}
