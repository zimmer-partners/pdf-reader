<?php

declare(strict_types=1);

namespace PdfReader\Tests\Unit\Structure;

use PdfReader\Structure\AnchorGenerator;
use PHPUnit\Framework\TestCase;

final class AnchorGeneratorTest extends TestCase
{
    public function testNumberedHeadingsGetTheirNumber(): void
    {
        $anchors = new AnchorGenerator();

        self::assertSame('section-2-2-1', $anchors->anchorFor('2.2.1 Stellenwert und Ziel'));
        self::assertSame('section-1', $anchors->anchorFor('1. Begehren'));
    }

    public function testUnnumberedHeadingsGetASlugWithTransliteratedUmlauts(): void
    {
        self::assertSame('section-pruefungen-und-massnahmen', (new AnchorGenerator())->anchorFor('Prüfungen und Maßnahmen'));
    }

    public function testDuplicatesGetANumberedSuffix(): void
    {
        $anchors = new AnchorGenerator();

        self::assertSame('section-antrag', $anchors->anchorFor('Antrag'));
        self::assertSame('section-antrag-2', $anchors->anchorFor('Antrag'));
        self::assertSame('section-antrag-3', $anchors->anchorFor('Antrag'));
    }

    public function testAHeadingWithoutLettersStillGetsAnAnchor(): void
    {
        self::assertSame('section-untitled', (new AnchorGenerator())->anchorFor('***'));
    }
}
