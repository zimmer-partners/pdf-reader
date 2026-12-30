<?php

declare(strict_types=1);

namespace PdfReader\Structure;

use PdfReader\Document\BlockKind;
use PdfReader\Layout\DrawnGrid;
use PdfReader\Layout\DrawnGridCell;
use PdfReader\Layout\DrawnGridFinder;
use PdfReader\Layout\GridGeometry;
use PdfReader\Layout\LayoutLine;
use PdfReader\Layout\LayoutRun;
use PdfReader\Layout\Region;
use PdfReader\Layout\SvgDrawingReader;
use PdfReader\Layout\VectorRegion;

/**
 * The rule which drawn grids become a table of DrawnGridTableDetector: two enclosed cells side by side that share a border
 * both hold text, no standing bar of a chart lies on a line across the grid, no line down ends beside a line of text, its
 * text is not a single line of which one piece lies over several sides, no picture or chart stands in it, the page is no
 * double page, none of its text is the text of a graphic, every text over a side can be cut between two words, no text of a
 * cell has words outside the frame, no heading that is not opened stands in its cells and no stage before has taken text out of
 * them, none of its rows holds several rows of the text that cannot be parted (JoinedGridRows), no cell goes on over a page
 * break, no stage before has made a table over one of its cells, it gives more than a single row or something around that row
 * says that it is a table (SingleRowGrid), no cell holds a section of the outline (NumberedHeadings) or a line down to the end
 * of the first paragraph (BeginningOfADocument), and it does not stand in a cell of a grid that is a table itself.
 *
 * No condition measures a cell. What a text says counts for the number of a heading alone, which must not leave the outline.
 *
 * The bars of a project plan lie on the lines down between its quarters, inside the rows of their projects; they do not part
 * it from a table.
 *
 * Cells drawn apart are side by side when they are neighbours in a row. A text in the gap between them is in none of them:
 * the labels beside the squares of a legend or the fields of a form.
 *
 * The cells of the open rim (DrawnGridCell::$isEnclosed) belong to a table but do not make one: with them, boxes joined by
 * the lines of a diagram would hold text side by side.
 *
 * On the pages of the corpora the condition on the bars of a chart decides for no table alone: the one chart with text side
 * by side (26.5190.01, page 30) is also known by its text, which is the text of a graphic. It is the answer from the drawing
 * for a chart whose labels do not tell what it is.
 *
 * The rule collects the lines and tables of a draft once, for all grids that are asked with the same draft.
 *
 * @internal Helper of the structure stages, not part of the public API.
 */
final class DrawnGridRule
{
    /** A text over one side of a cell may be that of two cells written as one piece, also in a table of a single line. */
    private const int MIN_CELLS_UNDER_ONE_TEXT_OF_A_DRAWING = 3;

    private ?StructureDraft $measuredDraft = null;

    /** @var array<int, non-empty-list<LayoutLine>> of the measured draft, by page index */
    private array $linesByPage = [];

    /** @var \WeakMap<DrawnGrid, list<LayoutLine>> the lines of its page with the numbers in the cells they belong to (NumbersInTheirCells) */
    private \WeakMap $linesByGrid;

    /** @var array<int, non-empty-list<LayoutLine>> the lines of the headings that are not opened (HeadingsInDrawnGrids), by page index */
    private array $linesOfHeadingsByPage = [];

    /** @var array<int, non-empty-list<LayoutLine>> the lines that became a note in the margin or a footnote, by page index */
    private array $linesTakenOutByPage = [];

    /** @var array<int, non-empty-list<FlowBounds>> the boxes of the tables and the tables of contents of the measured draft, by page index */
    private array $tableBoxesByPage = [];

    /** @var array<int, non-empty-list<VectorRegion>> of the measured draft, by page index */
    private array $regionsByPage = [];

    /** @var array<int, non-empty-list<VectorRegion>> those that are judged as graphics */
    private array $graphicsByPage = [];

    /** @var array<int, non-empty-list<DrawnGrid>> of the measured draft in the positions of its lines, by page index */
    private array $gridsByPage = [];

    private ?DrawnGridContinuation $continuation = null;

    private ?NumberedHeadings $numberedHeadings = null;

    /** @var array<int, non-empty-list<LayoutLine>>|null those down to the end of the first paragraph, by page index; null until asked for */
    private ?array $linesOfTheBeginningByPage = null;

