<?php

declare(strict_types=1);

namespace PdfReader\Tests\Unit\Corpus;

use PdfReader\Corpus\ReferenceTable;
use PdfReader\Corpus\TableMeasure;
use PHPUnit\Framework\TestCase;

final class TableMeasureTest extends TestCase
{
    private const HEADER = ['In Mio. Franken', '2025 Rechnung', '2026 Budget'];
    private const ABSCHREIBUNGEN = ['Abschreibungen', '-251.2', '-238.5'];
    private const FINANZAUFWAND = ['Finanzaufwand', '-212.9', '-130.2'];
    private const FINANZERTRAG = ['Finanzertrag', '573.3', '411.3'];

    public function testAnIdenticalTableIsFoundWithItsShapeAndAllRowsExact(): void
    {
        $rows = [self::HEADER, self::ABSCHREIBUNGEN, self::FINANZAUFWAND, self::FINANZERTRAG];

        $score = (new TableMeasure())->score(self::reference($rows), [$rows], 'text');

        self::assertTrue($score->found);
        self::assertTrue($score->shapeMatches);
        self::assertSame(4, $score->exactRowCount);
        self::assertSame(4, $score->referenceRowCount);
        self::assertSame([], $score->missingNumbers);
    }

    public function testEmptyRowsAndColumnsDoNotCount(): void
    {
        $reference = [self::HEADER, self::ABSCHREIBUNGEN];
        $output = [['', ...self::HEADER, ''], ['', '', '', '', ''], ['', ...self::ABSCHREIBUNGEN, '']];

        $score = (new TableMeasure())->score(self::reference($reference), [$output], '');

        self::assertTrue($score->shapeMatches);
        self::assertSame(2, $score->exactRowCount);
    }

    public function testTakesTheTableThatSharesTheMostCells(): void
    {
        $reference = [self::HEADER, self::ABSCHREIBUNGEN, self::FINANZAUFWAND];
        $other = [['Personalaufwand', '-1’234.5', '-1’240.0']];
        $split = [self::HEADER, self::ABSCHREIBUNGEN, ['Finanzaufwand', '-212.9 -130.2', '']];

        $score = (new TableMeasure())->score(self::reference($reference), [$other, $split], '');

        self::assertTrue($score->found);
        self::assertTrue($score->shapeMatches);
        self::assertSame(2, $score->exactRowCount, 'the row whose values are glued is not exact');
    }

    public function testATableSharingLessThanHalfOfTheCellsIsNotFound(): void
    {
        $reference = [self::HEADER, self::ABSCHREIBUNGEN, self::FINANZAUFWAND, self::FINANZERTRAG];

        $score = (new TableMeasure())->score(self::reference($reference), [[self::ABSCHREIBUNGEN]], '');

        self::assertFalse($score->found);
        self::assertFalse($score->shapeMatches);
        self::assertSame(0, $score->exactRowCount);
    }

    public function testAShiftedRowBreaksTheShapeAndEveryRowOfTheTable(): void
    {
        $reference = [self::HEADER, self::ABSCHREIBUNGEN, self::FINANZAUFWAND];
        $output = [self::HEADER, ['', ...self::ABSCHREIBUNGEN], [...self::FINANZAUFWAND, '']];

        $score = (new TableMeasure())->score(self::reference($reference), [$output], '');

        self::assertTrue($score->found);
        self::assertFalse($score->shapeMatches);
        self::assertSame(0, $score->exactRowCount, 'trimming keeps the columns of the shifted row, so no row has the reference width');
    }

    public function testRowsAreMatchedInOrder(): void
    {
        $reference = [self::ABSCHREIBUNGEN, self::FINANZAUFWAND, self::FINANZERTRAG];
        $output = [self::FINANZERTRAG, self::ABSCHREIBUNGEN, self::FINANZAUFWAND];

        self::assertSame(2, (new TableMeasure())->score(self::reference($reference), [$output], '')->exactRowCount);
    }

    public function testListsTheNumbersThatAreNowhereInTheDocument(): void
    {
        $reference = [self::ABSCHREIBUNGEN, ['Wachstum', '–45 587', '3’386.0']];

        $score = (new TableMeasure())->score(self::reference($reference), [], 'Abschreibungen -251.2 im Text, 45 587 auch');

        self::assertSame(['238.5', '3’386.0'], $score->missingNumbers);
    }

    public function testADocumentWithoutTablesFindsNothing(): void
    {
        $score = (new TableMeasure())->score(self::reference([self::ABSCHREIBUNGEN]), [], '');

        self::assertFalse($score->found);
        self::assertSame(1, $score->referenceRowCount);
    }

    /**
     * @param list<list<string>> $rows
     */
    private static function reference(array $rows): ReferenceTable
    {
        return new ReferenceTable('fkom-eckwerte', 'bs-fkom-budget-2027', 7, 1, '', $rows);
    }
}
