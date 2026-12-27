<?php

declare(strict_types=1);

namespace PdfReader\Tests\Unit\Structure;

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

    /**
     * A picture on a sheet of 1000 by 2000 pixels.
     */
    private function pictureOfSize(float $width, float $height): Picture
    {
        return new Picture(0, 0.0, 0.0, $height, $width, 1000.0, 2000.0);
    }
}
