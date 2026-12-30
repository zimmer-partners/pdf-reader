<?php

declare(strict_types=1);

namespace PdfReader\Structure;

use PdfReader\Completeness\RemovalReason;
use PdfReader\Completeness\RemovedText;
use PdfReader\Document\BlockKind;
use PdfReader\Document\CellAlignment;
use PdfReader\Document\TableCell;
use PdfReader\Document\TableRow;
use PdfReader\Layout\LayoutLine;
use PdfReader\Layout\VectorRegion;
use PdfReader\Document\TextBlock;
use PdfReader\Profile\Conventions;

/**
 * Replaces the texts inside a vector graphic (the labels of an organigram, the axes of a chart) by a hint at the graphic.
 *
 * Per region of a page: when the tables of the page cover at least 60 % of it, the region is the decoration of a table
 * (rules, shadings) and stays without effect, and so is a region that holds a table of values (at least 2 columns of
 * amounts, one of them with 3 values), whose other rows may be read as no table. Otherwise the lines that lie at least 70 % inside it and the tables that
 * lie at least 80 % inside it (captions that lined up like a table) leave the flow, and a GraphicHint block takes the
 * place of the first of them. A region with running text or with rows of values, or one of nothing but background shapes
 * that its text stands on (GraphicRegionFilter), is refused as a graphic, a region inside an accepted one (or an empty
 * one that overlaps it) is part of it and gets no hint of its own. Hints that end up next to each other on the same page
 * become one hint with their count. Footnotes at the end of the flow are no place for a hint.
 *
 * Whether a region is refused for its text is judged once, by the first stage that asks GraphicRegionFilter: in the
 * standard profile that is HeadingDetector, and this stage takes the answer from the draft although the lines may have
 * become tables since. In a profile without HeadingDetector it judges the regions itself. The checks on the tables (the
 * decoration of a table, a table of values) are its own and see the tables as they are now.
 *
 * A region without any text gets no hint here: a hint in the line flow would split a paragraph that goes on over a page
 * break or beside the graphic. The stage hands these regions on in StructureDraft::$graphicsWithoutText, and
 * FigureHintInserter puts their hint after ParagraphBuilder. The page height of a region needs no check against the
 * lines: PdfLayout::withVectorRegions keeps only regions that share the scale of the text.
 *
 * A graphic that a picture touches (a map with a drawn legend, a photograph with drawn arrows) has no graphic hint in the
 * document, with or without text, as long as FigureHintInserter runs after this stage: it is one figure with the picture,
 * and a graphic hint stands only for what is drawn throughout. FigureFilter says which graphics these are, and the stage hands them on in StructureDraft::$graphicsInFigures,
 * so that FigureHintInserter counts them in the figure hint of their page. Their labels leave the flow like those of any
 * graphic, and the hint in their place is a placeholder that FigureHintInserter takes out (FlowItem::$isPartOfAFigure):
 * without it the lines before and after the graphic would be read as neighbours.
 *
 * A raster-only region (a plan that is an image, SvgDrawingReader) only takes its labels out of the flow (GraphicRegionFilter
 * decides which lines are labels) and gets no hint: the figure filter counts the image already.
 *
 * Every region it takes as a graphic, with or without text, raster or not, is handed on in StructureDraft::$acceptedGraphics:
 * RotatedLabelReader leaves out the rotated labels of those.
 *
 * Runs after TableDetector (tables carry their box) and before ListDetector and ParagraphBuilder, which never see the
 * removed lines.
 */
final class VectorFigureStage implements OrderedStage
{
    private const MIN_TABLE_SHARE_INSIDE = 0.8;
    private const MIN_TABLE_COVER_OF_A_DECORATION = 0.6;
    private const MIN_SHARE_INSIDE_AN_ACCEPTED_REGION = 0.8;
    private const MIN_OVERLAP_OF_AN_EMPTY_REGION = 0.2;

    private readonly AmountText $amountText;

    public function __construct(
        Conventions $conventions = new Conventions(),
        private readonly FigureFilter $figureFilter = new FigureFilter(),
    ) {
        $this->amountText = new AmountText($conventions);
    }

    /**
     * The labels of a graphic must never become list items or paragraphs.
     */
    public function runsAfter(): array
    {
        return [TableDetector::class];
    }

    public function runsBefore(): array
    {
        return [ListDetector::class, ParagraphBuilder::class];
    }

    public function apply(StructureDraft $draft): StructureDraft
    {
        if ($draft->vectorRegions === []) {
            return $draft;
        }

        $draft = GraphicRegionFilter::judgeRegionsUnlessAlreadyJudged($draft, $this->amountText);
        \assert($draft->regionsJudgedAsGraphics !== null);

        $items = $draft->items;
        $positionsByPage = PositionsByPage::of($items);
        $bodyFontSize = GraphicRegionFilter::bodyFontSize($draft->itemsBeforeTheDrawnTables());
        /** @var array<int, true> $removed positions of the items that leave the flow */
        $removed = [];
        /** @var list<VectorRegion> $graphics the regions that are a graphic of their own (hintsOf() says which hint each gets) */
        $graphics = [];
        /** @var list<?int> $firstLabelPositions position of the first item inside each of them, null for one without text */
        $firstLabelPositions = [];

        /** @var array<int, list<VectorRegion>> $acceptedByPage page index => the same regions */
        $acceptedByPage = [];
        /** @var list<VectorRegion> $acceptedGraphics every region that is a graphic, the parts of another one too */
        $acceptedGraphics = [];

        foreach ($this->largestFirst($draft->regionsJudgedAsGraphics) as $region) {
            $positionsOnPage = $positionsByPage->onPage($region->pageIndex);

            if ($this->isDecorationOfATable($region, $items, $positionsOnPage) || $this->holdsATableOfValues($region, $items, $positionsOnPage, $bodyFontSize)) {
                continue;
            }

            $acceptedGraphics[] = $region;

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

            $graphics[] = $region;
            $firstLabelPositions[] = $inside[0] ?? null;
        }

        [$graphicsInFigures, $hintsBefore, $withoutText] = $this->hintsOf($draft, $graphics, $firstLabelPositions);
        $draft = $draft->withAcceptedGraphics($acceptedGraphics)->withGraphicsInFigures($graphicsInFigures);

        if ($hintsBefore === [] && $removed === []) {
            return $withoutText === [] ? $draft : $draft->withGraphicsWithoutText($withoutText);
        }

        $kept = [];
        foreach ($items as $position => $item) {
            if (isset($hintsBefore[$position])) {
                $kept[] = $hintsBefore[$position];
            }
            if (!isset($removed[$position])) {
                $kept[] = $item;
            }
        }

        return $draft->withItems(GraphicHintJoiner::join($kept))->withGraphicsWithoutText($withoutText)->withAddedRemovedTexts($this->listRemovedTexts($items, $removed));
    }

