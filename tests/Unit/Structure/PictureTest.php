<?php

declare(strict_types=1);

namespace PdfReader\Tests\Unit\Structure;

use PdfReader\Layout\PageTurn;
use PdfReader\Layout\TextDirection;
use PdfReader\Structure\Picture;
use PHPUnit\Framework\TestCase;

final class PictureTest extends TestCase
{
    public function testAnInchIs108Pixels(): void
    {
        $picture = new Picture(0, 100.0, 50.0, 208.0, 266.0, 918.0, 1188.0);

        self::assertSame(2.0, $picture->widthInches());
        self::assertSame(1.0, $picture->heightInches());
    }

    public function testCoversItsSheetWhenItHasTheShareInBothDirections(): void
    {
        self::assertTrue($this->pictureOfSize(500.0, 1000.0)->coversItsSheet(0.5), 'exactly the share');
        self::assertFalse($this->pictureOfSize(499.0, 2000.0)->coversItsSheet(0.5), 'too narrow');
        self::assertFalse($this->pictureOfSize(1000.0, 999.0)->coversItsSheet(0.5), 'too low');
    }

    public function testCoversNoSheetWithoutASize(): void
    {
        self::assertFalse((new Picture(0, 0.0, 0.0, 100.0, 100.0, 0.0, 100.0))->coversItsSheet(0.5), 'no width');
        self::assertFalse((new Picture(0, 0.0, 0.0, 100.0, 100.0, 100.0, 0.0))->coversItsSheet(0.5), 'no height');
    }

    public function testTurnsWithItsPage(): void
    {
        // The sheet and the turned box of PageTurnTest.
        $picture = new Picture(4, 200.0, 100.0, 500.0, 130.0, 600.0, 900.0);

        self::assertEquals(new Picture(4, 100.0, 400.0, 130.0, 700.0, 900.0, 600.0), $picture->turnedWith(new PageTurn(TextDirection::QuarterTurnLeft, 600.0, 900.0)));
    }

    /**
     * A picture on a sheet of 1000 by 2000 pixels.
     */
    private function pictureOfSize(float $width, float $height): Picture
    {
        return new Picture(0, 0.0, 0.0, $height, $width, 1000.0, 2000.0);
    }
}
