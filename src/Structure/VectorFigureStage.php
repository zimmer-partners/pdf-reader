<?php

declare(strict_types=1);

namespace PdfReader\Structure;

use PdfReader\Document\BlockKind;
use PdfReader\Layout\LayoutLine;
use PdfReader\Layout\VectorRegion;
use PdfReader\Document\TextBlock;
use PdfReader\Profile\Conventions;

/**
 * Replaces the texts inside a vector graphic (the labels of an organigram, the axes of a chart) by a hint at the graphic.
 *
 * Per region of a page: when the tables of the page cover at least 60 % of it, the region is the decoration of a table
 * (rules, shadings) and stays without effect. Otherwise the lines that lie at least 70 % inside it and the tables that
 * lie at least 80 % inside it (captions that lined up like a table) leave the flow, and a GraphicHint block takes the
 * place of the first of them. A region with running text or with rows of values (GraphicRegionFilter) is refused as a graphic, a region inside
 * an accepted one (or an empty one that overlaps it) is part of it and gets no hint of its own. Hints that end up next
 * to each other on the same page become one hint with their count. Footnotes at the end of the flow are no place for a
 * hint.
 *
 * A region without any text gets no hint here: a hint in the line flow would split a paragraph that goes on over a page
 * break or beside the graphic. The stage hands these regions on in StructureDraft::$graphicsWithoutText, and
 * FigureHintInserter puts their hint after ParagraphBuilder. The page height of a region needs no check against the
 * lines: PdfLayout::withVectorRegions keeps only regions that share the scale of the text.
 *
 * A raster-only region (a plan that is an image, SvgDrawingReader) only takes its labels out of the flow (GraphicRegionFilter
 * decides which lines are labels) and gets no hint: the figure filter counts the image already.
 *
 * Runs after TableDetector (tables carry their box) and before ListDetector and ParagraphBuilder, which never see the
 * removed lines.
 */
final class VectorFigureStage implements StructureStage
{
    private const MIN_TABLE_SHARE_INSIDE = 0.8;
    private const MIN_TABLE_COVER_OF_A_DECORATION = 0.6;
    private const MIN_SHARE_INSIDE_AN_ACCEPTED_REGION = 0.8;
    private const MIN_OVERLAP_OF_AN_EMPTY_REGION = 0.2;

    private readonly AmountText $amountText;

    public function __construct(Conventions $conventions = new Conventions())
    {
        $this->amountText = new AmountText($conventions);
    }

    public function apply(StructureDraft $draft): StructureDraft
    {
        if ($draft->vectorRegions === []) {
            return $draft;
        }

        $items = $draft->items;
        $bodyFontSize = GraphicRegionFilter::bodyFontSize($items);
        /** @var array<int, true> $removed positions of the items that leave the flow */
        $removed = [];
        /** @var array<int, list<FlowItem>> $hintsBefore position => hints that come before the item there */
        $hintsBefore = [];
        /** @var list<VectorRegion> $withoutText */
        $withoutText = [];

        /** @var array<int, list<VectorRegion>> $acceptedByPage page index => the regions that got a hint */
        $acceptedByPage = [];

        foreach ($this->largestFirst(GraphicRegionFilter::withoutRegionsOfText($draft, $this->amountText)) as $region) {
            $positionsOnPage = $this->positionsOnPage($items, $region->pageIndex);

            if ($this->isDecorationOfATable($region, $items, $positionsOnPage)) {
                continue;
            }

            $inside = array_values(array_filter(
                $positionsOnPage,
                fn(int $position): bool => !isset($removed[$position]) && $this->liesInside($items[$position], $region, $bodyFontSize),
            ));

            if ($region->rasterOnly) {
                // The labels of a raster image leave the text; the image has the hint of the figure filter already.
                foreach ($inside as $position) {
                    $removed[$position] = true;
                }

                continue;
            }

            if ($this->isPartOfAcceptedRegion($region, $acceptedByPage[$region->pageIndex] ?? [], $inside === [])) {
                continue;
            }

            $acceptedByPage[$region->pageIndex][] = $region;

            foreach ($inside as $position) {
                $removed[$position] = true;
            }

            if ($inside === []) {
                $withoutText[] = $region;
                continue;
            }

            $hintsBefore[$inside[0]][] = FlowItem::ofBlock(
                TextBlock::graphicHint($region->pageIndex + 1, 1),
                $region->pageIndex,
                $region->pageHeight,
                new FlowBounds($region->top, $region->left, $region->bottom, $region->right),
            );
        }

        if ($hintsBefore === [] && $removed === []) {
            return $withoutText === [] ? $draft : $draft->withGraphicsWithoutText($withoutText);
        }

        $kept = [];
        foreach ($items as $position => $item) {
            array_push($kept, ...$hintsBefore[$position] ?? []);
            if (!isset($removed[$position])) {
                $kept[] = $item;
            }
        }

        return $draft->withItems(GraphicHintJoiner::join($kept))->withGraphicsWithoutText($withoutText);
    }

