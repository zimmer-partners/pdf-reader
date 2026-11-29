<?php

declare(strict_types=1);

namespace PdfReader\Tests\Unit\Layout;

use PdfReader\Layout\PdfImage;
use PHPUnit\Framework\TestCase;

final class PdfImageTest extends TestCase
{
    public function testThePrintedSizeIsThePixelsDividedByTheResolution(): void
    {
        $image = new PdfImage(17, 600, 300, 172, 150, 57);

        self::assertEqualsWithDelta(3.49, $image->printedWidthInches(), 0.01);
        self::assertEqualsWithDelta(2.0, $image->printedHeightInches(), 0.01);
        self::assertEqualsWithDelta(1.74, $image->aspectRatio(), 0.01);
    }

    public function testTheAspectRatioIsTheLongerSideDividedByTheShorterOne(): void
    {
        self::assertEqualsWithDelta(2.0, (new PdfImage(1, 100, 200, 100, 100, 1))->aspectRatio(), 0.001);
        self::assertEqualsWithDelta(1.0, (new PdfImage(1, 100, 100, 100, 100, 1))->aspectRatio(), 0.001);
    }

    public function testAnImageWithoutResolutionHasNoPrintedSize(): void
    {
        $image = new PdfImage(1, 600, 400, 0, 0, 1);

        self::assertSame(0.0, $image->printedWidthInches());
        self::assertSame(0.0, $image->printedHeightInches());
        self::assertSame(INF, $image->aspectRatio());
    }
}
