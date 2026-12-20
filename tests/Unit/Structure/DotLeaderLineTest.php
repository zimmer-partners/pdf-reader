<?php

declare(strict_types=1);

namespace PdfReader\Tests\Unit\Structure;

use PdfReader\Structure\DotLeaderLine;
use PHPUnit\Framework\TestCase;

final class DotLeaderLineTest extends TestCase
{
    public function testReadsThePageNumberBehindTheLeader(): void
    {
        self::assertSame('12', DotLeaderLine::pageNumberOf('Einleitung ........ 12'));
    }

    public function testReadsNoPageNumberOfALineWithoutLeader(): void
    {
        self::assertNull(DotLeaderLine::pageNumberOf('Einleitung'));
    }

    public function testKeepsTheTitleWithoutLeaderAndPage(): void
    {
        self::assertTrue(DotLeaderLine::isEntry('1.2 Ziele .. 7 '));
        self::assertSame('1.2 Ziele', DotLeaderLine::withoutLeaderAndPage('1.2 Ziele .. 7 '));
    }
}
