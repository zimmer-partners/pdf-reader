<?php

declare(strict_types=1);

namespace PdfReader\Tests\Unit\Layout;

use PdfReader\Layout\DrawnGrid;
use PdfReader\Layout\DrawnGridCell;
use PdfReader\Layout\PlacedImage;
use PdfReader\Layout\VectorRegion;
use PdfReader\Layout\VectorRegionScan;
use PHPUnit\Framework\TestCase;

final class VectorRegionScanTest extends TestCase
{
    public function testAScanOfEveryPageWithoutFailuresIsComplete(): void
    {
        $region = new VectorRegion(10, 445.0, 165.0, 804.0, 682.0, 20, 1262.88);
        $scan = VectorRegionScan::complete([$region], 36);

        self::assertTrue($scan->isComplete());
        self::assertSame([$region], $scan->regions);
        self::assertSame(36, $scan->scannedPageCount);
        self::assertSame('', $scan->shortfall());
    }

    public function testKeepsThePlacedImagesOfTheScannedPages(): void
    {
        $image = new PlacedImage(8, 941, 189, 200.0, 100.0, 390.0, 780.0, 893.0, 1263.0);

        self::assertSame([$image], (new VectorRegionScan([], 36, 30, placedImages: [$image]))->placedImages);
        self::assertSame([$image], VectorRegionScan::complete([], 36, [$image])->placedImages);
    }

    public function testHasNoPlacedImagesUnlessTheyAreGiven(): void
    {
        self::assertSame([], (new VectorRegionScan([], 36, 30))->placedImages);
        self::assertSame([], VectorRegionScan::complete([], 36)->placedImages);
    }

    public function testKeepsTheDrawnGridsOfTheScannedPages(): void
    {
        $grid = new DrawnGrid(0, [100.0, 200.0, 300.0], [100.0, 150.0], [new DrawnGridCell(0, 0, 1, 1, true), new DrawnGridCell(0, 1, 1, 1, true)], false, false, 893.0, 1263.0);

        self::assertSame([$grid], (new VectorRegionScan([], 36, 30, drawnGrids: [$grid]))->drawnGrids);
        self::assertSame([$grid], VectorRegionScan::complete([], 36, drawnGrids: [$grid])->drawnGrids);
    }

    public function testHasNoDrawnGridsUnlessTheyAreGiven(): void
    {
        self::assertSame([], (new VectorRegionScan([], 36, 30))->drawnGrids);
        self::assertSame([], VectorRegionScan::complete([], 36)->drawnGrids);
    }

    public function testTellsWhichPagesWereNotScanned(): void
    {
        $scan = new VectorRegionScan([], 36, 30);

        self::assertFalse($scan->isComplete());
        self::assertSame('6 of 36 pages not scanned within the time budget', $scan->shortfall());
    }

    public function testTellsWhichPagesFailedAndWhy(): void
    {
        $scan = new VectorRegionScan([], 36, 36, [3, 7], 'pdftocairo wrote more than 8000000 bytes');

        self::assertFalse($scan->isComplete());
        self::assertSame('pages 3, 7 failed (pdftocairo wrote more than 8000000 bytes)', $scan->shortfall());
    }

    public function testTellsBothShortfallsAtOnce(): void
    {
        $scan = new VectorRegionScan([], 36, 20, [3], 'pdftocairo timed out after 5 seconds');

        self::assertSame('16 of 36 pages not scanned within the time budget; page 3 failed (pdftocairo timed out after 5 seconds)', $scan->shortfall());
    }
}
