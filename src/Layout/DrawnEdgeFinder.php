<?php

declare(strict_types=1);

namespace PdfReader\Layout;

/**
 * Finds the edges that can be seen on a page: the lines, as far as no later fill covers them and their colour differs from
 * the colour under them, and the borders along which the colour of the page changes. A fill that covers the page, or one
 * half of a double page, is the ground of the page and has no border of its own; an image on the bare page has none either.
 *
 * Pieces that lie on one line and touch are one edge: tables draw their lines cell by cell, and a border between two tints
 * often has a line on it.
 *
 * @internal Helper of the drawn grid finder, not part of the public API.
 */
final class DrawnEdgeFinder
{
    /** Edges at most this far apart, side by side, are one line. */
    private const SAME_LINE_POINTS = 1.5;

    /** Pieces of a line at most this far apart, end to end, are one piece. */
    private const GAP_IN_A_LINE_POINTS = 2.0;

    /** Shorter edges are none, like the shorter lines (SvgDrawingReader): the corners of tints that overlap. */
    private const MIN_LENGTH_POINTS = 3.0;

    /** So far beside its border a tint is looked at: tints that overlap or part by less than this touch. */
    private const BESIDE_A_BORDER_POINTS = 0.3;

    /** A fill that ends this close to the edge of the page reaches it. */
    private const AT_THE_EDGE_OF_THE_PAGE_POINTS = 2.0;

    /** A fill lies on a line when it reaches this far over it. */
    private const ACROSS_A_LINE_POINTS = 0.5;

    /**
     * How much may be looked at on a page (PaintedSurface::$stepCount), about half a second: thousands of fills that cross
     * each other would take minutes. The busiest page of the four corpora takes 0.7 million steps.
     */
    private const MAX_STEPS_PER_PAGE = 10_000_000;

    /** So many visible pieces may wait to be joined, for the memory; the most on a page of the corpora are 3562. */
    private const MAX_PIECES_PER_PAGE = 50_000;

    /**
     * @return list<DrawnEdge> none when the page goes over one of the limits or has no end (infinite numbers)
     */
    public function find(DrawnShapes $shapes): array
    {
        if (!is_finite($shapes->pageWidth + $shapes->pageHeight)) {
            return [];
        }

        $surface = new PaintedSurface($shapes->paintedShapes, $shapes->pageWidth, $shapes->pageHeight);
        $lengthsOfWholeLines = $this->lengthsOfWholeLines($shapes->paintedShapes);
        $pieces = [];

        foreach ($shapes->paintedShapes as $order => $shape) {
            if ($shape->kind === PaintedShapeKind::Line) {
                array_push($pieces, ...$this->visiblePiecesOfLine($shape, $order, $lengthsOfWholeLines[$order], $surface));
            } elseif (!$this->isGroundOfThePage($shape, $shapes)) {
                array_push($pieces, ...$this->visibleBordersOf($shape->box, $surface));
            }

            if ($surface->stepCount > self::MAX_STEPS_PER_PAGE || count($pieces) > self::MAX_PIECES_PER_PAGE) {
                return [];
            }
        }

        $edges = array_map($this->joinToOneEdge(...), $this->groupByLine($pieces));

        return array_values(array_filter($edges, static fn(DrawnEdge $edge): bool => $edge->end - $edge->start >= self::MIN_LENGTH_POINTS));
    }

    /**
     * @param list<PaintedShape> $shapes
     *
     * @return array<int, float> for every painted line, by its place in the order: how long it is with the lines that go on
     *                           from it, whatever covers them
     */
    private function lengthsOfWholeLines(array $shapes): array
    {
        $lines = array_filter($shapes, static fn(PaintedShape $shape): bool => $shape->kind === PaintedShapeKind::Line);
        $lengths = [];

        foreach ($this->groupByLine(array_map($this->edgeOfLine(...), $lines)) as $piecesOfALine) {
            $wholeLine = $this->joinToOneEdge($piecesOfALine);
            $lengths += array_fill_keys(array_keys($piecesOfALine), $wholeLine->end - $wholeLine->start);
        }

        return $lengths;
    }

