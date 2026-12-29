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

    /**
     * @return list<DrawnEdge> none when the page takes more steps than the limit or has no end (infinite numbers)
     */
    public function find(DrawnShapes $shapes): array
    {
        if (!is_finite($shapes->pageWidth + $shapes->pageHeight)) {
            return [];
        }

        $surface = new PaintedSurface($shapes->paintedShapes, $shapes->pageWidth, $shapes->pageHeight);
        $pieces = [];

        foreach ($shapes->paintedShapes as $order => $shape) {
            if ($shape->kind === PaintedShapeKind::Line) {
                array_push($pieces, ...$this->visiblePiecesOfLine($shape, $order, $surface));
            } elseif (!$this->isGroundOfThePage($shape, $shapes)) {
                array_push($pieces, ...$this->visibleBordersOf($shape->box, $surface));
            }

            if ($surface->stepCount > self::MAX_STEPS_PER_PAGE) {
                return [];
            }
        }

        return [
            ...$this->joinPiecesOfOneLine(array_filter($pieces, static fn(DrawnEdge $piece): bool => $piece->isHorizontal)),
            ...$this->joinPiecesOfOneLine(array_filter($pieces, static fn(DrawnEdge $piece): bool => !$piece->isHorizontal)),
        ];
    }

    private function isGroundOfThePage(PaintedShape $shape, DrawnShapes $shapes): bool
    {
        $tolerance = self::AT_THE_EDGE_OF_THE_PAGE_POINTS;
        $middle = $shapes->pageWidth / 2;
        $startsAtTheLeft = $shape->box->left <= $tolerance;
        $endsAtTheRight = $shape->box->right >= $shapes->pageWidth - $tolerance;
        $isAsHighAsThePage = $shape->box->top <= $tolerance && $shape->box->bottom >= $shapes->pageHeight - $tolerance;
        $coversTheLeftHalf = $startsAtTheLeft && abs($shape->box->right - $middle) <= $tolerance;
        $coversTheRightHalf = $endsAtTheRight && abs($shape->box->left - $middle) <= $tolerance;

        return $isAsHighAsThePage && (($startsAtTheLeft && $endsAtTheRight) || $coversTheLeftHalf || $coversTheRightHalf);
    }

    /**
     * @return list<DrawnEdge>
     */
    private function visiblePiecesOfLine(PaintedShape $line, int $order, PaintedSurface $surface): array
    {
        $box = $line->box;
        $isHorizontal = $box->width() >= $box->height();
        [$start, $end, $near, $far] = $isHorizontal ? [$box->left, $box->right, $box->top, $box->bottom] : [$box->top, $box->bottom, $box->left, $box->right];
        $hasAFillOnIt = $surface->hasAFillAcross($line, $order, self::ACROSS_A_LINE_POINTS);
        $pieces = [];

        // Two tints may meet under a line or, painted later, on it: each half of the line is looked at by itself.
        foreach ([($near * 3 + $far) / 4, ($near + $far * 3) / 4] as $position) {
            foreach ($surface->coversAlong($isHorizontal, $position, $start, $end) as $cover) {
                if ($cover['order'] < $order && $cover['colour'] !== $line->colour) {
                    $pieces[] = new DrawnEdge($isHorizontal, ($near + $far) / 2, $cover['start'], $cover['end'], $hasAFillOnIt);
                }
            }
        }

        return $pieces;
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
                $borders[] = new DrawnEdge($isHorizontal, $position, $from, $to);
            }

            $indexBefore += $oneSide['end'] <= $to ? 1 : 0;
            $indexAfter += $otherSide['end'] <= $to ? 1 : 0;
        }

        return $borders;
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
     * @param array<int, DrawnEdge> $pieces of one direction
     *
     * @return list<DrawnEdge>
     */
    private function joinPiecesOfOneLine(array $pieces): array
    {
        usort($pieces, static fn(DrawnEdge $a, DrawnEdge $b): int => $a->position <=> $b->position);
        $edges = [];
        $sideBySide = [];

        foreach ($pieces as $piece) {
            if ($sideBySide !== [] && $piece->position - $sideBySide[0]->position > self::SAME_LINE_POINTS) {
                array_push($edges, ...$this->joinPiecesEndToEnd($sideBySide));
                $sideBySide = [];
            }

            $sideBySide[] = $piece;
        }

        return [...$edges, ...$this->joinPiecesEndToEnd($sideBySide)];
    }

    /**
     * @param list<DrawnEdge> $pieces of one direction, at about the same position
     *
     * @return list<DrawnEdge> without those too short for an edge
     */
    private function joinPiecesEndToEnd(array $pieces): array
    {
        usort($pieces, static fn(DrawnEdge $a, DrawnEdge $b): int => $a->start <=> $b->start);
        $edges = [];
        $joined = [];
        $end = -INF;

        foreach ($pieces as $piece) {
            if ($joined !== [] && $piece->start > $end + self::GAP_IN_A_LINE_POINTS) {
                $edges[] = $this->joinToOneEdge($joined);
                $joined = [];
                $end = -INF;
            }

            $joined[] = $piece;
            $end = max($end, $piece->end);
        }

        if ($joined !== []) {
            $edges[] = $this->joinToOneEdge($joined);
        }

        return array_values(array_filter($edges, static fn(DrawnEdge $edge): bool => $edge->end - $edge->start >= self::MIN_LENGTH_POINTS));
    }

    /**
     * @param non-empty-list<DrawnEdge> $pieces by their start; the edge lies where the most of their length lies
     */
    private function joinToOneEdge(array $pieces): DrawnEdge
    {
        $length = array_sum(array_map(static fn(DrawnEdge $piece): float => $piece->end - $piece->start, $pieces));
        $weightedPositions = array_sum(array_map(static fn(DrawnEdge $piece): float => $piece->position * ($piece->end - $piece->start), $pieces));

        return new DrawnEdge(
            $pieces[0]->isHorizontal,
            $weightedPositions / $length,
            $pieces[0]->start,
            max(array_map(static fn(DrawnEdge $piece): float => $piece->end, $pieces)),
            array_any($pieces, static fn(DrawnEdge $piece): bool => $piece->hasAFillOnIt),
        );
    }
}
