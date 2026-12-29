<?php

declare(strict_types=1);

namespace PdfReader\Tests\Unit\Layout;

use PdfReader\Layout\DrawingBox;
use PdfReader\Layout\PaintedShape;
use PdfReader\Layout\PaintedShapeKind;
use PdfReader\Layout\PaintedSurface;
use PHPUnit\Framework\TestCase;

/**
 * What can be seen where is tested with DrawnGridFinderTest; here only how much is looked at for it.
 */
final class PaintedSurfaceTest extends TestCase
{
    public function testAShortStretchInARowOfSmallImagesLooksOnlyAtThoseAroundIt(): void
    {
        // As a page of ag-zofingen-er draws a line of text: hundreds of images, each a point wide, side by side.
        $images = array_map(
            static fn(int $index): PaintedShape => new PaintedShape(PaintedShapeKind::Image, new DrawingBox(50.0 + $index, 100.0, 51.0 + $index, 110.0), null),
            range(0, 499),
        );
        $surface = new PaintedSurface($images, 595.0, 842.0);

        self::assertSame([['start' => 60.0, 'end' => 61.0, 'order' => 10, 'colour' => null]], $surface->coversAlong(true, 105.0, 60.0, 61.0));
        self::assertLessThan(20, $surface->stepCount);
    }
}