    private function edgeOfLine(PaintedShape $line): DrawnEdge
    {
        $box = $line->box;

        return $box->width() >= $box->height()
            ? new DrawnEdge(true, ($box->top + $box->bottom) / 2, $box->left, $box->right)
            : new DrawnEdge(false, ($box->left + $box->right) / 2, $box->top, $box->bottom);
    }

    private function isGroundOfThePage(PaintedShape $shape, DrawnShapes $shapes): bool
    {
        $tolerance = self::AT_THE_EDGE_OF_THE_PAGE_POINTS;
        $middle = $shapes->pageWidth / 2;
        $isAtTheLeft = $shape->box->left <= $tolerance;
        $isAtTheRight = $shape->box->right >= $shapes->pageWidth - $tolerance;
        $isAsHighAsThePage = $shape->box->top <= $tolerance && $shape->box->bottom >= $shapes->pageHeight - $tolerance;
        $isTheLeftHalf = $isAtTheLeft && abs($shape->box->right - $middle) <= $tolerance;
        $isTheRightHalf = $isAtTheRight && abs($shape->box->left - $middle) <= $tolerance;

        return $isAsHighAsThePage && (($isAtTheLeft && $isAtTheRight) || $isTheLeftHalf || $isTheRightHalf);
    }

    /**
     * @return list<DrawnEdge>
     */
    private function visiblePiecesOfLine(PaintedShape $line, int $order, float $lengthOfTheWholeLine, PaintedSurface $surface): array
    {
        $edge = $this->edgeOfLine($line);
        $quarterOfTheThickness = min($line->box->width(), $line->box->height()) / 4;
        $hasAFillOnIt = $surface->hasAFillAcross($line, $order, $lengthOfTheWholeLine, self::ACROSS_A_LINE_POINTS);
        $pieces = [];

        // Two tints may meet under a line or, painted later, on it: each half of the line is looked at by itself.
        foreach ([$edge->position - $quarterOfTheThickness, $edge->position + $quarterOfTheThickness] as $position) {
            $covers = $surface->coversAlong($edge->isHorizontal, $position, $edge->start, $edge->end);
            $visible = array_filter($covers, static fn(array $cover): bool => $cover['order'] < $order && $cover['colour'] !== $line->colour);

            foreach ($this->joinTouching(array_map(static fn(array $cover): array => [$cover['start'], $cover['end']], $visible)) as [$start, $end]) {
                $pieces[] = new DrawnEdge($edge->isHorizontal, $edge->position, $start, $end, $hasAFillOnIt);
            }
        }

        return $pieces;
    }

    /**
     * @param array<int, array{float, float}> $stretches start and end, ascending
     *
     * @return list<array{float, float}> those that follow each other without a gap as one
     */
    private function joinTouching(array $stretches): array
    {
        $joined = [];
        $current = null;

        foreach ($stretches as [$start, $end]) {
            if ($current !== null && $current[1] !== $start) {
                $joined[] = $current;
                $current = null;
            }

            $current = [$current[0] ?? $start, $end];
        }

        return $current === null ? $joined : [...$joined, $current];
    }

    /**
     * @return list<DrawnEdge> the parts of the four sides of a fill or an image along which the colour of the page changes
     */
    private function visibleBordersOf(DrawingBox $box, PaintedSurface $surface): array
    {
        return [
            ...$this->bordersAlong(true, $box->top, $box->left, $box->right, $surface),
            ...$this->bordersAlong(true, $box->bottom, $box->left, $box->right, $surface),
            ...$this->bordersAlong(false, $box->left, $box->top, $box->bottom, $surface),
            ...$this->bordersAlong(false, $box->right, $box->top, $box->bottom, $surface),
        ];
    }

