<?php

declare(strict_types=1);

namespace PdfReader\Tests\Unit\Layout;

use PdfReader\Layout\DrawingBox;
use PdfReader\Layout\DrawingBoxIndex;
use PHPUnit\Framework\TestCase;

final class DrawingBoxIndexTest extends TestCase
{
    public function testFindsEveryBoxAtTheHeightsOnce(): void
    {
        $at = static fn(float $top, float $bottom): DrawingBox => new DrawingBox(10.0, $top, 20.0, $bottom);
        $high = $at(0.0, 800.0);
        $boxes = [$at(100.0, 110.0), $at(395.0, 405.0), $at(400.0, 400.0), $at(700.0, 710.0), $high, $at(-20.0, -10.0), $at(900.0, 950.0), $at(385.0, 386.0), $at(454.0, 455.0)];
        $index = new DrawingBoxIndex($boxes, 800.0);

        self::assertEqualsCanonicalizing([$boxes[1], $boxes[2], $high], $index->findBetween(390.0, 450.0));
        self::assertCount(9, $index->findBetween(-50.0, 1000.0), 'also what lies above and below the page');
        self::assertSame([], new DrawingBoxIndex([], 800.0)->findBetween(0.0, 800.0));
    }
}
