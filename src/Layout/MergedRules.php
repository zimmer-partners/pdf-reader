<?php

declare(strict_types=1);

namespace PdfReader\Layout;

/**
 * The ruled lines of a page joined into the lines a reader sees: the pieces of one border (drawn per cell, or as two
 * lines next to each other) become one vertical line at one x, or one horizontal line at one y, with the stretches it
 * covers.
 *
 * @internal Helper of the ruled grid refiner, not part of the public API.
 */
final readonly class MergedRules
{
    /** Lines this close across are one line: two borders of neighbouring cells, or a double line. */
    private const SAME_LINE_TOLERANCE_IN_PIXELS = 4.0;
    /** Pieces of a line this close along are one stretch: the gap where two borders cross. */
    private const SAME_STRETCH_GAP_IN_PIXELS = 4.0;

    /**
     * @param list<array{position: float, stretches: non-empty-list<array{float, float}>}> $verticals   by x
     * @param list<array{position: float, stretches: non-empty-list<array{float, float}>}> $horizontals by y
     */
    private function __construct(
        public array $verticals,
        public array $horizontals,
    ) {}

    /**
     * @param list<RuledLine> $lines
     */
    public static function of(array $lines): self
    {
        return new self(
            self::merge(array_values(array_filter($lines, static fn(RuledLine $line): bool => !$line->isHorizontal))),
            self::merge(array_values(array_filter($lines, static fn(RuledLine $line): bool => $line->isHorizontal))),
        );
    }

    /**
     * The same lines without the vertical stretches shorter than $minLength: strokes of letters drawn as outlines, not
     * borders.
     */
    public function withoutShortVerticals(float $minLength): self
    {
        $verticals = [];

        foreach ($this->verticals as $vertical) {
            $stretches = array_values(array_filter($vertical['stretches'], static fn(array $stretch): bool => $stretch[1] - $stretch[0] >= $minLength));

            if ($stretches !== []) {
                $verticals[] = ['position' => $vertical['position'], 'stretches' => $stretches];
            }
        }

        return new self($verticals, $this->horizontals);
    }

    /**
     * The same lines without the vertical stretches that lie between the two heights: the rules of a grid that has been
     * read, so the next one is looked for among the others.
     */
    public function withoutVerticalsBetween(float $top, float $bottom): self
    {
        $verticals = [];

        foreach ($this->verticals as $vertical) {
            $stretches = array_values(array_filter($vertical['stretches'], static fn(array $stretch): bool => ($stretch[0] + $stretch[1]) / 2 < $top
                || ($stretch[0] + $stretch[1]) / 2 > $bottom));

            if ($stretches !== []) {
                $verticals[] = ['position' => $vertical['position'], 'stretches' => $stretches];
            }
        }

        return new self($verticals, $this->horizontals);
    }

    /**
     * How much of the stretch from $start to $end the line covers.
     *
     * @param list<array{float, float}> $stretches
     */
    public static function measureCover(array $stretches, float $start, float $end): float
    {
        $covered = 0.0;

        foreach ($stretches as [$from, $to]) {
            $covered += max(0.0, min($to, $end) - max($from, $start));
        }

        return $covered;
    }

    /**
     * @param list<RuledLine> $lines
     *
     * @return list<array{position: float, stretches: non-empty-list<array{float, float}>}>
     */
    private static function merge(array $lines): array
    {
        usort($lines, static fn(RuledLine $a, RuledLine $b): int => $a->position <=> $b->position);

        $groups = [];

        foreach ($lines as $line) {
            $last = array_key_last($groups);

            if ($last !== null && $line->position - $groups[$last]['last'] <= self::SAME_LINE_TOLERANCE_IN_PIXELS) {
                $groups[$last]['lines'][] = $line;
                $groups[$last]['last'] = $line->position;
            } else {
                $groups[] = ['lines' => [$line], 'last' => $line->position];
            }
        }

        return array_map(static fn(array $group): array => [
            'position' => array_sum(array_map(static fn(RuledLine $line): float => $line->position, $group['lines'])) / count($group['lines']),
            'stretches' => self::joinStretches($group['lines']),
        ], $groups);
    }

    /**
     * @param non-empty-list<RuledLine> $lines
     *
     * @return non-empty-list<array{float, float}> from the start to the end, without overlaps
     */
    private static function joinStretches(array $lines): array
    {
        usort($lines, static fn(RuledLine $a, RuledLine $b): int => $a->start <=> $b->start);

        $stretches = [[$lines[0]->start, $lines[0]->end]];

        foreach ($lines as $line) {
            $last = count($stretches) - 1;

            if ($line->start <= $stretches[$last][1] + self::SAME_STRETCH_GAP_IN_PIXELS) {
                $stretches[$last][1] = max($stretches[$last][1], $line->end);
            } else {
                $stretches[] = [$line->start, $line->end];
            }
        }

        return $stretches;
    }
}
