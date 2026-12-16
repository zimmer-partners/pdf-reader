<?php

declare(strict_types=1);

namespace PdfReader\Tests\Unit\Structure;

use PdfReader\Document\FootnoteMarker;
use PdfReader\Document\InlineSpan;
use PdfReader\Document\InlineSpanKind;
use PdfReader\Layout\EmphasisPart;
use PdfReader\Layout\LayoutRun;
use PdfReader\Structure\CellEmphasis;
use PdfReader\Document\TableCell;
use PHPUnit\Framework\TestCase;

final class CellEmphasisTest extends TestCase
{
    /**
     * @param list<EmphasisPart> $parts
     */
    private function runOf(array $parts, bool $bold = false, bool $italic = false): LayoutRun
    {
        return new LayoutRun(implode('', array_map(static fn(EmphasisPart $part): string => $part->text, $parts)), 0.0, 10.0, $bold, $italic, parts: $parts);
    }

    public function testABulletThatIsNotBoldIsNeverTheEdgeOfARange(): void
    {
        $spans = CellEmphasis::spansOf($this->runOf([new EmphasisPart('• '), new EmphasisPart('Das neue', true)]));

        self::assertEquals([new InlineSpan(2, 10, InlineSpanKind::Bold)], $spans);
    }

    public function testBoldInTheMiddleAndNeutralPartsInsideTheRange(): void
    {
        $spans = CellEmphasis::spansOf($this->runOf([new EmphasisPart('ab '), new EmphasisPart('Das', true), new EmphasisPart(' '), new EmphasisPart('neue', true), new EmphasisPart(' cd')]));

        self::assertEquals([new InlineSpan(3, 11, InlineSpanKind::Bold)], $spans);
    }

    public function testItalicPartlyOverBoldIsCutAtTheEdgeOfBold(): void
    {
        $spans = CellEmphasis::spansOf($this->runOf([new EmphasisPart('aa', true), new EmphasisPart('bb', true, true), new EmphasisPart('cc', false, true)]));

        self::assertEquals([
            new InlineSpan(0, 4, InlineSpanKind::Bold),
            new InlineSpan(2, 4, InlineSpanKind::Italic),
            new InlineSpan(4, 6, InlineSpanKind::Italic),
        ], $spans);
    }

    public function testAFootnotePlaceholderDoesNotMakeAPartNonNeutral(): void
    {
        $spans = CellEmphasis::spansOf($this->runOf([new EmphasisPart('Total', true), new EmphasisPart(FootnoteMarker::encode(1)), new EmphasisPart(' x')]));

        self::assertEquals([new InlineSpan(0, 5, InlineSpanKind::Bold)], $spans);
        self::assertSame([], CellEmphasis::spansOf($this->runOf([new EmphasisPart(FootnoteMarker::encode(1), true), new EmphasisPart(' x')])));
    }

    public function testAWholeBoldCellHasNoBoldSpanAndARunWithoutPartsHasNone(): void
    {
        $partsAllBold = [new EmphasisPart('a', true), new EmphasisPart('b', true, true)];

        self::assertEquals([new InlineSpan(1, 2, InlineSpanKind::Italic)], CellEmphasis::spansOf($this->runOf($partsAllBold, bold: true)));
        self::assertSame([], CellEmphasis::spansOf(new LayoutRun('abc', 0.0, 1.0, true)));
    }

    public function testNoLettersOrDigitsMeansNoSpan(): void
    {
        self::assertSame([], CellEmphasis::spansOf($this->runOf([new EmphasisPart('•', true), new EmphasisPart(' – ')])));
    }

    public function testASpanOverTextThatTheCellDropsNeverMakesTheCellInvalid(): void
    {
        $run = $this->runOf([new EmphasisPart('X'), new EmphasisPart('A ', true), new EmphasisPart("\u{F0B7}")]);

        $cell = new TableCell($run->text, spans: CellEmphasis::spansOf($run));

        self::assertSame('XA', $cell->text);
        self::assertEquals([new InlineSpan(1, 2, InlineSpanKind::Bold)], $cell->spans);
    }
}
