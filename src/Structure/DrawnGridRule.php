<?php

declare(strict_types=1);

namespace PdfReader\Structure;

use PdfReader\Document\BlockKind;
use PdfReader\Layout\DrawnGrid;
use PdfReader\Layout\DrawnGridCell;
use PdfReader\Layout\GridGeometry;
use PdfReader\Layout\LayoutLine;
use PdfReader\Layout\Region;
use PdfReader\Layout\VectorRegion;

/**
 * The rule which drawn grids become a table of DrawnGridTableDetector: two enclosed cells side by side that share a border
 * both hold text, no standing bar of a chart lies on a line across the grid, no picture or chart stands in it, the page is
 * no double page, none of its text is the text of a graphic, and no stage before has made a table over one of its cells.
 *
 * No condition measures a cell or asks what a text says. The bars of a project plan lie on the lines down between its
 * quarters, inside the rows of their projects; they do not part it from a table.
 *
 * The cells of the open rim (DrawnGridCell::$isEnclosed) belong to a table but do not make one: with them, boxes joined by
 * the lines of a diagram would hold text side by side.
 *
 * The rule collects the lines and tables of a draft once, for all grids that are asked with the same draft.
 *
 * @internal Helper of the structure stages, not part of the public API.
 */
final class DrawnGridRule
{
    private ?StructureDraft $measuredDraft = null;

    /** @var array<int, non-empty-list<LayoutLine>> of the measured draft, by page index */
    private array $linesByPage = [];

    /** @var array<int, non-empty-list<FlowBounds>> the boxes of the tables of the measured draft, by page index */
    private array $tableBoxesByPage = [];

    private float $bodyFontSize = 0.0;

    /**
     * What keeps the grid from being a table whatever the table stages find: the stages before them leave the lines of the
     * other grids alone (DrawnGridLines).
     *
     * @param DrawnGrid      $grid  in the positions of the lines (UprightDrawnGrids)
     * @param StructureDraft $draft with the regions that are judged as graphics
     */
    public function refusalBeforeTheTables(DrawnGrid $grid, StructureDraft $draft): ?DrawnGridRefusal
    {
        $this->measureUnlessAlreadyMeasured($draft);
        $regions = array_filter($draft->vectorRegions, static fn(VectorRegion $region): bool => $region->pageIndex === $grid->pageIndex);

        return match (true) {
            !$this->hasTextSideBySide($grid) => DrawnGridRefusal::NoTextSideBySide,
            $grid->hasAFillOnALineAcross => DrawnGridRefusal::FillOnALine,
            GridGeometry::holdsAGraphic(array_values($regions), $grid->columnEdges, $grid->top(), $grid->bottom()) => DrawnGridRefusal::HoldsAGraphic,
            $this->isDoublePage($draft, $grid->pageIndex) => DrawnGridRefusal::Spread,
            $this->holdsTextOfAGraphic($grid, $draft) => DrawnGridRefusal::TextOfAGraphic,
            default => null,
        };
    }

    /**
     * @param DrawnGrid      $grid  in the positions of the lines (UprightDrawnGrids)
     * @param StructureDraft $draft with the regions that are judged as graphics and the tables of the other stages
     */
    public function refusal(DrawnGrid $grid, StructureDraft $draft): ?DrawnGridRefusal
    {
        $this->measureUnlessAlreadyMeasured($draft);

        // Asked first: such a table has taken lines of the grid, so the other answers would be about what is left.
        return $this->isTouchedByATable($grid) ? DrawnGridRefusal::TouchedByATable : $this->refusalBeforeTheTables($grid, $draft);
    }

    private function measureUnlessAlreadyMeasured(StructureDraft $draft): void
    {
        if ($this->measuredDraft === $draft) {
            return;
        }

        $this->measuredDraft = $draft;
        $this->linesByPage = [];
        $this->tableBoxesByPage = [];
        $this->bodyFontSize = GraphicRegionFilter::bodyFontSize($draft->items);

        foreach ($draft->items as $item) {
            if ($item->line !== null) {
                $this->linesByPage[$item->pageIndex][] = $item->line;
            }

            $bounds = $item->block?->kind === BlockKind::Table ? $item->bounds() : null;

            if ($bounds !== null) {
                $this->tableBoxesByPage[$item->pageIndex][] = $bounds;
            }
        }
    }

    private function hasTextSideBySide(DrawnGrid $grid): bool
    {
        $text = new DrawnGridText($grid);
        $cellsWithText = [];

        foreach ($this->linesByPage[$grid->pageIndex] ?? [] as $line) {
            $cellsWithText += $text->partByCell($line)['cells'];
        }

        $isEnclosedWithText = static fn(int $position): bool => isset($cellsWithText[$position]) && $grid->cells[$position]->isEnclosed;

        return array_any(
            array_filter(array_keys($cellsWithText), $isEnclosedWithText),
            static fn(int $position): bool => array_any($text->findCellsRightOf($grid->cells[$position]), $isEnclosedWithText),
        );
    }

    private function isDoublePage(StructureDraft $draft, int $pageIndex): bool
    {
        return array_any($draft->columnRegions[$pageIndex] ?? [], static fn(Region $region): bool => $region->half !== null);
    }

    private function holdsTextOfAGraphic(DrawnGrid $grid, StructureDraft $draft): bool
    {
        \assert($draft->regionsJudgedAsGraphics !== null);
        $graphics = array_filter($draft->regionsJudgedAsGraphics, static fn(VectorRegion $region): bool => $region->pageIndex === $grid->pageIndex);

        if ($graphics === []) {
            return false;
        }

        $text = new DrawnGridText($grid);

        return array_any(
            $this->linesByPage[$grid->pageIndex] ?? [],
            fn(LayoutLine $line): bool => $text->partByCell($line)['cells'] !== []
                && array_any($graphics, fn(VectorRegion $graphic): bool => GraphicRegionFilter::holdsLine($graphic, $line, $this->bodyFontSize)),
        );
    }

    private function isTouchedByATable(DrawnGrid $grid): bool
    {
        return array_any($this->tableBoxesByPage[$grid->pageIndex] ?? [], static fn(FlowBounds $box): bool => self::overlapsACell($grid, $box));
    }

    /**
     * Whether the box lies over a part of a cell; one that only touches the side of a cell does not.
     */
    private static function overlapsACell(DrawnGrid $grid, FlowBounds $bounds): bool
    {
        return array_any($grid->cells, static function (DrawnGridCell $cell) use ($grid, $bounds): bool {
            $box = $grid->boxOf($cell);

            return $bounds->left < $box['right'] && $bounds->right > $box['left'] && $bounds->top < $box['bottom'] && $bounds->bottom > $box['top'];
        });
    }
}
