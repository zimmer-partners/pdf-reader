<?php

declare(strict_types=1);

namespace PdfReader\Tests\Unit\Layout;

use PdfReader\Layout\DrawingWalk;
use PdfReader\Layout\RuledLine;
use PHPUnit\Framework\TestCase;

final class DrawingWalkTest extends TestCase
{
    public function testAsksForNoMoreRuledLinesOnceThereAreTooMany(): void
    {
        $walk = new DrawingWalk('<svg/>', 0, 2, shouldReadRuledLines: true, shouldReadPlacedImages: true, shouldReadPaintedShapes: true);
        $line = new RuledLine(false, 100.0, 50.0, 200.0);

        $walk->addRuledLines([$line, $line]);
        self::assertTrue($walk->shouldReadRuledLines);
        self::assertCount(2, $walk->buildDrawnShapes()->ruledLines);

        $walk->addRuledLines([$line]);
        self::assertFalse($walk->shouldReadRuledLines);
        self::assertSame([], $walk->buildDrawnShapes()->ruledLines);
        self::assertSame('The SVG of the page has more than 2 ruled lines', $walk->buildDrawnShapes()->refusalOfTheRuledLines);
    }
}
