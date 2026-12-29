<?php

declare(strict_types=1);

namespace PdfReader\Tests\Unit\Render;

use PdfReader\Document\TextBlock;
use PdfReader\Render\HeadingOutline;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class HeadingOutlineTest extends TestCase
{
    /**
     * @param non-empty-list<int> $levels
     * @param non-empty-list<int> $expectedDepths
     */
    #[DataProvider('provideOutlines')]
    public function testAHeadingStandsOneLevelBelowItsAncestor(array $levels, array $expectedDepths): void
    {
        $outline = new HeadingOutline();

        self::assertSame($expectedDepths, array_map(static fn(int $level): int => $outline->levelOf(TextBlock::heading('A', $level, null)), $levels));
    }

    /**
     * @return iterable<string, array{non-empty-list<int>, non-empty-list<int>}>
     */
    public static function provideOutlines(): iterable
    {
        yield 'levels without a jump stay' => [[1, 2, 3, 2, 3, 1], [1, 2, 3, 2, 3, 1]];
        yield 'siblings after a jump have one depth' => [[1, 4, 4, 4], [1, 2, 2, 2]];
        yield 'a level between two others gets its own depth' => [[1, 4, 2, 4, 4], [1, 2, 2, 3, 3]];
        yield 'the first heading stands at the top, also a deep one' => [[3, 4, 4, 1], [1, 2, 2, 1]];
        yield 'a heading above the first one stands at the top too' => [[3, 2, 3], [1, 1, 2]];
    }
}
