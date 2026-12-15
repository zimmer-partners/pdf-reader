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

    public function testTheNumberOfAFootnoteMarkerIsNoPartOfTheCell(): void
    {
        // The number of a marker counts the footnotes through the whole document; the reference holds the printed one.
        $reference = [['Projekte «design»{^1}', '42'], ['Bauvolumen', '-{^2}']];
        $output = [['Projekte «design»{^32}', '42'], ['Bauvolumen', '-{^33}']];

        $score = (new TableMeasure())->score(self::reference($reference), [$output], '');

        self::assertSame(2, $score->exactRowCount);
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
        $score = (new TableMeasure())->score(self::reference([self::ABSCHREIBUNGEN, ['', '']]), [], '');

        self::assertFalse($score->found);
        self::assertSame(1, $score->referenceRowCount, 'the empty row does not count');
    }

    public function testATableSharingExactlyHalfOfTheCellsIsFound(): void
    {
        $reference = [self::HEADER, self::ABSCHREIBUNGEN, self::FINANZAUFWAND, self::FINANZERTRAG];

        $score = (new TableMeasure())->score(self::reference($reference), [[self::HEADER, self::ABSCHREIBUNGEN]], '');

        self::assertTrue($score->found, '6 of 12 cells');
    }

    public function testATableSharingJustUnderHalfOfTheCellsIsNotFound(): void
    {
        $reference = [self::HEADER, self::ABSCHREIBUNGEN, self::FINANZAUFWAND, self::FINANZERTRAG];

        $score = (new TableMeasure())->score(self::reference($reference), [[self::HEADER, ['Abschreibungen', '-251.2']]], '');

        self::assertFalse($score->found, '5 of 12 cells');
    }

    public function testACellValueIsSharedAsOftenAsTheCandidateHoldsIt(): void
    {
        $reference = [['Abschreibungen', '0.0'], ['Finanzaufwand', '0.0'], ['Finanzertrag', '0.0'], ['Personalaufwand', '0.0']];

        $score = (new TableMeasure())->score(self::reference($reference), [[['0.0', 'Kennzahl']]], '');

        self::assertFalse($score->found, 'one "0.0" in the candidate shares 1 of 8 cells, not 4');
    }

    public function testOfTwoCandidatesWithTheSameSharedCellsTheFirstIsChosen(): void
    {
        $reference = [self::HEADER, self::ABSCHREIBUNGEN];
        $sameShape = [self::HEADER, ['x', 'y', 'z']];
        $otherShape = [self::ABSCHREIBUNGEN];

        $first = (new TableMeasure())->score(self::reference($reference), [$sameShape, $otherShape], '');
        $swapped = (new TableMeasure())->score(self::reference($reference), [$otherShape, $sameShape], '');

        self::assertTrue($first->shapeMatches);
        self::assertFalse($swapped->shapeMatches);
    }

    public function testANumberIsFoundBeforeASentencePeriodAndAtTheStartOfTheText(): void
    {
        $reference = [['Abschreibungen', '238.5', '2027']];

        $score = (new TableMeasure())->score(self::reference($reference), [], "2027 steigt. Wert 238.5.\nEnde 2025,2027");

        self::assertSame([], $score->missingNumbers);
    }

    public function testANumberWithOtherDigitsAroundItIsMissing(): void
    {
        $reference = [['Wachstum', '–45 587', '2027', '4.5']];

        $score = (new TableMeasure())->score(self::reference($reference), [], 'Wachstum 45587 im Jahr 12027, 20271 und 14.5 sowie 4.55');

        self::assertSame(['45 587', '2027', '4.5'], $score->missingNumbers);
    }

    public function testNeighbouringCellsNeverMergeIntoADigitGroup(): void
    {
        $reference = [['Total', '183']];

        $score = (new TableMeasure())->score(self::reference($reference), [[['Name', '168', '183']]], '');

        self::assertSame([], $score->missingNumbers);
    }

    public function testAGroupOfADigitGroupedNumberIsNotFoundInsideIt(): void
    {
        $reference = [['Total', '234', '567', '1 234', '991']];

        $score = (new TableMeasure())->score(self::reference($reference), [], "Total 1 234 567\u{00A0}und 1 234 Franken, 8\u{00A0}991");

        self::assertSame(['234', '567', '991'], $score->missingNumbers);
    }

    public function testAStandaloneNumberAfterAWordIsFoundNextToSpacedText(): void
    {
        $reference = [['Total', '234', '1 234']];

        $score = (new TableMeasure())->score(self::reference($reference), [], 'Betrag x 234 y und 1 234 Franken');

        self::assertSame([], $score->missingNumbers);
    }

    /**
     * @param list<list<string>> $rows
     */
    private static function reference(array $rows): ReferenceTable
    {
        return new ReferenceTable('fkom-eckwerte', 'bs-fkom-budget-2027', 7, 1, '', $rows);
    }
}
