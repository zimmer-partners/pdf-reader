<?php

declare(strict_types=1);

namespace PdfReader\Tests\Unit\Layout;

use PdfReader\Layout\FontColour;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The colour of a font as its letters appear on white paper, from the attributes of its fontspec.
 */
final class FontColourTest extends TestCase
{
    /**
     * @return iterable<string, array{?string, string, string}> the colour that appears, the colour and the opacity as written
     */
    public static function provideColoursWithAnOpacity(): iterable
    {
        yield 'invoice: nearly transparent black' => ['#eeeeee', '#000000', '0.066667'];
        yield 'half transparent red' => ['#ff8080', '#ff0000', '0.5'];
        yield 'capital letters' => ['#ff8080', '#FF0000', '0.5'];
        yield 'fully opaque' => ['#336699', '#336699', '1'];
        yield 'fully transparent' => ['#ffffff', '#000000', '0'];
        yield 'white stays white' => ['#ffffff', '#ffffff', '0.3'];
        yield 'above 1' => ['#336699', '#336699', '1.5'];
        yield 'below 0' => ['#336699', '#336699', '-0.5'];
        yield 'no number' => ['#336699', '#336699', 'half'];
        yield 'a number with a sign behind it' => ['#336699', '#336699', '0.5%'];
        yield 'a colour in another notation' => [null, 'black', '0.5'];
    }

    #[DataProvider('provideColoursWithAnOpacity')]
    public function testMixesTheColourWithWhiteByItsOpacity(?string $expectedColour, string $colour, string $opacity): void
    {
        self::assertSame($expectedColour, FontColour::onWhitePaper($colour, $opacity));
    }

    public function testAFontWithoutAnOpacityKeepsItsColour(): void
    {
        self::assertSame('#d5d5d5', FontColour::onWhitePaper('#d5d5d5', ''));
    }

    public function testAFontWithoutAColourHasNone(): void
    {
        self::assertNull(FontColour::onWhitePaper('', '0.5'));
    }
}
