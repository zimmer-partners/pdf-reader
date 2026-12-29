<?php

declare(strict_types=1);

namespace PdfReader\Tests\Unit\Structure;

use PdfReader\Layout\DrawnGrid;
use PdfReader\Layout\PageTurn;
use PdfReader\Layout\TextDirection;
use PdfReader\Structure\DrawnGridRows;
use PdfReader\Structure\DrawnGridRule;
use PdfReader\Structure\FlowItem;
use PdfReader\Structure\StructureDraft;
use PdfReader\Structure\UprightDrawnGrids;
use PdfReader\Tests\Support\DrawnPageFixture;
use PHPUnit\Framework\TestCase;

/**
 * No public document of the corpora has a drawn grid on a page that is set sideways: the sheet of a real upright page is
 * turned here, and its grid with it.
 */
final class UprightDrawnGridsTest extends TestCase
{
    public function testOnAPageSetSidewaysTheGridIsTurnedBeforeItIsCompared(): void
    {
        $draft = DrawnPageFixture::draft('ag-zofingen-er', 15);
        $upright = $draft->drawnGrids[0];
        $onTheSheet = $upright->turnedWith(new PageTurn(TextDirection::QuarterTurnLeft, $upright->sheetWidth, $upright->sheetHeight));
        $turn = new PageTurn(TextDirection::QuarterTurnRight, $onTheSheet->sheetWidth, $onTheSheet->sheetHeight);
        $sideways = $this->draftWith($draft, [$onTheSheet], [0 => $turn]);

        $grids = UprightDrawnGrids::of($sideways);

        self::assertCount(1, $grids);
        self::assertEqualsWithDelta($upright->columnEdges, $grids[0]->columnEdges, 0.001);
        self::assertEqualsWithDelta($upright->rowEdges, $grids[0]->rowEdges, 0.001);
        self::assertNull(new DrawnGridRule()->refusalBeforeTheTables($grids[0], $sideways));

        $lines = array_values(array_filter(array_map(static fn(FlowItem $item) => $item->line, $sideways->items)));
        self::assertEquals(DrawnGridRows::of($upright, $lines), DrawnGridRows::of($grids[0], $lines));
        self::assertCount(28, DrawnGridRows::of($grids[0], $lines) ?? []);
    }

    public function testAGridOfASheetThatDoesNotFitThePageIsLeftOut(): void
    {
        $draft = DrawnPageFixture::draft('ag-zofingen-er', 15);
        $grid = $draft->drawnGrids[0];
        $atAnotherScale = new DrawnGrid(0, $grid->columnEdges, $grid->rowEdges, $grid->cells, false, false, $grid->sheetWidth / 2, $grid->sheetHeight / 2);

        self::assertSame([$grid], UprightDrawnGrids::of($draft));
        self::assertSame([$grid], UprightDrawnGrids::of($this->draftWith($draft, [$atAnotherScale, $grid], [])));
    }

    public function testAGridOfAPageWithoutLinesIsLeftOut(): void
    {
        self::assertSame([], UprightDrawnGrids::of(DrawnPageFixture::draft('ag-zofingen-er', 15)->withItems([])));
    }

    /**
     * @param list<DrawnGrid>      $grids
     * @param array<int, PageTurn> $pageTurns
     */
    private function draftWith(StructureDraft $draft, array $grids, array $pageTurns): StructureDraft
    {
        return new StructureDraft($draft->items, [], regionsJudgedAsGraphics: [], pageTurns: $pageTurns, drawnGrids: $grids);
    }
}
