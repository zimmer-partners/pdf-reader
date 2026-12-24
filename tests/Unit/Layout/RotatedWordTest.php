<?php

declare(strict_types=1);

namespace PdfReader\Tests\Unit\Layout;

use PdfReader\Layout\RotatedWord;
use PdfReader\Layout\TextDirection;
use PHPUnit\Framework\TestCase;

final class RotatedWordTest extends TestCase
{
    public function testJoinsTheWordsOfEachLineInTheirOrder(): void
    {
        // The words of a page that was turned stand in no fixed order, so those of a line can stand apart.
        $words = [self::word('Print', 4), self::word('See', 1), self::word('or', 4), self::word('page', 1), self::word('type.', 4)];

        self::assertSame(['Print or type.', 'See page'], RotatedWord::textsOfLines($words));
    }

    public function testNoWordsAreNoLines(): void
    {
        self::assertSame([], RotatedWord::textsOfLines([]));
    }

    private static function word(string $text, int $lineIndex): RotatedWord
    {
        return new RotatedWord($text, 40.0, 270.0, 52.0, 310.0, TextDirection::QuarterTurnLeft, $lineIndex, null);
    }
}
