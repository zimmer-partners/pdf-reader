<?php

declare(strict_types=1);

namespace PdfReader\Tests\Unit\Layout;

use PdfReader\Layout\PageRules;
use PdfReader\Layout\PageTurn;
use PdfReader\Layout\RuledLine;
use PdfReader\Layout\TextDirection;
use PdfReader\Layout\VectorRegion;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The geometry of a sheet turned by a quarter. The sheet is made up, 600 pixels wide and 900 high.
 */
final class PageTurnTest extends TestCase
{
    private const float SHEET_WIDTH = 600.0;
    private const float SHEET_HEIGHT = 900.0;

    /**
     * @return iterable<string, array{TextDirection}>
     */
    public static function provideDirections(): iterable
    {
        yield 'text read from the bottom up' => [TextDirection::QuarterTurnLeft];
        yield 'text read from the top down' => [TextDirection::QuarterTurnRight];
    }

    #[DataProvider('provideDirections')]
    public function testTheTurnedPageIsAsWideAsTheSheetIsHigh(TextDirection $direction): void
    {
        $turn = self::turn($direction);

        self::assertSame(900.0, $turn->pageWidth());
        self::assertSame(600.0, $turn->pageHeight());
    }

    /**
     * @return iterable<string, array{TextDirection, array{float, float, float, float}}>
     */
    public static function provideTurnedBoxes(): iterable
    {
        yield 'text read from the bottom up' => [TextDirection::QuarterTurnLeft, [400.0, 100.0, 700.0, 130.0]];
        yield 'text read from the top down' => [TextDirection::QuarterTurnRight, [200.0, 470.0, 500.0, 500.0]];
    }

    /**
     * @param array{float, float, float, float} $expected
     */
    #[DataProvider('provideTurnedBoxes')]
    public function testTurnsABox(TextDirection $direction, array $expected): void
    {
        self::assertSame($expected, self::turn($direction)->turnBox(100.0, 200.0, 130.0, 500.0));
    }

    /**
     * @return iterable<string, array{TextDirection, TextDirection}>
     */
    public static function provideOppositeDirections(): iterable
    {
        yield 'left, then right' => [TextDirection::QuarterTurnLeft, TextDirection::QuarterTurnRight];
        yield 'right, then left' => [TextDirection::QuarterTurnRight, TextDirection::QuarterTurnLeft];
    }

    #[DataProvider('provideOppositeDirections')]
    public function testABoxTurnedThereAndBackIsTheBoxAgain(TextDirection $there, TextDirection $back): void
    {
        $turn = self::turn($there);
        $turnBack = new PageTurn($back, $turn->pageWidth(), $turn->pageHeight());

        self::assertSame(
            [100.0, 200.0, 130.0, 500.0],
            $turnBack->turnBox(...$turn->turnBox(100.0, 200.0, 130.0, 500.0)),
        );
    }

    /**
     * @return iterable<string, array{float}>
     */
    public static function provideLengthsThatAreNoSize(): iterable
    {
        yield 'zero' => [0.0];
        yield 'negative' => [-1.0];
        yield 'not a number' => [NAN];
        yield 'infinite' => [INF];
    }

    #[DataProvider('provideLengthsThatAreNoSize')]
    public function testRefusesASheetWithoutAWidth(float $width): void
    {
        $this->expectException(\InvalidArgumentException::class);

        new PageTurn(TextDirection::QuarterTurnLeft, $width, self::SHEET_HEIGHT);
    }

    #[DataProvider('provideLengthsThatAreNoSize')]
    public function testRefusesASheetWithoutAHeight(float $height): void
    {
        $this->expectException(\InvalidArgumentException::class);

        new PageTurn(TextDirection::QuarterTurnLeft, self::SHEET_WIDTH, $height);
    }

    /**
     * @return iterable<string, array{TextDirection, RuledLine}>
     */
    public static function provideTurnedHorizontalRules(): iterable
    {
        yield 'text read from the bottom up' => [TextDirection::QuarterTurnLeft, new RuledLine(false, 700.0, 100.0, 350.0)];
        yield 'text read from the top down' => [TextDirection::QuarterTurnRight, new RuledLine(false, 200.0, 250.0, 500.0)];
    }

    #[DataProvider('provideTurnedHorizontalRules')]
    public function testAHorizontalRuleBecomesAVerticalOne(TextDirection $direction, RuledLine $expected): void
    {
        self::assertEquals($expected, self::turn($direction)->turnRuledLine(new RuledLine(true, 200.0, 100.0, 350.0)));
    }

    /**
     * @return iterable<string, array{TextDirection, RuledLine}>
     */
    public static function provideTurnedVerticalRules(): iterable
    {
        yield 'text read from the bottom up' => [TextDirection::QuarterTurnLeft, new RuledLine(true, 100.0, 400.0, 700.0)];
        yield 'text read from the top down' => [TextDirection::QuarterTurnRight, new RuledLine(true, 500.0, 200.0, 500.0)];
    }

    #[DataProvider('provideTurnedVerticalRules')]
    public function testAVerticalRuleBecomesAHorizontalOne(TextDirection $direction, RuledLine $expected): void
    {
        self::assertEquals($expected, self::turn($direction)->turnRuledLine(new RuledLine(false, 100.0, 200.0, 500.0)));
    }

