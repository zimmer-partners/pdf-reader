<?php

declare(strict_types=1);

namespace PdfReader\Tests\Unit\Layout;

use PdfReader\Layout\TextFragment;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class TextFragmentTest extends TestCase
{
    #[DataProvider('widths')]
    public function testTellsAWidthThatIsFarTooSmallForTheLetters(string $text, float $width, float $height, bool $isFarTooNarrow): void
    {
        $fragment = new TextFragment($text, false, false, 100.0, 200.0, 200.0 + $width, $height, 12.0, false);

        self::assertSame($isFarTooNarrow, $fragment->isFarTooNarrow());
    }

    /**
     * @return iterable<string, array{string, float, float, bool}>
     */
    public static function widths(): iterable
    {
        yield 'no width' => ['Specific', 0.0, 14.0, true];
        yield 'no width and no height' => ['x', 0.0, 0.0, true];
        yield 'awesome-coverletter, page 1: the name of a glyph' => ['HOUSE-CHIMNEY', 11.0, 20.0, true];
        yield 'awesome-coverletter, page 1: the widest name of a glyph' => ['LINKEDIN', 9.0, 20.0, true];
        yield 'at the bound' => ['0123456789', 16.0, 20.0, false];
        yield 'letters of more than one byte count once' => ['ÄÖÜÄÖÜ', 11.0, 20.0, false];
        yield 'a word' => ['Specific', 45.0, 14.0, false];
    }

    public function testTellsAFragmentWithoutAWidth(): void
    {
        self::assertTrue(new TextFragment('x', false, false, 100.0, 200.0, 200.0, 14.0, 12.0, false)->hasNoWidth());
        self::assertFalse(new TextFragment('x', false, false, 100.0, 200.0, 201.0, 14.0, 12.0, false)->hasNoWidth());
    }
}