    private float $bodyFontSize = 0.0;

    /**
     * What keeps the grid from being a table whatever the other table stages have made of it: whether its rows are those of
     * a table (RowsOfDrawnGrids).
     *
     * @param DrawnGrid      $grid  in the positions of the lines (UprightDrawnGrids)
     * @param StructureDraft $draft with the regions that are judged as graphics
     */
    public function refusalBeforeTheTables(DrawnGrid $grid, StructureDraft $draft): ?DrawnGridRefusal
    {
        $this->measureUnlessAlreadyMeasured($draft);
        $regions = $this->regionsByPage[$grid->pageIndex] ?? [];

        return match (true) {
            !$this->hasTextSideBySide($grid) => DrawnGridRefusal::NoTextSideBySide,
            $grid->hasAFillOnALineAcross => DrawnGridRefusal::FillOnALine,
            $this->hasALineThatEndsBesideText($grid) => DrawnGridRefusal::LineEndsBesideText,
            $this->isASingleLineOverItsSides($grid) => DrawnGridRefusal::TextOverSeveralSides,
            GridGeometry::holdsAGraphic($regions, $grid->columnEdges, $grid->top(), $grid->bottom()) => DrawnGridRefusal::HoldsAGraphic,
            $this->isDoublePage($draft, $grid->pageIndex) => DrawnGridRefusal::Spread,
            $this->holdsTextOfAGraphic($grid) => DrawnGridRefusal::TextOfAGraphic,
            $this->hasATextWithAnUnclearSide($grid) => DrawnGridRefusal::UnclearSideInAText,
            $this->hasATextOverTheFrame($grid) => DrawnGridRefusal::TextOverTheFrame,
            self::holdsOneOf($this->linesOfHeadingsByPage[$grid->pageIndex] ?? [], $grid) => DrawnGridRefusal::HoldsAHeading,
            self::holdsOneOf($this->linesTakenOutByPage[$grid->pageIndex] ?? [], $grid) => DrawnGridRefusal::TextTakenOut,
            JoinedGridRows::areIn($grid, $this->linesOf($grid)) => DrawnGridRefusal::RowsJoinedInACell,
            $this->continuation?->isCutByAPageBreak($grid) === true => DrawnGridRefusal::GoesOnOverAPageBreak,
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
        if ($this->isTouchedByATable($grid)) {
            return DrawnGridRefusal::TouchedByATable;
        }

        return $this->refusalBeforeTheTables($grid, $draft) ?? match (true) {
            $this->isASingleRow($grid) => DrawnGridRefusal::SingleRow,
            $this->numberedHeadings?->haveASectionIn($grid) === true => DrawnGridRefusal::HoldsASection,
            self::holdsOneOf($this->findLinesOfTheBeginning($draft)[$grid->pageIndex] ?? [], $grid) => DrawnGridRefusal::BeginsTheDocument,
            $this->isInACellOfATable($grid, $draft) => DrawnGridRefusal::InACellOfATable,
            default => null,
        };
    }

    /**
     * The line of a heading directly below the grid is text like any other, opened or not: the answer must be the same for
     * HeadingsInDrawnGrids, which opens all of them, and for the stage of the tables.
     */
    private function isASingleRow(DrawnGrid $grid): bool
    {
        $lines = [...$this->linesOf($grid), ...$this->linesOfHeadingsByPage[$grid->pageIndex] ?? []];

        return SingleRowGrid::isNoTable($grid, $lines, $this->tableBoxesByPage[$grid->pageIndex] ?? []);
    }

    /**
     * Whether a table stage has made a table of a part of a grid that is a table by its drawing and its text.
     *
     * @param DrawnGrid      $grid  in the positions of the lines (UprightDrawnGrids)
     * @param StructureDraft $draft with the regions that are judged as graphics and the tables
     */
    public function isReadInPart(DrawnGrid $grid, StructureDraft $draft): bool
    {
        $this->measureUnlessAlreadyMeasured($draft);

        return $this->isTouchedByATable($grid) && $this->refusalBeforeTheTables($grid, $draft) === null;
    }

    private function measureUnlessAlreadyMeasured(StructureDraft $draft): void
    {
        if ($this->measuredDraft === $draft) {
            return;
        }

        $this->measuredDraft = $draft;
        $this->linesByPage = self::groupLinesByPage($draft->items);
        $this->linesByGrid = new \WeakMap();
        $this->linesOfHeadingsByPage = self::groupLinesByPage(array_merge(...array_map(static fn(FlowItem $item): array => $item->isHeading() ? $item->linesOfTheBlock : [], $draft->items)));
        $this->linesTakenOutByPage = self::groupLinesByPage([...$draft->linesOfMarginNotes, ...$draft->linesOfFootnotes]);
        $this->tableBoxesByPage = [];
        $this->regionsByPage = self::groupByPage($draft->vectorRegions);
        $this->graphicsByPage = self::groupByPage($draft->regionsJudgedAsGraphics ?? throw new \LogicException('The rule needs a draft whose regions are judged (GraphicRegionFilter::judgeRegionsUnlessAlreadyJudged()).'));
        $this->gridsByPage = self::groupByPage(UprightDrawnGrids::of($draft));
        $this->continuation = DrawnGridContinuation::in($draft, $this->gridsByPage);
        $this->numberedHeadings = NumberedHeadings::in($draft);
        $this->linesOfTheBeginningByPage = null;
        $this->bodyFontSize = GraphicRegionFilter::bodyFontSize($draft->items);

        foreach ($draft->items as $item) {
            $bounds = in_array($item->block?->kind, [BlockKind::Table, BlockKind::TableOfContents], true) ? $item->bounds() : null;

            if ($bounds !== null) {
                $this->tableBoxesByPage[$item->pageIndex][] = $bounds;
            }
        }
    }

    /**
     * @param list<FlowItem> $items
     *
     * @return array<int, non-empty-list<LayoutLine>> by page index
     */
    private static function groupLinesByPage(array $items): array
    {
        $byPage = [];

        foreach ($items as $item) {
            if ($item->line !== null) {
                $byPage[$item->pageIndex][] = $item->line;
            }
        }

        return $byPage;
    }

    /**
     * @template T of VectorRegion|DrawnGrid
     *
     * @param list<T> $drawn
     *
     * @return array<int, non-empty-list<T>> by page index
     */
    private static function groupByPage(array $drawn): array
    {
        $byPage = [];

        foreach ($drawn as $regionOrGrid) {
            $byPage[$regionOrGrid->pageIndex][] = $regionOrGrid;
        }

        return $byPage;
    }

    /**
     * The lines of the page of the grid as its table reads them.
     *
     * @return list<LayoutLine>
     */
    private function linesOf(DrawnGrid $grid): array
    {
        return $this->linesByGrid[$grid] ??= array_values(NumbersInTheirCells::place($grid, $this->linesByPage[$grid->pageIndex] ?? []));
    }

    private function hasTextSideBySide(DrawnGrid $grid): bool
    {
        $text = new DrawnGridText($grid);
        $cellsWithText = [];

        foreach ($this->linesOf($grid) as $line) {
            $middle = $line->top + $line->height / 2;
            $isInItsCell = static fn(LayoutRun $run): bool => !$grid->isInAGap(($run->left + $run->right) / 2, $middle);
            $cellsWithText += array_filter($text->partByCell($line)['cells'], static fn(array $runs): bool => array_any($runs, $isInItsCell));
        }

        $isEnclosedWithText = static fn(int $position): bool => isset($cellsWithText[$position]) && $grid->cells[$position]->isEnclosed;

        return array_any(
            array_filter(array_keys($cellsWithText), $isEnclosedWithText),
            static fn(int $position): bool => array_any($text->findCellsRightOf($grid->cells[$position]), $isEnclosedWithText),
        );
    }

    /**
     * Whether a line down ends beside a line of text, further in it than lines that nearly touch: it parts one half of the
     * text and not the other. Between two lines of text such an end leaves nothing in doubt, like that of the lines between
     * quarters under the names of the years. A line across that ends inside a column parts no text of a row.
     */
    private function hasALineThatEndsBesideText(DrawnGrid $grid): bool
    {
        if ($grid->freeEndsDown === []) {
            return false;
        }

        $text = new DrawnGridText($grid);

        return array_any(
            $this->linesOf($grid),
            static fn(LayoutLine $line): bool => array_any(
                array_intersect_key($grid->cells, $text->partByCell($line)['cells']),
                static fn(DrawnGridCell $cell): bool => array_any($grid->freeEndsDown, static fn(array $end): bool => self::isBesideTheLineOf($end, $line, $grid->boxOf($cell))),
            ),
        );
    }

    /**
     * @param array{float, float}                                        $end of a line down
     * @param array{top: float, left: float, bottom: float, right: float} $box of a cell that holds text of the line
     */
    private static function isBesideTheLineOf(array $end, LayoutLine $line, array $box): bool
    {
        [$x, $y] = $end;
        $tolerance = DrawnGridFinder::MEETING_DISTANCE_POINTS * SvgDrawingReader::PIXELS_PER_POINT;

        return $x >= $box['left'] && $x <= $box['right'] && $y > $line->top + $tolerance && $y < $line->top + $line->height - $tolerance;
    }

    /**
     * Whether the grid holds one line of text alone, of which a piece lies over several sides of cells. In a table of more
     * lines the others show where the columns are; here nothing does, and pdftohtml has written the text as one.
     */
    private function isASingleLineOverItsSides(DrawnGrid $grid): bool
    {
        $text = new DrawnGridText($grid);
        $lines = array_values(array_filter($this->linesOf($grid), static fn(LayoutLine $line): bool => $text->partByCell($line)['cells'] !== []));

        return count($lines) === 1 && array_any(
            $lines[0]->runs,
            static fn(LayoutRun $run): bool => count($text->partByCell(RestOfALine::of($lines[0], [$run]))['cells']) >= self::MIN_CELLS_UNDER_ONE_TEXT_OF_A_DRAWING,
        );
    }

    private function hasATextWithAnUnclearSide(DrawnGrid $grid): bool
    {
        $text = new DrawnGridText($grid);

        return array_any($this->linesOf($grid), $text->hasAnUnclearSideInTheLine(...));
    }

    private function hasATextOverTheFrame(DrawnGrid $grid): bool
    {
        $text = new DrawnGridText($grid);

        return array_any($this->linesOf($grid), $text->hasATextOverTheFrameInTheLine(...));
    }

    private function isDoublePage(StructureDraft $draft, int $pageIndex): bool
    {
        return array_any($draft->columnRegions[$pageIndex] ?? [], static fn(Region $region): bool => $region->half !== null);
    }

    private function holdsTextOfAGraphic(DrawnGrid $grid): bool
    {
        $graphics = $this->graphicsByPage[$grid->pageIndex] ?? [];

        if ($graphics === []) {
            return false;
        }

        $text = new DrawnGridText($grid);

        return array_any(
            $this->linesOf($grid),
            fn(LayoutLine $line): bool => $text->partByCell($line)['cells'] !== []
                && array_any($graphics, fn(VectorRegion $graphic): bool => GraphicRegionFilter::holdsLine($graphic, $line, $this->bodyFontSize)),
        );
    }

    /**
     * @param list<LayoutLine> $lines of its page
     */
    private static function holdsOneOf(array $lines, DrawnGrid $grid): bool
    {
        $text = new DrawnGridText($grid);

        return array_any($lines, static fn(LayoutLine $line): bool => $text->partByCell($line)['cells'] !== []);
    }

    /**
     * Looked for only when a grid passes all other conditions.
     *
     * @return array<int, non-empty-list<LayoutLine>> by page index
     */
    private function findLinesOfTheBeginning(StructureDraft $draft): array
    {
        return $this->linesOfTheBeginningByPage ??= self::groupLinesByPage(BeginningOfADocument::findLines($draft));
    }

    private function isTouchedByATable(DrawnGrid $grid): bool
    {
        return array_any($this->tableBoxesByPage[$grid->pageIndex] ?? [], static fn(FlowBounds $box): bool => self::overlapsACell($grid, $box));
    }

    private function isInACellOfATable(DrawnGrid $grid, StructureDraft $draft): bool
    {
        return array_any(
            $this->gridsByPage[$grid->pageIndex] ?? [],
            fn(DrawnGrid $other): bool => self::holdsInACell($other, $grid) && in_array($this->refusal($other, $draft), [null, DrawnGridRefusal::GoesOnOverAPageBreak], true),
        );
    }

    private static function holdsInACell(DrawnGrid $grid, DrawnGrid $inner): bool
    {
        return array_any($grid->cells, static function (DrawnGridCell $cell) use ($grid, $inner): bool {
            $box = $grid->boxOf($cell);

            return $inner->left() >= $box['left'] && $inner->right() <= $box['right'] && $inner->top() >= $box['top'] && $inner->bottom() <= $box['bottom'];
        });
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
