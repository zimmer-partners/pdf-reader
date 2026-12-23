<?php

declare(strict_types=1);

namespace PdfReader\Tests\Unit\Layout;

use PdfReader\Layout\DigitWidths;
use PdfReader\Layout\TextFragment;
use PHPUnit\Framework\TestCase;

/** The fragments are those of page 426 of bl-afp-2027-2030 (pdftohtml 26.10). */
final class DigitWidthsTest extends TestCase
{
    public function testMeasuresTheMedianOfTheSingleNumbersOfTheSameStyle(): void
    {
        $digitWidths = DigitWidths::measure(
            [$this->fragment(31.0, 14.0), $this->fragment(25.0, 14.0), $this->fragment(31.0, 14.0), $this->fragment(37.0, 15.0, true)],
            [' 25.00', ' 0.70', ' 25.00', ' 210.66'],
        );

        self::assertEqualsWithDelta(31.0 / 5.0, $digitWidths->forFragment($this->fragment(159.0, 14.0)), 0.001);
        self::assertEqualsWithDelta(37.0 / 6.0, $digitWidths->forFragment($this->fragment(165.0, 15.0, true)), 0.001);
    }

    public function testKnowsNoWidthForAHeightAndWeightWithoutASingleNumber(): void
    {
        $digitWidths = DigitWidths::measure(
            [$this->fragment(31.0, 14.0), $this->fragment(181.0, 15.0), $this->fragment(159.0, 15.0)],
            [' 25.00', 'Instandsetzung Gebäude 2025-2028', ' 20.00  20.00  20.00  20.00'],
        );

        self::assertNull($digitWidths->forFragment($this->fragment(159.0, 15.0)));
        self::assertNull($digitWidths->forFragment($this->fragment(31.0, 14.0, true)));
    }

    public function testKnowsNoWidthForAFontSizeWithoutASingleNumber(): void
    {
        $digitWidths = DigitWidths::measure([$this->fragment(31.0, 14.0)], [' 25.00']);

        self::assertNull($digitWidths->forFragment($this->fragment(159.0, 14.0, fontSize: 12.0)));
    }

    public function testAnUprightDigitWithoutAWidthTellsNothing(): void
    {
        // de-skript-ulm, page 7: the stroke of a "not equal" sign, which pdftohtml writes as a "6" without a width.
        $digitWidths = DigitWidths::measure(
            [$this->fragment(0.0, 15.0), $this->fragment(0.0, 14.0), $this->fragment(0.0, 14.0), $this->fragment(31.0, 14.0)],
            ['6', '6', '6', ' 25.00'],
        );

        self::assertNull($digitWidths->forFragment($this->fragment(159.0, 15.0)));
        self::assertEqualsWithDelta(31.0 / 5.0, $digitWidths->forFragment($this->fragment(159.0, 14.0)), 0.001);
    }

    private function fragment(float $width, float $height, bool $bold = false, float $fontSize = 11.0): TextFragment
    {
        return new TextFragment('', false, false, 221.0, 100.0, 100.0 + $width, $height, $fontSize, $bold, false);
    }
}
