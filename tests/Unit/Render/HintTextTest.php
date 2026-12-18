<?php

declare(strict_types=1);

namespace PdfReader\Tests\Unit\Render;

use InvalidArgumentException;
use PdfReader\Document\TextBlock;
use PdfReader\Render\HintText;
use PdfReader\Render\Labels;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class HintTextTest extends TestCase
{
    #[DataProvider('provideHints')]
    public function testDescribesAHintAtFiguresOrGraphics(TextBlock $hint, string $expected): void
    {
        self::assertSame($expected, HintText::describe($hint, new Labels()));
    }

    /**
     * @return iterable<string, array{TextBlock, string}>
     */
    public static function provideHints(): iterable
    {
        yield 'one figure' => [TextBlock::figureHint(17, 1), 'Abbildung im PDF, Seite 17'];
        yield 'three figures' => [TextBlock::figureHint(17, 3), '3 Abbildungen im PDF, Seite 17'];
        yield 'twelve figures are counted' => [TextBlock::figureHint(2, 12), '12 Abbildungen im PDF, Seite 2'];
        yield 'thirteen figures are not counted' => [TextBlock::figureHint(2, 13), 'Abbildungen im PDF, Seite 2'];
        yield 'one graphic' => [TextBlock::graphicHint(31, 1), 'Grafik im PDF, Seite 31'];
        yield 'two graphics' => [TextBlock::graphicHint(31, 2), '2 Grafiken im PDF, Seite 31'];
        yield 'many graphics' => [TextBlock::graphicHint(31, 40), 'Grafiken im PDF, Seite 31'];
    }

    public function testDescribesAHintWithTheWordsOfOtherLabels(): void
    {
        self::assertSame('3 Graphics in PDF, page 31', HintText::describe(TextBlock::graphicHint(31, 3), Labels::english()));
        self::assertSame('Figure in PDF, page 2', HintText::describe(TextBlock::figureHint(2, 1), Labels::english()));
    }

    public function testRefusesABlockThatIsNoHint(): void
    {
        $this->expectException(InvalidArgumentException::class);

        HintText::describe(TextBlock::paragraph('Text'), new Labels());
    }
}
