<?php

declare(strict_types=1);

namespace PdfReader\Structure;

use PdfReader\Layout\VectorRegion;

/**
 * Finds the rotated labels of a draft and says of each whether it is read or why it stays out: what labels a graphic stays
 * out as the upright labels of the graphic do, and so do the values on bars and the turned heads of a table.
 *
 * The bounds are measured on 247 documents (spec of step 9Bc, "Measured", section 3) and were measured again with the
 * graphics that VectorFigureStage takes (task 9Bc.theta).
 *
 * @internal Helper of RotatedLabelReader, not part of the public API.
 */
final readonly class RotatedLabelJudge
{
    /** Decided, not measured: rule 1 of the spec ("at least half of its box inside a graphic"). */
    private const float MIN_SHARE_OF_A_LABEL_INSIDE_A_GRAPHIC = 0.5;

    /** No label that is to be read has more than two lines (the form hint of w9 p1, the two heads of de-kindergeld-form p1). */
    private const int MIN_LINES_OF_A_STACK = 3;

    /**
     * The turned heads of one table stand up to 6 letter heights apart, 3.5 from the nearest one; photo credits that start at
     * one height stand 29.6 or more apart (newsletter-nhcf p6).
     */
    private const float MAX_DISTANCE_IN_A_ROW_IN_LETTER_HEIGHTS = 12.0;

    /**
     * Axis titles and source lines stand 0.9 to 3.1 letter heights beside the graphic of their chart; the nearest source line
     * of a chart that is found only in part stands 7.9 away.
     */
    private const float MAX_DISTANCE_BESIDE_A_GRAPHIC_IN_LETTER_HEIGHTS = 5.0;

    /**
     * The share of the items of a page whose outer edge is left aside on each side: a running header or a page number that
     * stands further out than the text does not move the margin (5th and 95th percentile of the edges). The verdicts are the
     * same from 2.5 to 16.6 %: below, one line further left moves the margin of 25.0711.01 pp. 17 and 19 beyond the section
     * label "Kantonal"; above, two source lines at the charts of bl-afp p28 count as in the margin.
     */
    private const float SHARE_OF_OUTERMOST_EDGES_LEFT_ASIDE = 0.05;

    private const string LETTER_PATTERN = '/\p{L}/u';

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
        $positionsByPage = PositionsByPage::of($draft->items);
        $wordsByPageIndex = $draft->rotatedWords;
        ksort($wordsByPageIndex);
        $judged = [];

        foreach ($wordsByPageIndex as $pageIndex => $words) {
            $labels = $this->finder->findOnPage($pageIndex, $words);
            $graphics = array_values(array_filter($draft->acceptedGraphics, static fn(VectorRegion $graphic): bool => $graphic->pageIndex === $pageIndex));
            $textEdges = self::measureTextEdges($draft->items, $positionsByPage->onPage($pageIndex));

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
            preg_match(self::LETTER_PATTERN, $label->text) !== 1 => RotatedLabelVerdict::WithoutALetter,
            count($label->textsOfLines) >= self::MIN_LINES_OF_A_STACK,
            array_any($labelsOfThePage, static fn(RotatedLabel $other): bool => $other !== $label && self::standInARow($label, $other)) => RotatedLabelVerdict::InARowOfLabels,
            !self::isInTheMargin($label, $textEdges)
                && self::standsBesideAVectorGraphic($label, $graphicsOfThePage) => RotatedLabelVerdict::BesideAGraphic,
            default => RotatedLabelVerdict::Read,
        };
    }

    private static function liesInside(RotatedLabel $label, VectorRegion $graphic): bool
    {
        return $graphic->shareInside($label->top, $label->left, $label->bottom, $label->right) >= self::MIN_SHARE_OF_A_LABEL_INSIDE_A_GRAPHIC;
    }

    private static function standInARow(RotatedLabel $label, RotatedLabel $other): bool
    {
        return $label->startsOrEndsAtTheHeightOf($other)
            && $label->sidewaysGapTo($other->left, $other->right) <= self::MAX_DISTANCE_IN_A_ROW_IN_LETTER_HEIGHTS * min($label->letterHeight, $other->letterHeight);
    }

    /**
     * A raster image is a photo or a plan: the label beside it is its credit, which is read, also when a vector graphic
     * stands near but further away (newsletter-nhcf p3: the credit touches its photo, a tinted column stands 2.5 letter
     * heights away).
     *
     * @param list<VectorRegion> $graphicsOfThePage
     */
    private static function standsBesideAVectorGraphic(RotatedLabel $label, array $graphicsOfThePage): bool
    {
        $distanceToAVectorGraphic = INF;
        $distanceToARasterImage = INF;

        foreach ($graphicsOfThePage as $graphic) {
            $distance = self::measureDistance($label, $graphic);

            if ($graphic->rasterOnly) {
                $distanceToARasterImage = min($distanceToARasterImage, $distance);
            } else {
                $distanceToAVectorGraphic = min($distanceToAVectorGraphic, $distance);
            }
        }

        return $distanceToAVectorGraphic <= self::MAX_DISTANCE_BESIDE_A_GRAPHIC_IN_LETTER_HEIGHTS * $label->letterHeight
            && $distanceToAVectorGraphic <= $distanceToARasterImage;
    }

    /**
     * From box to box, across the page and along it.
     */
    private static function measureDistance(RotatedLabel $label, VectorRegion $graphic): float
    {
        $gapAlongThePage = max(0.0, $graphic->top - $label->bottom, $label->top - $graphic->bottom);

        return hypot($label->sidewaysGapTo($graphic->left, $graphic->right), $gapAlongThePage);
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
     * @param list<int>      $positionsOnPage
     *
     * @return array{left: float, right: float}|null null for a page without an item that has a box
     */
    private static function measureTextEdges(array $items, array $positionsOnPage): ?array
    {
        $leftEdges = [];
        $rightEdges = [];

        foreach ($positionsOnPage as $position) {
            $bounds = $items[$position]->bounds();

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
