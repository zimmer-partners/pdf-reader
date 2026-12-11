<?php

declare(strict_types=1);

namespace PdfReader\Tests\Unit\Layout;

use PdfReader\Layout\RepeatedRowPositions;
use PdfReader\Layout\TextFragment;
use PHPUnit\Framework\TestCase;

final class RepeatedRowPositionsTest extends TestCase
{
    public function testARowWhoseTextWithoutDigitsStandsAtTheSameHeightOnThreePagesIsRepeating(): void
    {
        $rowsOfPage = [
            [[$this->row('1 Geschäftsbericht 2025', top: 1200.0)]],
            [[$this->row('2 Geschäftsbericht 2025', top: 1201.0)]],
            [[$this->row('3 GESCHÄFTSBERICHT 2025', top: 1200.0)]],
        ];

        $positions = RepeatedRowPositions::ofPages($rowsOfPage);

        self::assertTrue($positions->isRepeating($rowsOfPage[0][0]));
    }

    public function testTheSameTextOnTwoPagesOnlyIsNotRepeating(): void
    {
        $rowsOfPage = [
            [[$this->row('Anmerkung', top: 700.0)]],
            [[$this->row('Anmerkung', top: 700.0)]],
            [[$this->row('Etwas anderes', top: 700.0)]],
        ];

        self::assertFalse(RepeatedRowPositions::ofPages($rowsOfPage)->isRepeating($rowsOfPage[0][0]));
    }

    public function testTheSameTextAtOtherHeightsIsNotRepeating(): void
    {
        $rowsOfPage = [
            [[$this->row('Anmerkung', top: 700.0)]],
            [[$this->row('Anmerkung', top: 800.0)]],
            [[$this->row('Anmerkung', top: 900.0)]],
        ];

        self::assertFalse(RepeatedRowPositions::ofPages($rowsOfPage)->isRepeating($rowsOfPage[0][0]));
    }

    public function testTwoRowsOfOnePageCountOnce(): void
    {
        $rowsOfPage = [
            [[$this->row('Anmerkung', top: 700.0)], [$this->row('Anmerkung', top: 701.0)]],
            [[$this->row('Anmerkung', top: 700.0)]],
        ];

        self::assertFalse(RepeatedRowPositions::ofPages($rowsOfPage)->isRepeating($rowsOfPage[0][0]));
    }

    private function row(string $text, float $top): TextFragment
    {
        return new TextFragment($text, false, false, $top, 100.0, 400.0, 12.0, 10.0, false);
    }
}