    #[DataProvider('provideDirections')]
    public function testTurnsTheLinesAndTheGraphicsOfADrawing(TextDirection $direction): void
    {
        $turn = self::turn($direction);
        $horizontal = new RuledLine(true, 200.0, 100.0, 350.0);
        $vertical = new RuledLine(false, 100.0, 200.0, 500.0);
        $graphic = self::region();

        $turned = $turn->turnRules(new PageRules(self::SHEET_HEIGHT, [$horizontal, $vertical], [$graphic]));

        self::assertEquals([$turn->turnRuledLine($horizontal), $turn->turnRuledLine($vertical)], $turned->lines);
        self::assertEquals([$turn->turnRegion($graphic)], $turned->graphics);
    }

    /**
     * @return iterable<string, array{TextDirection, float, float}>
     */
    public static function provideDrawingHeights(): iterable
    {
        foreach (self::provideDirections() as $name => [$direction]) {
            yield $name . ', as high as the sheet' => [$direction, 900.0, 600.0];
            yield $name . ', a tenth higher than the sheet' => [$direction, 990.0, 660.0];
        }
    }

    #[DataProvider('provideDrawingHeights')]
    public function testADrawingKeepsItsScaleToTheSheet(TextDirection $direction, float $drawingHeight, float $expected): void
    {
        $turn = self::turn($direction);

        self::assertSame($expected, $turn->turnRules(new PageRules($drawingHeight, []))->pageHeight);
        self::assertSame($expected, $turn->turnRegion(self::region($drawingHeight))->pageHeight);
    }

    /**
     * @return iterable<string, array{TextDirection, VectorRegion}>
     */
    public static function provideTurnedRegions(): iterable
    {
        yield 'text read from the bottom up' => [
            TextDirection::QuarterTurnLeft,
            new VectorRegion(4, top: 100.0, left: 400.0, bottom: 130.0, right: 700.0, pathCount: 7, pageHeight: 600.0, rasterOnly: true),
        ];
        yield 'text read from the top down' => [
            TextDirection::QuarterTurnRight,
            new VectorRegion(4, top: 470.0, left: 200.0, bottom: 500.0, right: 500.0, pathCount: 7, pageHeight: 600.0, rasterOnly: true),
        ];
    }

    #[DataProvider('provideTurnedRegions')]
    public function testTurnsTheBoxOfARegionAndKeepsWhatItIs(TextDirection $direction, VectorRegion $expected): void
    {
        self::assertEquals($expected, self::turn($direction)->turnRegion(self::region()));
    }

    /**
     * @return iterable<string, array{TextDirection, list<array{top: float, left: float, bottom: float, right: float}>}>
     */
    public static function provideTurnedBackgroundBoxes(): iterable
    {
        yield 'text read from the bottom up' => [
            TextDirection::QuarterTurnLeft,
            [
                ['top' => 100.0, 'left' => 900.0, 'bottom' => 300.0, 'right' => 1000.0],
                ['top' => 150.0, 'left' => 700.0, 'bottom' => 250.0, 'right' => 880.0],
            ],
        ];
        yield 'text read from the top down' => [
            TextDirection::QuarterTurnRight,
            [
                ['top' => 600.0, 'left' => 200.0, 'bottom' => 800.0, 'right' => 300.0],
                ['top' => 650.0, 'left' => 320.0, 'bottom' => 750.0, 'right' => 500.0],
            ],
        ];
    }

    /**
     * @param list<array{top: float, left: float, bottom: float, right: float}> $expected
     */
    #[DataProvider('provideTurnedBackgroundBoxes')]
    public function testTurnsTheBackgroundBoxesOfARegionWithIt(TextDirection $direction, array $expected): void
    {
        $region = new VectorRegion(4, top: 200.0, left: 100.0, bottom: 500.0, right: 300.0, pathCount: 2, pageHeight: 1200.0, backgroundBoxes: [
            ['top' => 200.0, 'left' => 100.0, 'bottom' => 300.0, 'right' => 300.0],
            ['top' => 320.0, 'left' => 150.0, 'bottom' => 500.0, 'right' => 250.0],
        ]);

        self::assertSame($expected, (new PageTurn($direction, 900.0, 1200.0))->turnRegion($region)->backgroundBoxes);
    }

    #[DataProvider('provideDirections')]
    public function testARegionJoinedByConnectorsStaysMarkedWhenItsPageIsTurned(TextDirection $direction): void
    {
        $joinedRegion = new VectorRegion(4, top: 200.0, left: 100.0, bottom: 500.0, right: 300.0, pathCount: 7, pageHeight: self::SHEET_HEIGHT, isJoinedByConnectors: true);

        self::assertTrue(self::turn($direction)->turnRegion($joinedRegion)->isJoinedByConnectors);
        self::assertFalse(self::turn($direction)->turnRegion(self::region())->isJoinedByConnectors);
    }

    private static function turn(TextDirection $direction): PageTurn
    {
        return new PageTurn($direction, self::SHEET_WIDTH, self::SHEET_HEIGHT);
    }

    private static function region(float $drawingHeight = self::SHEET_HEIGHT): VectorRegion
    {
        return new VectorRegion(4, top: 200.0, left: 100.0, bottom: 500.0, right: 130.0, pathCount: 7, pageHeight: $drawingHeight, rasterOnly: true);
    }
}
