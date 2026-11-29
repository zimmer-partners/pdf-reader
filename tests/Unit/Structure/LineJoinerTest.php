<?php

declare(strict_types=1);

namespace PdfReader\Tests\Unit\Structure;

use PdfReader\Structure\LineJoiner;
use PHPUnit\Framework\TestCase;

final class LineJoinerTest extends TestCase
{
    public function testJoinsWithASpace(): void
    {
        self::assertSame('Das ist ein Satz', (new LineJoiner())->join('Das ist', 'ein Satz'));
    }

    public function testClosesUpAWordHyphenatedAtTheLineEnd(): void
    {
        self::assertSame('Die Verwaltung arbeitet', (new LineJoiner())->join('Die Verwal-', 'tung arbeitet'));
    }

    public function testKeepsTheHyphenOfAnEnumeration(): void
    {
        self::assertSame('Bau- und Strassenlinien', (new LineJoiner())->join('Bau-', 'und Strassenlinien'));
    }

    public function testKeepsTheHyphenOfACompoundBeforeACapital(): void
    {
        self::assertSame('Basel-Stadt', (new LineJoiner())->join('Basel-', 'Stadt'));
    }

    public function testKeepsTheHyphenInsideADoi(): void
    {
        self::assertSame(
            'ETH Zürich, doi: 10.3929/ethz-b-000417933 – und darin zitierte Quellen.',
            (new LineJoiner())->join('ETH Zürich, doi: 10.3929/ethz-', 'b-000417933 – und darin zitierte Quellen.'),
        );
    }

    public function testKeepsTheHyphenInsideAWebAddress(): void
    {
        self::assertSame(
            'Siehe https://www.bs.ch/publikationen/erdbeben-vorsorge.pdf',
            (new LineJoiner())->join('Siehe https://www.bs.ch/publikationen/erdbeben-', 'vorsorge.pdf'),
        );
        self::assertSame('Siehe www.bs.ch/2024-05-bericht', (new LineJoiner())->join('Siehe www.bs.ch/2024-', '05-bericht'));
    }

    public function testAnAddressEarlierInTheLineDoesNotKeepTheHyphenOfAWord(): void
    {
        self::assertSame('Die Seite https://bs.ch zeigt die Verwaltung', (new LineJoiner())->join('Die Seite https://bs.ch zeigt die Verwal-', 'tung'));
    }
}
