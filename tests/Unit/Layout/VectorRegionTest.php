<?php

declare(strict_types=1);

namespace PdfReader\Tests\Unit\Layout;

use PdfReader\Layout\VectorRegion;
use PHPUnit\Framework\TestCase;

final class VectorRegionTest extends TestCase
{
    public function testKnowsItsSize(): void
    {
        $region = new VectorRegion(10, 445.0, 165.0, 804.0, 682.0, 20, 1262.9);

        self::assertEqualsWithDelta(517.0, $region->width(), 0.001);
        self::assertEqualsWithDelta(359.0, $region->height(), 0.001);
        self::assertEqualsWithDelta(517.0 * 359.0, $region->area(), 0.001);
    }

    public function testABoxCompletelyInsideHasAShareOfOne(): void
    {
        $region = new VectorRegion(0, 100.0, 100.0, 300.0, 500.0, 4, 1262.0);

        self::assertEqualsWithDelta(1.0, $region->shareInside(150.0, 200.0, 160.0, 260.0), 0.001);
    }

    public function testABoxHalfInsideHasAShareOfAHalf(): void
    {
        $region = new VectorRegion(0, 100.0, 100.0, 300.0, 500.0, 4, 1262.0);

        self::assertEqualsWithDelta(0.5, $region->shareInside(150.0, 450.0, 160.0, 550.0), 0.001);
    }

    public function testABoxOutsideOrWithoutAreaHasNoShare(): void
    {
        $region = new VectorRegion(0, 100.0, 100.0, 300.0, 500.0, 4, 1262.0);

        self::assertSame(0.0, $region->shareInside(400.0, 100.0, 420.0, 300.0), 'below the region');
        self::assertSame(0.0, $region->shareInside(150.0, 200.0, 150.0, 260.0), 'no height');
    }

    public function testTheOverlapIsTheSharedArea(): void
    {
        $region = new VectorRegion(0, 100.0, 100.0, 300.0, 500.0, 4, 1262.0);

        self::assertEqualsWithDelta(50.0 * 50.0, $region->overlapWith(250.0, 0.0, 400.0, 150.0), 0.001);
        self::assertSame(0.0, $region->overlapWith(300.0, 100.0, 400.0, 500.0), 'touching is no overlap');
    }

    public function testCarriesNoBackgroundBoxesUnlessTheyAreGiven(): void
    {
        self::assertSame([], (new VectorRegion(0, 100.0, 100.0, 300.0, 500.0, 4, 1262.0))->backgroundBoxes);
    }

    public function testIsNotJoinedByConnectorsUnlessItIsSaid(): void
    {
        self::assertFalse((new VectorRegion(0, 100.0, 100.0, 300.0, 500.0, 4, 1262.0))->isJoinedByConnectors);
    }
}
