<?php

declare(strict_types=1);

namespace PdfReader\Tests\Unit\Corpus;

use PdfReader\Corpus\TextCellMeasure;
use PdfReader\Corpus\TextCellReference;
use PHPUnit\Framework\TestCase;

final class TextCellMeasureTest extends TestCase
{
    public function testATableWithTheShapeAndTheCellsOfTheReferenceIsRight(): void
    {
        $score = (new TextCellMeasure())->score($this->synopsis(), [[
            ['Geltendes Recht', 'Version Ratschlag'],
            ['', '1 Der Kanton kann auf der Grundlage'],
            ['2 Handelt es sich', '2 Handelt es sich bei der'],
        ]]);

        self::assertTrue($score->isRight);
        self::assertTrue($score->isTableFound);
        self::assertTrue($score->isShapeRight);
        self::assertSame(6, $score->rightCells);
        self::assertSame(6, $score->totalCells);
        self::assertSame('3x2 cells 6/6', $score->measured);
    }

    public function testGluedCellsAreWrongAndCounted(): void
    {
        $score = (new TextCellMeasure())->score($this->synopsis(), [[
            ['Geltendes Recht', 'Version Ratschlag'],
            ['1 Der Kanton kann auf der Grundlage', ''],
            ['2 Handelt es sich', '2 Handelt es sich bei der'],
        ]]);

        self::assertFalse($score->isRight);
        self::assertTrue($score->isShapeRight);
        self::assertSame(4, $score->rightCells);
        self::assertSame('3x2 cells 4/6', $score->measured);
    }

    public function testAnotherShapeIsWrongEvenWhenTheCellsStartRight(): void
    {
        $score = (new TextCellMeasure())->score($this->synopsis(), [[
            ['Geltendes Recht Version Ratschlag'],
            ['1 Der Kanton kann auf der Grundlage'],
            ['2 Handelt es sich 2 Handelt es sich bei der'],
        ]]);

        self::assertFalse($score->isRight);
        self::assertTrue($score->isTableFound);
        self::assertFalse($score->isShapeRight);
        self::assertSame('3x1 cells 2/6', $score->measured);
    }

    public function testTheTableOfTheReferenceIsTheOneWithMostOfItsCells(): void
    {
        $score = (new TextCellMeasure())->score($this->synopsis(), [
            [['Geltendes Recht', 'Version Ratschlag'], ['x', 'y']],
            [['Geltendes Recht', 'Version Ratschlag'], ['', '1 Der Kanton kann'], ['2 Handelt es sich', '2 Handelt es sich']],
        ]);

        self::assertTrue($score->isRight);
    }

    public function testNoTableWithACellOfTheReferenceMeansNoTableFound(): void
    {
        $score = (new TextCellMeasure())->score($this->synopsis(), [[['Aktiven', '2025'], ['Flüssige Mittel', '12']]]);

        self::assertFalse($score->isRight);
        self::assertFalse($score->isTableFound);
        self::assertSame('no table', $score->measured);
    }

    public function testFootnoteMarkersAndWhitespaceDoNotMatter(): void
    {
        $reference = new TextCellReference('doc', 1, 1, 1, [['Der Reingewinn aus']], '1x1', '');

        $score = (new TextCellMeasure())->score($reference, [[["  Der \n Reingewinn  aus Patenten{^3}"]]]);

        self::assertTrue($score->isRight);
    }

    public function testAnEmptyCellOfTheReferenceMustBeEmpty(): void
    {
        $reference = new TextCellReference('doc', 1, 1, 2, [['Ein Fonds', '']], '1x2', '');
        $measure = new TextCellMeasure();

        self::assertTrue($measure->score($reference, [[['Ein Fonds für', '']]])->isRight);
        self::assertFalse($measure->score($reference, [[['Ein Fonds für', 'Zwei Fonds']]])->isRight);
    }

    public function testAPageWithoutATableIsRightWhenNoTableCellStartsWithTheAnchors(): void
    {
        $reference = new TextCellReference('doc', 1, null, null, [['Viele hier', 'ANHANG: PROJEKTE']], 'no table', '');
        $measure = new TextCellMeasure();

        $right = $measure->score($reference, [[['Datum', '2025']]]);
        $wrong = $measure->score($reference, [[['ANHANG: PROJEKTE Viele hier auszugsweise', '']]]);

        self::assertTrue($right->isRight);
        self::assertSame('no table', $right->measured);
        self::assertFalse($wrong->isRight);
        self::assertSame('table found', $wrong->measured);
        self::assertFalse($wrong->isTableFound);
    }

    private function synopsis(): TextCellReference
    {
        return new TextCellReference('doc', 1, 3, 2, [
            ['Geltendes Recht', 'Version Ratschlag'],
            ['', '1 Der Kanton'],
            ['2 Handelt es', '2 Handelt es'],
        ], '3x2', '');
    }
}