    /**
     * @return list<DrawnEdge>
     */
    private function bordersAlong(bool $isHorizontal, float $position, float $start, float $end, PaintedSurface $surface): array
    {
        $before = $surface->coversAlong($isHorizontal, $position - self::BESIDE_A_BORDER_POINTS, $start, $end);
        $after = $surface->coversAlong($isHorizontal, $position + self::BESIDE_A_BORDER_POINTS, $start, $end);
        $borders = [];
        [$indexBefore, $indexAfter] = [0, 0];

        while (isset($before[$indexBefore], $after[$indexAfter])) {
            [$oneSide, $otherSide] = [$before[$indexBefore], $after[$indexAfter]];
            $from = max($oneSide['start'], $otherSide['start']);
            $to = min($oneSide['end'], $otherSide['end']);

            if ($this->isBorderBetween($oneSide['colour'], $otherSide['colour'])) {
                $borders[] = [$from, $to];
            }

            $indexBefore += $oneSide['end'] <= $to ? 1 : 0;
            $indexAfter += $otherSide['end'] <= $to ? 1 : 0;
        }

        return array_map(static fn(array $border): DrawnEdge => new DrawnEdge($isHorizontal, $position, ...$border), $this->joinTouching($borders));
    }

    /**
     * @param ?string $colour null for an image
     */
    private function isBorderBetween(?string $colour, ?string $otherColour): bool
    {
        $isImageOnTheBarePage = ($colour === null || $otherColour === null) && ($colour ?? $otherColour) === PaintedSurface::PAPER;

        return $colour !== $otherColour && !$isImageOnTheBarePage;
    }

    /**
     * @param array<int, DrawnEdge> $pieces
     *
     * @return list<non-empty-array<int, DrawnEdge>> those that lie on one line and touch, by their start and with their keys
     */
    private function groupByLine(array $pieces): array
    {
        uasort($pieces, static fn(DrawnEdge $a, DrawnEdge $b): int => [$a->isHorizontal, $a->position] <=> [$b->isHorizontal, $b->position]);
        $groups = [];
        $sideBySide = [];
        $first = null;

        foreach ($pieces as $key => $piece) {
            if ($first !== null && ($piece->isHorizontal !== $first->isHorizontal || $piece->position - $first->position > self::SAME_LINE_POINTS)) {
                array_push($groups, ...$this->groupEndToEnd($sideBySide));
                $sideBySide = [];
                $first = null;
            }

            $first ??= $piece;
            $sideBySide[$key] = $piece;
        }

        return [...$groups, ...$this->groupEndToEnd($sideBySide)];
    }

    /**
     * @param array<int, DrawnEdge> $pieces of one direction, at about the same position
     *
     * @return list<non-empty-array<int, DrawnEdge>>
     */
    private function groupEndToEnd(array $pieces): array
    {
        uasort($pieces, static fn(DrawnEdge $a, DrawnEdge $b): int => $a->start <=> $b->start);
        $groups = [];
        $group = [];
        $end = -INF;

        foreach ($pieces as $key => $piece) {
            if ($group !== [] && $piece->start > $end + self::GAP_IN_A_LINE_POINTS) {
                $groups[] = $group;
                $group = [];
            }

            $group[$key] = $piece;
            $end = max($end, $piece->end);
        }

        return $group === [] ? $groups : [...$groups, $group];
    }

    /**
     * @param non-empty-array<int, DrawnEdge> $pieces by their start; the edge lies where the most of their length lies
     */
    private function joinToOneEdge(array $pieces): DrawnEdge
    {
        $first = $pieces[array_key_first($pieces)];
        $length = array_sum(array_map(static fn(DrawnEdge $piece): float => $piece->end - $piece->start, $pieces));
        $weightedPositions = array_sum(array_map(static fn(DrawnEdge $piece): float => $piece->position * ($piece->end - $piece->start), $pieces));

        return new DrawnEdge(
            $first->isHorizontal,
            $weightedPositions / $length,
            $first->start,
            max(array_map(static fn(DrawnEdge $piece): float => $piece->end, $pieces)),
            array_any($pieces, static fn(DrawnEdge $piece): bool => $piece->hasAFillOnIt),
        );
    }
}
