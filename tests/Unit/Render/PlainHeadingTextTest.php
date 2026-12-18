<?php

declare(strict_types=1);

namespace PdfReader\Tests\Unit\Render;

use PdfReader\Render\PlainHeadingText;
use PHPUnit\Framework\TestCase;

final class PlainHeadingTextTest extends TestCase
{
    public function testRunsOfWhiteSpaceAndLineBreaksBecomeOneSpace(): void
    {
        self::assertSame('Eine lange Überschrift', PlainHeadingText::of("  Eine  lange\nÜberschrift \n"));
    }

    public function testATextOfNothingButWhiteSpaceIsEmpty(): void
    {
        self::assertSame('', PlainHeadingText::of(" \n "));
    }
}
