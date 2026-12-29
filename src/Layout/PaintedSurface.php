<?php

declare(strict_types=1);

namespace PdfReader\Layout;

/**
 * The filled rectangles and the images of a page as they lie on each other: which colour can be seen at a place. Of the
 * shapes at one place the one painted last is seen; where nothing is painted, the white paper.
 *
 * The shapes are kept by the strips of the page they reach into, so that a question looks only at those of its strip.
 *
 * @internal Helper of the drawn grid finder, not part of the public API.
 */
final class PaintedSurface
{
    public const PAPER = '#ffffff';

    /** Strips per side of the page; twice or four times as many made no page of the corpora faster. */
    private const STRIP_COUNT = 64;

    /** How many covers and parts of stretches were looked at so far: the work a page costs. */
    public private(set) int $stepCount = 0;

    /** @var array<int, PaintedShape> the fills and images by their place in the order of painting */
    private readonly array $covers;

    /** @var array<int, list<int>> the orders of the covers in every strip across the page, the last painted first */
    private readonly array $rows;

    /** @var array<int, list<int>> the same for the strips down the page */
    private readonly array $columns;

    /**
     * @param list<PaintedShape> $shapes in the order of painting
     */
    public function __construct(array $shapes, private readonly float $pageWidth, private readonly float $pageHeight)
    {
        $this->covers = array_filter($shapes, static fn(PaintedShape $shape): bool => $shape->kind !== PaintedShapeKind::Line);
        $rows = $columns = array_fill(0, self::STRIP_COUNT, []);

        foreach (array_reverse($this->covers, true) as $order => $cover) {
            for ($strip = $this->stripOf($cover->box->top, $pageHeight); $strip <= $this->stripOf($cover->box->bottom, $pageHeight); ++$strip) {
                $rows[$strip][] = $order;
            }

            for ($strip = $this->stripOf($cover->box->left, $pageWidth); $strip <= $this->stripOf($cover->box->right, $pageWidth); ++$strip) {
                $columns[$strip][] = $order;
            }
        }

        $this->rows = $rows;
        $this->columns = $columns;
    }

    /**
     * What can be seen along a horizontal or vertical stretch.
     *
     * @return list<array{start: float, end: float, order: int, colour: ?string}> from start to end without a gap; the order
     *         is that of the cover in the painting, -1 for the paper, the colour null for an image
     */
    public function coversAlong(bool $isHorizontal, float $position, float $start, float $end): array
    {
        $uncovered = [[$start, $end]];
        $pieces = [];

        foreach ($this->ordersAt($isHorizontal, $position, $start, $end) as $order) {
            if ($uncovered === []) {
                break;
            }

            $this->stepCount += count($uncovered);
            $reach = $this->reachAt($this->covers[$order]->box, $isHorizontal, $position);

            if ($reach === null || $reach[0] >= $end || $reach[1] <= $start) {
                continue;
            }

            [$covered, $uncovered] = $this->partAt($uncovered, ...$reach);

            foreach ($covered as [$from, $to]) {
                $pieces[] = ['start' => $from, 'end' => $to, 'order' => $order, 'colour' => $this->covers[$order]->colour];
            }
        }

        foreach ($uncovered as [$from, $to]) {
            $pieces[] = ['start' => $from, 'end' => $to, 'order' => -1, 'colour' => self::PAPER];
        }

        $this->stepCount += count($pieces);
        usort($pieces, static fn(array $a, array $b): int => $a['start'] <=> $b['start']);

        return $pieces;
    }

    /**
     * Whether a filled rectangle that was painted after the line lies across it and is shorter than the whole line that
     * this one is a piece of, by more than the tolerance.
     */
    public function hasAFillAcross(PaintedShape $line, int $orderOfTheLine, float $lengthOfTheWholeLine, float $tolerance): bool
    {
        $isHorizontal = $line->box->width() >= $line->box->height();
        [$start, $end, $near, $far] = $isHorizontal
            ? [$line->box->left, $line->box->right, $line->box->top, $line->box->bottom]
            : [$line->box->top, $line->box->bottom, $line->box->left, $line->box->right];

        foreach ($this->ordersAt($isHorizontal, ($near + $far) / 2, $start, $end) as $order) {
            if ($order < $orderOfTheLine) {
                break;
            }

            ++$this->stepCount;
            $cover = $this->covers[$order];
            $reach = $this->reachAt($cover->box, $isHorizontal, $near - $tolerance);
            $isAcross = $reach !== null && $this->reachAt($cover->box, $isHorizontal, $far + $tolerance) !== null;

            if ($cover->kind === PaintedShapeKind::Fill && $isAcross
                && min($reach[1], $end) - max($reach[0], $start) > $tolerance
                && $reach[1] - $reach[0] < $lengthOfTheWholeLine - $tolerance) {
                return true;
            }
        }

        return false;
    }

    /**
     * The covers that can lie at the stretch: those of the strip along it or, for a stretch so short that it stays in one
     * strip of the other direction, those of that strip when they are fewer.
     *
     * @return list<int> the last painted first
     */
    private function ordersAt(bool $isHorizontal, float $position, float $start, float $end): array
    {
        [$along, $side, $across, $otherSide] = $isHorizontal
            ? [$this->rows, $this->pageHeight, $this->columns, $this->pageWidth]
            : [$this->columns, $this->pageWidth, $this->rows, $this->pageHeight];
        $ordersAlong = $along[$this->stripOf($position, $side)];
        $firstStrip = $this->stripOf($start, $otherSide);

        if ($firstStrip !== $this->stripOf($end, $otherSide)) {
            return $ordersAlong;
        }

        return count($across[$firstStrip]) < count($ordersAlong) ? $across[$firstStrip] : $ordersAlong;
    }

    /**
     * @return ?array{float, float} from where to where the box reaches along the line at the position; null beside the box
     */
    private function reachAt(DrawingBox $box, bool $isHorizontal, float $position): ?array
    {
        if ($isHorizontal) {
            return $box->top < $position && $position < $box->bottom ? [$box->left, $box->right] : null;
        }

        return $box->left < $position && $position < $box->right ? [$box->top, $box->bottom] : null;
    }

    /**
     * Parts the stretches at a cover.
     *
     * @param list<array{float, float}> $stretches
     *
     * @return array{list<array{float, float}>, list<array{float, float}>} the parts inside the cover and those beside it
     */
    private function partAt(array $stretches, float $coverStart, float $coverEnd): array
    {
        $inside = [];
        $beside = [];

        foreach ($stretches as [$start, $end]) {
            $from = max($start, $coverStart);
            $to = min($end, $coverEnd);

            if ($from >= $to) {
                $beside[] = [$start, $end];
                continue;
            }

            $inside[] = [$from, $to];

            if ($start < $from) {
                $beside[] = [$start, $from];
            }

            if ($to < $end) {
                $beside[] = [$to, $end];
            }
        }

        return [$inside, $beside];
    }

    private function stripOf(float $position, float $pageSide): int
    {
        return max(0, min(self::STRIP_COUNT - 1, (int) floor($position / $pageSide * self::STRIP_COUNT)));
    }
}