    /**
     * Larger regions first, so that a region inside another one meets the larger one as an accepted region.
     *
     * @param list<VectorRegion> $regions
     *
     * @return list<VectorRegion>
     */
    private function largestFirst(array $regions): array
    {
        usort($regions, static fn(VectorRegion $first, VectorRegion $second): int => $second->area() <=> $first->area());

        return $regions;
    }

    /**
     * Whether the region is one graphic with a region that got its hint already: it lies at least 80 % inside it, or it
     * has no text of its own and overlaps it by at least 20 % of its area.
     *
     * @param list<VectorRegion> $acceptedRegionsOfThePage
     */
    private function isPartOfAcceptedRegion(VectorRegion $region, array $acceptedRegionsOfThePage, bool $withoutText): bool
    {
        foreach ($acceptedRegionsOfThePage as $accepted) {
            $share = $accepted->shareInside($region->top, $region->left, $region->bottom, $region->right);

            if ($share >= self::MIN_SHARE_INSIDE_AN_ACCEPTED_REGION || ($withoutText && $share >= self::MIN_OVERLAP_OF_AN_EMPTY_REGION)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param list<FlowItem> $items
     *
     * @return list<int> positions of the items of the page, footnotes left out
     */
    private function positionsOnPage(array $items, int $pageIndex): array
    {
        $positions = [];

        foreach ($items as $position => $item) {
            if ($item->pageIndex === $pageIndex && $item->block?->kind !== BlockKind::Footnote) {
                $positions[] = $position;
            }
        }

        return $positions;
    }

    /**
     * @param list<FlowItem> $items
     * @param list<int>      $positionsOnPage
     */
    private function isDecorationOfATable(VectorRegion $region, array $items, array $positionsOnPage): bool
    {
        $coveredArea = 0.0;

        foreach ($positionsOnPage as $position) {
            $bounds = $items[$position]->bounds();

            if ($items[$position]->block?->kind === BlockKind::Table && $bounds !== null) {
                $coveredArea += $region->overlapWith($bounds->top, $bounds->left, $bounds->bottom, $bounds->right);
            }
        }

        return $region->area() > 0.0 && $coveredArea >= self::MIN_TABLE_COVER_OF_A_DECORATION * $region->area();
    }

    private function liesInside(FlowItem $item, VectorRegion $region, float $bodyFontSize): bool
    {
        if ($item->line !== null) {
            return GraphicRegionFilter::holdsLine($region, $item->line, $bodyFontSize);
        }

        $bounds = $item->bounds();

        return !$region->rasterOnly && $item->block?->kind === BlockKind::Table && $bounds !== null
            && $region->shareInside($bounds->top, $bounds->left, $bounds->bottom, $bounds->right) >= self::MIN_TABLE_SHARE_INSIDE;
    }
}
