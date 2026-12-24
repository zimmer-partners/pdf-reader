<?php

declare(strict_types=1);

namespace PdfReader\Structure;

use PdfReader\Layout\VectorRegion;

/**
 * Finds the rotated labels of a draft and says of each whether it is read or why it stays out: what labels a graphic stays
 * out as the upright labels of the graphic do, and so do the values on bars and the turned heads of a table.
 *
 * The bounds are measured on 247 documents (spec of step 9Bc, "Measured", section 3), with all regions of the drawings and
 * not only those that VectorFigureStage takes as graphics.
 *
 * @internal Helper of RotatedLabelReader, not part of the public API.
 */
final readonly class RotatedLabelJudge
{
    /** Decided, not measured: rule 1 of the spec ("at least half of its box inside a graphic"). */
    private const MIN_SHARE_OF_A_LABEL_INSIDE_A_GRAPHIC = 0.5;

    /** No label that is to be read has more than two lines (the form hint of w9 p1, the two heads of de-kindergeld-form p1). */
    private const MIN_LINES_OF_A_STACK = 3;

    /** The turned heads of one table stand up to 6 letter heights apart, photo credits that start at one height 32 or more. */
    private const MAX_DISTANCE_IN_A_ROW_IN_LETTER_HEIGHTS = 12.0;

    /**
     * Axis titles and source lines stand 1.6 to 3.5 letter heights beside the region of their chart; the nearest source line
     * of a chart that is found only in part stands 7.9 away.
     */
    private const MAX_DISTANCE_BESIDE_A_GRAPHIC_IN_LETTER_HEIGHTS = 5.0;

    /**
     * The share of the items of a page whose outer edge is left aside on each side: a running header or a page number that
     * stands further out than the text does not move the margin (5th and 95th percentile of the edges). Set by the plan of
     * step 9Bc, not measured yet: its task 9Bc.theta does.
     */
    private const SHARE_OF_OUTERMOST_EDGES_LEFT_ASIDE = 0.05;

    private RotatedLabelFinder $finder;

    public function __construct(LineJoiner $lineJoiner)
    {
        $this->finder = new RotatedLabelFinder($lineJoiner);
    }

    /**
     * @return list<array{RotatedLabel, RotatedLabelVerdict}> page by page, on a page in the order of RotatedLabelFinder
     */
    public function judge(StructureDraft $draft): array
    {
        $wordsByPageIndex = $draft->rotatedWords;
        ksort($wordsByPageIndex);
        $judged = [];

        foreach ($wordsByPageIndex as $pageIndex => $words) {
            $labels = $this->finder->findOnPage($pageIndex, $words);
            $graphics = array_values(array_filter($draft->acceptedGraphics, static fn(VectorRegion $graphic): bool => $graphic->pageIndex === $pageIndex));
            $textEdges = self::measureTextEdges($draft->items, $pageIndex);

            foreach ($labels as $label) {
                $judged[] = [$label, self::findVerdict($label, $labels, $graphics, $textEdges)];
            }
        }

        return $judged;
    }

    /**
     * @param list<RotatedLabel>                    $labelsOfThePage
     * @param list<VectorRegion>                    $graphicsOfThePage
     * @param array{left: float, right: float}|null $textEdges
     */
    private static function findVerdict(RotatedLabel $label, array $labelsOfThePage, array $graphicsOfThePage, ?array $textEdges): RotatedLabelVerdict
    {
        return match (true) {
            array_any($graphicsOfThePage, static fn(VectorRegion $graphic): bool => self::liesInside($label, $graphic)) => RotatedLabelVerdict::InsideAGraphic,
            preg_match('/\p{L}/u', $label->text) !== 1 => RotatedLabelVerdict::WithoutALetter,
            count($label->textsOfLines) >= self::MIN_LINES_OF_A_STACK,
            array_any($labelsOfThePage, static fn(RotatedLabel $other): bool => $other !== $label && self::standInARow($label, $other)) => RotatedLabelVerdict::InARowOfLabels,
            !self::isInTheMargin($label, $textEdges)
                && array_any($graphicsOfThePage, static fn(VectorRegion $graphic): bool => self::standsBeside($label, $graphic)) => RotatedLabelVerdict::BesideAGraphic,
            default => RotatedLabelVerdict::Read,
        };
    }

    private static function liesInside(RotatedLabel $label, VectorRegion $graphic): bool
    {
        return $graphic->shareInside($label->top, $label->left, $label->bottom, $label->right) >= self::MIN_SHARE_OF_A_LABEL_INSIDE_A_GRAPHIC;
    }

    private static function standInARow(RotatedLabel $label, RotatedLabel $other): bool
    {
        $distance = self::gapBetween($label->left, $label->right, $other->left, $other->right);

        return $label->startsOrEndsAtTheHeightOf($other)
            && $distance <= self::MAX_DISTANCE_IN_A_ROW_IN_LETTER_HEIGHTS * min($label->letterHeight, $other->letterHeight);
    }

    /**
     * A raster image is a photo or a plan: the label beside it is its credit, which is read.
     */
    private static function standsBeside(RotatedLabel $label, VectorRegion $graphic): bool
    {
        $distance = hypot(
            self::gapBetween($label->left, $label->right, $graphic->left, $graphic->right),
            self::gapBetween($label->top, $label->bottom, $graphic->top, $graphic->bottom),
        );

        return !$graphic->rasterOnly && $distance <= self::MAX_DISTANCE_BESIDE_A_GRAPHIC_IN_LETTER_HEIGHTS * $label->letterHeight;
    }

    /**
     * @return float 0 when the two stretches touch or overlap
     */
    private static function gapBetween(float $firstStart, float $firstEnd, float $secondStart, float $secondEnd): float
    {
        return max(0.0, max($firstStart, $secondStart) - min($firstEnd, $secondEnd));
    }

    /**
     * @param array{left: float, right: float}|null $textEdges
     */
    private static function isInTheMargin(RotatedLabel $label, ?array $textEdges): bool
    {
        return $textEdges !== null && ($label->right <= $textEdges['left'] || $label->left >= $textEdges['right']);
    }

    /**
     * @param list<FlowItem> $items
     *
     * @return array{left: float, right: float}|null null for a page without an item that has a box
     */
    private static function measureTextEdges(array $items, int $pageIndex): ?array
    {
        $leftEdges = [];
        $rightEdges = [];

        foreach ($items as $item) {
            $bounds = $item->pageIndex === $pageIndex ? $item->bounds() : null;

            if ($bounds !== null) {
                $leftEdges[] = $bounds->left;
                $rightEdges[] = $bounds->right;
            }
        }

        if ($leftEdges === []) {
            return null;
        }

        sort($leftEdges);
        rsort($rightEdges);
        $outermostKept = (int) floor(self::SHARE_OF_OUTERMOST_EDGES_LEFT_ASIDE * (count($leftEdges) - 1));

        return ['left' => $leftEdges[$outermostKept], 'right' => $rightEdges[$outermostKept]];
    }
}
