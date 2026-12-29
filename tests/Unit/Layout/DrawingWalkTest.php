<?php

declare(strict_types=1);

namespace PdfReader\Tests\Unit\Layout;

use PdfReader\Exception\TextExtractionFailedException;
use PdfReader\Layout\DrawingWalk;
use PdfReader\Layout\RuledLine;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class DrawingWalkTest extends TestCase
{
    public function testAsksForNoMoreRuledLinesOnceThereAreTooMany(): void
    {
        $walk = new DrawingWalk('<svg/>', 0, 2, shouldReadRuledLines: true, shouldReadPlacedImages: true, shouldReadPaintedShapes: true);
        $line = self::line();

        $walk->addRuledLines([$line, $line]);
        self::assertTrue($walk->shouldReadRuledLines);
        self::assertCount(2, $walk->buildDrawnShapes()->ruledLines);

        $walk->addRuledLines([$line]);
        self::assertFalse($walk->shouldReadRuledLines);
        self::assertSame([], $walk->buildDrawnShapes()->ruledLines);
        self::assertSame('The SVG of the page has more than 2 ruled lines', $walk->buildDrawnShapes()->refusalOfTheRuledLines);
    }

    /**
     * @return iterable<string, array{bool, bool}> whether the images and the painted shapes are asked for
     */
    public static function provideWhatElseIsAskedFor(): iterable
    {
        yield 'the images' => [true, false];
        yield 'the painted shapes' => [false, true];
    }

    #[DataProvider('provideWhatElseIsAskedFor')]
    public function testGoesOnWithoutRuledLinesForWhatElseIsAskedFor(bool $shouldReadPlacedImages, bool $shouldReadPaintedShapes): void
    {
        $walk = new DrawingWalk('<svg/>', 0, 0, shouldReadRuledLines: true, shouldReadPlacedImages: $shouldReadPlacedImages, shouldReadPaintedShapes: $shouldReadPaintedShapes);

        $walk->addRuledLines([self::line()]);

        self::assertNotNull($walk->buildDrawnShapes()->refusalOfTheRuledLines);
    }

    public function testEndsWithTooManyRuledLinesWhenNothingElseIsAskedFor(): void
    {
        $walk = new DrawingWalk('<svg/>', 0, 0, shouldReadRuledLines: true, shouldReadPlacedImages: false, shouldReadPaintedShapes: false);

        $this->expectException(TextExtractionFailedException::class);

        $walk->addRuledLines([self::line()]);
    }

    private static function line(): RuledLine
    {
        return new RuledLine(false, 100.0, 50.0, 200.0);
    }
}
