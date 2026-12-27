<?php

declare(strict_types=1);

namespace PdfReader\Tests\Unit\Layout;

use PdfReader\Layout\PlacedImage;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class PlacedImageTest extends TestCase
{
    private const DISTANCE_IN_PIXELS = 9.0;

    /**
     * @return iterable<string, array{float, float}> the direction from the first image to the other, as factors of x and y
     */
    public static function provideDirections(): iterable
    {
        yield 'to the right' => [1.0, 0.0];
        yield 'to the left' => [-1.0, 0.0];
        yield 'below' => [0.0, 1.0];
        yield 'above' => [0.0, -1.0];
    }

    #[DataProvider('provideDirections')]
    public function testAGapOfExactlyTheDistanceIsNear(float $horizontal, float $vertical): void
    {
        self::assertTrue($this->isNearWithGap(9.0, $horizontal, $vertical));
    }

    #[DataProvider('provideDirections')]
    public function testAGapOverTheDistanceIsNotNear(float $horizontal, float $vertical): void
    {
        self::assertFalse($this->isNearWithGap(9.1, $horizontal, $vertical));
    }

    public function testOverlappingImagesAreNear(): void
    {
        self::assertTrue($this->squareAt(200.0, 200.0)->isNear($this->squareAt(250.0, 250.0), self::DISTANCE_IN_PIXELS));
    }

    public function testImagesApartInOneDirectionOnlyAreNotNear(): void
    {
        $image = $this->squareAt(200.0, 200.0);

        self::assertFalse($image->isNear($this->squareAt(250.0, 400.0), self::DISTANCE_IN_PIXELS), 'side by side in x, apart in y');
        self::assertFalse($image->isNear($this->squareAt(400.0, 250.0), self::DISTANCE_IN_PIXELS), 'side by side in y, apart in x');
    }

    private function isNearWithGap(float $gap, float $horizontal, float $vertical): bool
    {
        $step = 100.0 + $gap;

        return $this->squareAt(200.0, 200.0)->isNear($this->squareAt(200.0 + $horizontal * $step, 200.0 + $vertical * $step), self::DISTANCE_IN_PIXELS);
    }

    /**
     * An image whose visible box is 100 pixels wide and high.
     */
    private function squareAt(float $left, float $top): PlacedImage
    {
        return new PlacedImage(0, 300, 300, $top, $left, $top + 100.0, $left + 100.0, 893.0, 1263.0);
    }
}
