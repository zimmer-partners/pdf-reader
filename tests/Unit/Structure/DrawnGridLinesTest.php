<?php

declare(strict_types=1);

namespace PdfReader\Tests\Unit\Structure;

use PdfReader\Layout\LayoutLine;
use PdfReader\Layout\VectorRegion;
use PdfReader\Structure\DrawnGridLines;
use PdfReader\Structure\StructureDraft;
use PdfReader\Tests\Support\DrawnPageFixture;
use PHPUnit\Framework\TestCase;

final class DrawnGridLinesTest extends TestCase
{
    public function testTheLinesInTheCellsOfAGridAreFoundAndThoseAroundItAreNot(): void
    {
        $draft = DrawnPageFixture::draft('bt-drs-19-25160', 8);
        $texts = $this->textsInCells($draft);

        self::assertContains('Bund - 776 - 389 - 726 - 424 - 292 - 312', $texts);
        self::assertContains('Zu Buchstabe a', $this->textsOf($draft));
        self::assertNotContains('Zu Buchstabe a', $texts);
        self::assertNotContains('Die vorstehende Tabelle berücksichtigt die vom Finanzausschuss empfohlenen Änderungen am Geset-', $texts);
    }

    public function testTheLinesOfARefusedGridAreNotAmongThem(): void
    {
        self::assertSame([], DrawnGridLines::of(DrawnPageFixture::draft('gr-26.5190.01', 30)));
        self::assertSame([], DrawnGridLines::of(DrawnPageFixture::draft('gr-25.0711.01', 17)));
    }

    public function testTheTextOfAGraphicIsNotAmongThemAlsoWhenNoStageHasJudgedTheRegions(): void
    {
        $layout = DrawnPageFixture::layout('ag-zofingen-er', 15);
        $grid = $layout->drawnGrids[0];
        $graphic = new VectorRegion(0, $grid->top() - 1.0, $grid->left() - 1.0, $grid->bottom() + 1.0, $grid->right() + 1.0, 400, $grid->sheetHeight);
        $draft = StructureDraft::fromLayout($layout->withVectorRegions([$graphic]));

        self::assertNull($draft->regionsJudgedAsGraphics);
        self::assertCount(0, DrawnGridLines::of($draft));
    }

    public function testTheRegionsAreJudgedWhenNoStageHasAskedYet(): void
    {
        $draft = StructureDraft::fromLayout(DrawnPageFixture::layout('ag-zofingen-er', 15));

        self::assertNull($draft->regionsJudgedAsGraphics);
        self::assertCount(28, DrawnGridLines::of($draft));
    }

    public function testADraftWithoutDrawnGridsHasNone(): void
    {
        $draft = DrawnPageFixture::draft('ag-zofingen-er', 15);

        self::assertSame([], DrawnGridLines::of(new StructureDraft($draft->items, [])));
    }

    /**
     * @return list<string>
     */
    private function textsInCells(StructureDraft $draft): array
    {
        $linesInCells = DrawnGridLines::of($draft);
        $lines = array_filter(array_column($draft->items, 'line'), static fn(?LayoutLine $line): bool => $line !== null && isset($linesInCells[spl_object_id($line)]));

        return array_values(array_map(static fn(?LayoutLine $line): string => $line->text ?? '', $lines));
    }

    /**
     * @return list<string>
     */
    private function textsOf(StructureDraft $draft): array
    {
        return array_map(static fn(?LayoutLine $line): string => $line->text ?? '', array_column($draft->items, 'line'));
    }
}
