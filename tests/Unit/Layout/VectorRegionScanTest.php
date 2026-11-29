<?php

declare(strict_types=1);

namespace PdfReader\Tests\Unit\Layout;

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
