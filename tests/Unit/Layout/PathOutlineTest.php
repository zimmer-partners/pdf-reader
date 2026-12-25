<?php

declare(strict_types=1);

namespace PdfReader\Tests\Unit\Layout;

use PdfReader\Layout\PathOutline;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Path data as pdftocairo writes it: after the Z of a subpath stands a lone move-to, which is no subpath of its own.
 */
final class PathOutlineTest extends TestCase
{
    private const float DELTA = 0.001;

    public function testARectangleFillsItsBox(): void
    {
        self::assertEqualsWithDelta(1.0, PathOutline::shareOfBoxFilled('M 10 10 L 50 10 L 50 30 L 10 30 Z M 10 10 '), self::DELTA);
    }

    public function testATriangleFillsHalfOfItsBox(): void
    {
        self::assertEqualsWithDelta(0.5, PathOutline::shareOfBoxFilled('M 0 0 L 40 0 L 0 30 Z '), self::DELTA);
    }

    public function testTheDirectionOfTheOutlineDoesNotMatter(): void
    {
        self::assertEqualsWithDelta(1.0, PathOutline::shareOfBoxFilled('M 10 10 L 10 30 L 50 30 L 50 10 Z M 10 10 '), self::DELTA);
    }

    public function testARectangleWithRoundedCornersStillFillsItsBox(): void
    {
        $roundedRectangle = 'M 3 0 L 97 0 C 98.66 0 100 1.34 100 3 L 100 37 C 100 38.66 98.66 40 97 40 '
            . 'L 3 40 C 1.34 40 0 38.66 0 37 L 0 3 C 0 1.34 1.34 0 3 0 Z M 3 0 ';

        self::assertGreaterThanOrEqual(0.95, PathOutline::shareOfBoxFilled($roundedRectangle));
    }

    public function testAnEllipseDoesNot(): void
    {
        $ellipse = 'M 100 20 C 100 31.05 77.61 40 50 40 C 22.39 40 0 31.05 0 20 '
            . 'C 0 8.95 22.39 0 50 0 C 77.61 0 100 8.95 100 20 Z M 100 20 ';

        self::assertLessThan(0.95, PathOutline::shareOfBoxFilled($ellipse));
    }

    public function testOfSeveralSubpathsTheLargestCounts(): void
    {
        self::assertEqualsWithDelta(
            0.5,
            PathOutline::shareOfBoxFilled('M 0 0 L 20 0 L 20 30 L 0 30 Z M 0 0 M 20 0 L 40 0 L 40 30 L 20 30 Z M 20 0 '),
            self::DELTA,
        );
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function providePathDataThatIsNoOutline(): iterable
    {
        yield 'no path data' => [''];
        yield 'a lone point' => ['M 5 5 '];
        yield 'points on one line' => ['M 0 0 L 10 0 L 20 0 Z '];
        yield 'an arc' => ['M 0 0 A 5 5 0 0 1 10 10 '];
        yield 'an unknown command after an outline' => ['M 0 0 L 10 0 L 10 10 H 0 Z '];
    }

    #[DataProvider('providePathDataThatIsNoOutline')]
    public function testPathDataThatIsNoOutlineFillsNothing(string $pathData): void
    {
        self::assertSame(0.0, PathOutline::shareOfBoxFilled($pathData));
    }
}
