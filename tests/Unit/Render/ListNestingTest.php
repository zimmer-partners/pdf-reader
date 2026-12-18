<?php

declare(strict_types=1);

namespace PdfReader\Tests\Unit\Render;

use PdfReader\Render\ListNesting;
use PHPUnit\Framework\TestCase;

final class ListNestingTest extends TestCase
{
    public function testTheFirstItemOpensAList(): void
    {
        $nesting = ListNesting::none()->afterItemOfLevel(1);

        self::assertTrue($nesting->hasOpenedList);
        self::assertSame([1], $nesting->openLevels);
    }

    public function testADeeperItemOpensOneListEvenWhenItJumpsSeveralLevels(): void
    {
        $nesting = ListNesting::none()->afterItemOfLevel(1)->afterItemOfLevel(4);

        self::assertTrue($nesting->hasOpenedList);
        self::assertSame([1, 4], $nesting->openLevels);
    }

    public function testAnItemOfTheSameLevelContinuesTheList(): void
    {
        $nesting = ListNesting::none()->afterItemOfLevel(1)->afterItemOfLevel(1);

        self::assertFalse($nesting->hasOpenedList);
        self::assertSame(0, $nesting->closedListCount);
        self::assertSame([1], $nesting->openLevels);
    }

    public function testAHigherItemClosesTheListsBelowItsLevel(): void
    {
        $nesting = ListNesting::none()->afterItemOfLevel(1)->afterItemOfLevel(2)->afterItemOfLevel(3)->afterItemOfLevel(1);

        self::assertFalse($nesting->hasOpenedList);
        self::assertSame(2, $nesting->closedListCount);
        self::assertSame([1], $nesting->openLevels);
    }

    public function testAnItemShallowerThanItsListButNotThanTheListAboveStaysInItsList(): void
    {
        $nesting = ListNesting::none()->afterItemOfLevel(1)->afterItemOfLevel(3)->afterItemOfLevel(2);

        self::assertSame(0, $nesting->closedListCount);
        self::assertSame([1, 2], $nesting->openLevels);
    }

    public function testTheFirstListIsNeverClosed(): void
    {
        $nesting = ListNesting::none()->afterItemOfLevel(3)->afterItemOfLevel(1);

        self::assertSame(0, $nesting->closedListCount);
        self::assertSame([1], $nesting->openLevels);
    }
}
