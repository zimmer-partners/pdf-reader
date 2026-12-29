<?php

declare(strict_types=1);

namespace PdfReader\Tests\Unit\Layout;

use PdfReader\Layout\PathSegments;
use PHPUnit\Framework\TestCase;

/**
 * Path data as pdftocairo writes it: after the Z of a subpath stands a lone move-to, which is no subpath of its own.
 */
final class PathSegmentsTest extends TestCase
{
    public function testLeavesNothingOutOfAPathOfStraightSubpaths(): void
    {
        self::assertSame(
            ['subpaths' => 2, 'leftOut' => 0],
            $this->countSubpaths('M 0 0 L 10 0 L 10 1 L 0 1 Z M 0 0 M 0 5 L 10 5 L 10 6 L 0 6 Z M 0 5 '),
        );
    }

    public function testCountsASubpathWithACurveAsLeftOut(): void
    {
        self::assertSame(
            ['subpaths' => 1, 'leftOut' => 1],
            $this->countSubpaths('M 0 0 L 10 0 L 10 1 L 0 1 Z M 20 0 C 25 0 30 5 30 10 L 20 10 Z M 20 0 '),
        );
    }

    public function testCountsEveryLeftOutSubpathWhereverItStands(): void
    {
        self::assertSame(
            ['subpaths' => 1, 'leftOut' => 2],
            $this->countSubpaths('M 20 0 C 25 0 30 5 30 10 Z M 0 0 L 10 0 L 10 1 L 0 1 Z M 40 0 Q 45 0 50 10 Z'),
        );
    }

    public function testCountsASubpathOfTooManyPointsAsLeftOut(): void
    {
        $thousandLines = implode(' ', array_map(static fn(int $x): string => 'L ' . $x . ' 0', range(1, 1000)));

        self::assertSame(['subpaths' => 0, 'leftOut' => 1], $this->countSubpaths('M 0 0 ' . $thousandLines));
    }

    public function testAPathWithAnUnknownCommandGivesNothingAndLeavesNothingOut(): void
    {
        self::assertSame(['subpaths' => 0, 'leftOut' => 0], $this->countSubpaths('M 0 0 A 5 5 0 0 1 10 10 '));
    }

    public function testACurveThatRunsStraightIsASegmentWhenAskedFor(): void
    {
        $straight = 'M 0 0 C 0 0 5 0 10 0 C 10 0 10 5 10 10 L 0 10 Z ';

        self::assertSame(['subpaths' => 0, 'leftOut' => 1], $this->countSubpaths($straight));
        self::assertSame(['subpaths' => 1, 'leftOut' => 0], $this->countSubpaths($straight, shouldTakeStraightCurvesAsLines: true));
        self::assertSame([[0.0, 0.0], [10.0, 0.0], [10.0, 10.0], [0.0, 10.0]], PathSegments::of($straight, true)->current()['points']);
    }

    public function testABentCurveLeavesItsSubpathOutAlsoThen(): void
    {
        foreach (['C 0 3 10 0 10 0', 'C 0 0 10 3 10 0', 'C 0 3 0 3 0 0', 'Q 5 0 10 0'] as $curve) {
            self::assertSame(['subpaths' => 1, 'leftOut' => 1], $this->countSubpaths('M 0 0 ' . $curve . ' L 0 10 Z M 0 0 L 10 0 ', shouldTakeStraightCurvesAsLines: true), $curve);
        }
    }

    public function testACurveThatAnotherCommandCutsOffIsForgotten(): void
    {
        $subpaths = iterator_to_array(PathSegments::of('M 0 0 C 5 0 L 10 0 C 20 0 30 0 40 0', shouldTakeStraightCurvesAsLines: true));

        self::assertSame([[0.0, 0.0], [10.0, 0.0], [40.0, 0.0]], $subpaths[0]['points']);
    }

    public function testACurveWithoutAStartIsLeftOut(): void
    {
        self::assertSame(['subpaths' => 0, 'leftOut' => 1], $this->countSubpaths('C 0 0 5 0 10 0 L 10 10', shouldTakeStraightCurvesAsLines: true));
    }

    /**
     * @return array{subpaths: int, leftOut: int}
     */
    private function countSubpaths(string $pathData, bool $shouldTakeStraightCurvesAsLines = false): array
    {
        $subpaths = PathSegments::of($pathData, $shouldTakeStraightCurvesAsLines);
        $subpathCount = iterator_count($subpaths);

        return ['subpaths' => $subpathCount, 'leftOut' => $subpaths->getReturn()];
    }
}
