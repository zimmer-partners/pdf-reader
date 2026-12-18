<?php

declare(strict_types=1);

namespace PdfReader\Structure;

/**
 * The edge of the body text of a page beside which glosses stand, with the left edge of the column the glosses of the page are
 * set in. The runs of a gloss column are glosses however far they stand from the body text (the labels of a left margin
 * are short, set flush left at the page edge, and the body text is far to their right); other runs far from the text are
 * the labels of a chart.
 *
 * @internal Helper of the structure stages, not part of the public API.
 */
final readonly class MarginEdge
{
    private const COLUMN_TOLERANCE_PIXELS = 4.0;

    /**
     * @param ?float $glossColumn the left edge that most short runs left of the body text share; null on the right side and
     *                            where fewer than two runs share one
     */
    public function __construct(public MarginSide $side, public float $position, public ?float $glossColumn = null) {}

    public function withGlossColumn(?float $glossColumn): self
    {
        return new self($this->side, $this->position, $glossColumn);
    }

    public function isInTheGlossColumn(float $left): bool
    {
        return $this->glossColumn !== null && abs($left - $this->glossColumn) <= self::COLUMN_TOLERANCE_PIXELS;
    }

    /**
     * The left edge that most of the given left edges share, within the tolerance; the leftmost of equally common edges.
     *
     * @param list<float> $lefts
     *
     * @return ?float null where no two of them share an edge
     */
    public static function findSharedLeftEdge(array $lefts): ?float
    {
        sort($lefts);
        $best = null;
        $bestCount = 1;

        foreach ($lefts as $left) {
            $count = count(array_filter($lefts, static fn(float $other): bool => abs($other - $left) <= self::COLUMN_TOLERANCE_PIXELS));

            if ($count > $bestCount) {
                $best = $left;
                $bestCount = $count;
            }
        }

        return $best;
    }
}
