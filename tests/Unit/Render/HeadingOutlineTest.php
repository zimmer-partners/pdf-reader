<?php

declare(strict_types=1);

namespace PdfReader\Tests\Unit\Render;

use PdfReader\Document\TextBlock;
use PdfReader\Render\HeadingOutline;
use PHPUnit\Framework\TestCase;

final class HeadingOutlineTest extends TestCase
{
    public function testTheLevelIsAtMostOneDeeperThanTheHeadingBefore(): void
    {
        $outline = new HeadingOutline(1);

        self::assertSame(1, $outline->levelOf(TextBlock::heading('A', 3, null)));
        self::assertSame(2, $outline->levelOf(TextBlock::heading('B', 4, null)));
        self::assertSame(1, $outline->levelOf(TextBlock::heading('C', 1, null)));
    }

    public function testTheLevelNeverFallsBelowTheLowestLevel(): void
    {
        $outline = new HeadingOutline(2);

        self::assertSame(2, $outline->levelOf(TextBlock::heading('A', 1, null)));
    }
}
