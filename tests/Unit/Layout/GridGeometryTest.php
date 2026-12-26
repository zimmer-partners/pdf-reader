<?php

declare(strict_types=1);

namespace PdfReader\Tests\Unit\Layout;

use PdfReader\Layout\GridGeometry;
use PdfReader\Layout\VectorRegion;
use PHPUnit\Framework\TestCase;

/**
 * The grid of 24.1391.01, page 8, and the region of its tinted head band.
 */
final class GridGeometryTest extends TestCase
{
    private const array EDGES = [95.0, 270.0, 450.0, 806.0];
    private const float TOP = 436.0;
    private const float BOTTOM = 760.0;
    private const array HEAD_BAND = ['top' => 436.0, 'left' => 95.0, 'bottom' => 564.0, 'right' => 806.0];

    public function testARegionOfOtherShapesInsideTheGridIsAGraphicInIt(): void
    {
        self::assertTrue($this->holdsAGraphic([$this->buildRegion()]));
    }

    public function testARegionOfBackgroundsIsNoGraphicInTheGrid(): void
    {
        self::assertFalse($this->holdsAGraphic([$this->buildRegion(backgroundBoxes: [self::HEAD_BAND])]));
    }

    /**
     * One rule of a table with tinted bands may bridge the gap between two of them, so the bands of the table hang together
     * through it (272 regions of bs-budget-2027). They stay backgrounds, and the table keeps its grid.
     */
    public function testBackgroundsJoinedByARuleOfTheTableAreNoGraphicInTheGrid(): void
    {
        self::assertFalse($this->holdsAGraphic([$this->buildRegion(backgroundBoxes: [self::HEAD_BAND], isJoinedByConnectors: true)]));
    }

    public function testARasterImageInsideTheGridStaysAGraphicInIt(): void
    {
        self::assertTrue($this->holdsAGraphic([$this->buildRegion(rasterOnly: true)]));
    }

    public function testARegionOfBackgroundsBesideAGraphicDoesNotHideTheGraphic(): void
    {
        self::assertTrue($this->holdsAGraphic([$this->buildRegion(backgroundBoxes: [self::HEAD_BAND]), $this->buildRegion()]));
    }

    /**
     * @param list<VectorRegion> $graphics
     */
    private function holdsAGraphic(array $graphics): bool
    {
        return GridGeometry::holdsAGraphic($graphics, self::EDGES, self::TOP, self::BOTTOM);
    }

    /**
     * @param list<array{top: float, left: float, bottom: float, right: float}> $backgroundBoxes
     */
    private function buildRegion(bool $rasterOnly = false, array $backgroundBoxes = [], bool $isJoinedByConnectors = false): VectorRegion
    {
        return new VectorRegion(
            pageIndex: 0,
            top: self::HEAD_BAND['top'],
            left: self::HEAD_BAND['left'],
            bottom: self::HEAD_BAND['bottom'],
            right: self::HEAD_BAND['right'],
            pathCount: 4,
            pageHeight: 1262.0,
            rasterOnly: $rasterOnly,
            backgroundBoxes: $backgroundBoxes,
            isJoinedByConnectors: $isJoinedByConnectors,
        );
    }
}
