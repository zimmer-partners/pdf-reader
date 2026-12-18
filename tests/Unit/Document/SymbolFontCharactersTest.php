<?php

declare(strict_types=1);

namespace PdfReader\Tests\Unit\Document;

use PdfReader\Document\SymbolFontCharacters;
use PHPUnit\Framework\TestCase;

final class SymbolFontCharactersTest extends TestCase
{
    public function testASymbolBetweenTwoWordsLeavesOneSpace(): void
    {
        // 25.0711.01, page 32: a slide heading followed by a bullet line that ParagraphBuilder joined.
        self::assertSame(
            'Machbarkeitsstudie 2023 Anforderungen an den Erdbebensimulator',
            SymbolFontCharacters::removeFromText("Machbarkeitsstudie 2023 \u{F02D} Anforderungen an den Erdbebensimulator"),
        );
        self::assertSame('Pfeil nach rechts', SymbolFontCharacters::removeFromText("Pfeil\u{F0E0}nach rechts"));
    }

    public function testASymbolAtTheStartOrEndGoesWithItsSpaces(): void
    {
        self::assertSame('Der Erdbebensimulator soll', SymbolFontCharacters::removeFromText("\u{F0E0} Der Erdbebensimulator soll"));
        self::assertSame('Ende.', SymbolFontCharacters::removeFromText("Ende. \u{F0B7}\u{F076}"));
    }

    public function testEveryCharacterOfTheRangeGoes(): void
    {
        self::assertSame('a b c', SymbolFontCharacters::removeFromText("a \u{F000} b \u{F0FF} c"));
    }

    public function testOtherTextStaysAsItIs(): void
    {
        $text = "Ein Satz \u{E000}1\u{E001} – mit  zwei Leerzeichen, • Punkt und \u{EFFF}\u{F100}.";

        self::assertSame($text, SymbolFontCharacters::removeFromText($text));
    }
}