    /**
     * Asks once which of the graphics are part of a figure. A graphic with text gets a hint before its first label, only a
     * placeholder when it is part of a figure. One without text waits for its hint, or gets nothing at all when it is part of
     * a figure.
     *
     * @param list<VectorRegion> $graphics
     * @param list<?int>         $firstLabelPositions position of the first item inside each of them, null for one without text
     *
     * @return array{list<VectorRegion>, array<int, FlowItem>, list<VectorRegion>} the graphics in figures, the hints by the
     *         position of the item they come before, and the graphics that wait for their hint
     */
    private function hintsOf(StructureDraft $draft, array $graphics, array $firstLabelPositions): array
    {
        $graphicsInFigures = $this->figureFilter->graphicsInFigures($draft, $graphics);
        $hintsBefore = [];
        $withoutText = [];

        foreach ($graphics as $key => $graphic) {
            $isPartOfAFigure = in_array($graphic, $graphicsInFigures, true);

            if ($firstLabelPositions[$key] !== null) {
                $hint = $this->graphicHintOf($graphic);
                $hintsBefore[$firstLabelPositions[$key]] = $isPartOfAFigure ? $hint->asPartOfAFigure() : $hint;
            } elseif (!$isPartOfAFigure) {
                $withoutText[] = $graphic;
            }
        }

        return [$graphicsInFigures, $hintsBefore, $withoutText];
    }

    private function graphicHintOf(VectorRegion $graphic): FlowItem
    {
        return FlowItem::ofBlock(
            TextBlock::graphicHint($graphic->pageIndex + 1, 1),
            $graphic->pageIndex,
            $graphic->pageHeight,
            new FlowBounds($graphic->top, $graphic->left, $graphic->bottom, $graphic->right),
        );
    }

    /**
     * The texts of the items that leave the flow, in the order of the flow.
     *
     * @param list<FlowItem>   $items
     * @param array<int, true> $removed positions of the items that leave the flow
     *
     * @return list<RemovedText>
     */
    private function listRemovedTexts(array $items, array $removed): array
    {
        $removedTexts = [];

        foreach ($items as $position => $item) {
            $removedText = isset($removed[$position]) ? RemovedFlowItem::of($item, RemovalReason::TextOfAGraphic) : null;

            if ($removedText !== null) {
                $removedTexts[] = $removedText;
            }
        }

        return $removedTexts;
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

    /**
     * The rows of a table of amounts are data and never leave the text for a hint. The cells show more tables than the
     * lines that GraphicRegionFilter judges: there the amounts must end the line and stand in two columns of 3 lines each,
     * here one long column beside a short one is enough. In a profile whose first asking stage runs after the tables were
     * made, the filter does not see the rows that they have taken at all.
     *
     * @param list<FlowItem> $items
     * @param list<int>      $positionsOnPage
     */
    private function holdsATableOfValues(VectorRegion $region, array $items, array $positionsOnPage, float $bodyFontSize): bool
    {
        return !$region->rasterOnly && array_any($positionsOnPage, function (int $position) use ($region, $items, $bodyFontSize): bool {
            $block = $items[$position]->block;

            return $block?->kind === BlockKind::Table
                && $this->liesInside($items[$position], $region, $bodyFontSize)
                && $this->holdsColumnsOfValues($block->rows);
        });
    }

    /**
     * Enough columns of amounts, one of them long: the columns beside a long one may be filled in few rows. As in
     * GraphicRegionFilter, only rows with words count: the axis and the bar labels of a chart line up like a table.
     *
     * @param list<TableRow> $rows
     */
    private function holdsColumnsOfValues(array $rows): bool
    {
        $amountsByColumn = [];

        foreach ($rows as $row) {
            if (!array_any($row->cells, static fn(TableCell $cell): bool => preg_match(GraphicRegionFilter::WORD_PATTERN, $cell->text) === 1)) {
                continue;
            }

            foreach ($row->cells as $column => $cell) {
                if ($cell->alignment === CellAlignment::Right && $this->amountText->isAmount($cell->text)) {
                    $amountsByColumn[$column] = ($amountsByColumn[$column] ?? 0) + 1;
                }
            }
        }

        return count($amountsByColumn) >= GraphicRegionFilter::MIN_COLUMNS_OF_VALUES_OF_A_TABLE
            && max($amountsByColumn) >= GraphicRegionFilter::MIN_ROWS_OF_VALUES_PER_COLUMN;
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
