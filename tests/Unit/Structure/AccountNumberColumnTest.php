<?php

declare(strict_types=1);

namespace PdfReader\Tests\Unit\Structure;

use PdfReader\Document\CellAlignment;
use PdfReader\Document\TableCell;
use PdfReader\Document\TableRow;
use PdfReader\Structure\AccountNumberColumn;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class AccountNumberColumnTest extends TestCase
{
    public function testSplitsTheNumbersOfValueRowsIntoAColumnOfTheirOwn(): void
    {
        $rows = $this->apply([
            $this->header('', 'Rechnung'),
            $this->row('420 Ersatzabgaben', '7.9'),
            $this->row('430 Verschiedene Erträge', '1.2'),
            $this->row('439 Übrige Erträge', '0.3'),
        ]);

        $this->assertSame([
            ['', '', 'Rechnung'],
            ['420', 'Ersatzabgaben', '7.9'],
            ['430', 'Verschiedene Erträge', '1.2'],
            ['439', 'Übrige Erträge', '0.3'],
        ], $this->texts($rows));
        $this->assertTrue($rows[0]->header);
        $this->assertSame(CellAlignment::Left, $rows[1]->cells[0]->alignment);
        $this->assertSame(CellAlignment::Right, $rows[1]->cells[2]->alignment);
    }

    public function testSplitsAHeaderLikeKontoBezeichnung(): void
    {
        $rows = $this->apply([
            $this->header('Kt. Bezeichnung', 'Rechnung'),
            $this->row('30 Personalaufwand', '1.0'),
            $this->row('31 Sachaufwand', '2.0'),
            $this->row('36 Transferaufwand', '3.0'),
        ]);

        $this->assertSame(['Kt.', 'Bezeichnung', 'Rechnung'], $this->texts($rows)[0]);
    }

    public function testAQualifyingTableSplitsOneDigitTotalsAndBracketLabelsToo(): void
    {
        $rows = $this->apply([
            $this->row('5 Investitionsausgaben', '9.0'),
            $this->row('50 Sachanlagen', '5.0'),
            $this->row('506 Mobilien', '2.0'),
            $this->row('508 Kleininvestitionen', '3.0'),
            $this->row('55 (Kandern–)Haltingen', '1.0'),
        ]);

        $this->assertSame(['5', 'Investitionsausgaben', '9.0'], $this->texts($rows)[0]);
        $this->assertSame(['55', '(Kandern–)Haltingen', '1.0'], $this->texts($rows)[4]);
    }

    public function testOneDigitNumbersAloneDoNotQualifyATable(): void
    {
        $rows = $this->apply([
            $this->row('1 Erste Anmerkung', '1.0'),
            $this->row('2 Zweite Anmerkung', '2.0'),
            $this->row('3 Dritte Anmerkung', '3.0'),
        ]);

        $this->assertSame([['1 Erste Anmerkung', '1.0'], ['2 Zweite Anmerkung', '2.0'], ['3 Dritte Anmerkung', '3.0']], $this->texts($rows));
    }

    public function testTheKontoHeaderIsEvidenceEnoughForOneRow(): void
    {
        $rows = $this->apply([
            $this->header('Kt. Bezeichnung', 'Rechnung'),
            $this->row('36 Transferaufwand', '3.0'),
            $this->row('Total Aufwand', '3.0'),
        ]);

        $this->assertSame(['36', 'Transferaufwand', '3.0'], $this->texts($rows)[1]);
        $this->assertSame(['Kt.', 'Bezeichnung', 'Rechnung'], $this->texts($rows)[0]);
    }

    public function testAGroupRowWithoutValuesStaysWhole(): void
    {
        $rows = $this->apply([
            $this->row('1000 Regierungsrat', ''),
            $this->row('30 Personalaufwand', '1.0'),
            $this->row('31 Sachaufwand', '2.0'),
            $this->row('36 Transferaufwand', '3.0'),
        ]);

        $this->assertSame(['', '1000 Regierungsrat', ''], $this->texts($rows)[0]);
    }

    public function testARowWithoutANumberGetsAnEmptyNumberCell(): void
    {
        $rows = $this->apply([
            $this->row('30 Personalaufwand', '1.0'),
            $this->row('31 Sachaufwand', '2.0'),
            $this->row('36 Transferaufwand', '3.0'),
            $this->row('Total Aufwand', '6.0'),
        ]);

        $this->assertSame(['', 'Total Aufwand', '6.0'], $this->texts($rows)[3]);
    }

    public function testTwoRowsWithNumbersDoNotQualify(): void
    {
        $rows = [$this->row('30 Personalaufwand', '1.0'), $this->row('31 Sachaufwand', '2.0'), $this->row('Total', '3.0')];

        $this->assertSame($rows, $this->apply($rows));
    }

    public function testYearsAreNoAccountNumbers(): void
    {
        $rows = [$this->row('2025 Rechnung', '1.0'), $this->row('2026 Budget', '2.0'), $this->row('2027 Budget', '3.0')];

        $this->assertSame($rows, $this->apply($rows));
    }

    public function testLowerCaseWordsAndCodesDoNotMatch(): void
    {
        $rows = [$this->row('30 prozent', '1.0'), $this->row('2022-529 Bau', '2.0'), $this->row('31 sachaufwand', '3.0')];

        $this->assertSame($rows, $this->apply($rows));
    }

    public function testSplitsTheCodesOfAnIndicatorTableIntoAColumnOfTheirOwn(): void
    {
        $rows = $this->apply([
            $this->header('', 'Einheit'),
            $this->row('A1 Betreute Mitarbeitende', '1.0'),
            $this->row('B1 Erledigte Vorstösse', '2.0'),
            $this->row('C12 Fälle', '3.0'),
        ]);

        $this->assertSame([
            ['', '', 'Einheit'],
            ['A1', 'Betreute Mitarbeitende', '1.0'],
            ['B1', 'Erledigte Vorstösse', '2.0'],
            ['C12', 'Fälle', '3.0'],
        ], $this->texts($rows));
    }

    public function testCodesOfTwoRowsDoNotQualifyATable(): void
    {
        $rows = [$this->row('A1 Betreute Mitarbeitende', '1.0'), $this->row('B1 Erledigte Vorstösse', '2.0'), $this->row('Total', '3.0')];

        $this->assertSame($rows, $this->apply($rows));
    }

    public function testTwoCodesOfOneSeriesQualifyATable(): void
    {
        // bl-afp 2027-2030 p133, p142, p389: two indicators "A1" and "A2" under a header "Einheit".
        $rows = $this->apply([
            $this->header('', 'Einheit'),
            $this->row('A1 Überwiesene Landratsvorlagen', '1.0'),
            $this->row('A2 Beschwerden', '2.0'),
        ]);

        $this->assertSame([
            ['', '', 'Einheit'],
            ['A1', 'Überwiesene Landratsvorlagen', '1.0'],
            ['A2', 'Beschwerden', '2.0'],
        ], $this->texts($rows));
    }

    /**
     * @param list<string> $labels
     */
    #[DataProvider('provideTwoCodesOutOfASeries')]
    public function testTwoCodesThatAreNoSeriesDoNotQualifyATable(array $labels): void
    {
        $rows = [$this->header('', 'Einheit'), $this->row($labels[0], '1.0'), $this->row($labels[1], '2.0')];

        $this->assertSame($rows, $this->apply($rows));
    }

    /**
     * @return iterable<string, array{list<string>}>
     */
    public static function provideTwoCodesOutOfASeries(): iterable
    {
        yield 'another letter' => [['A1 Betreute Mitarbeitende', 'B2 Erledigte Vorstösse']];
        yield 'a gap in the numbers' => [['A1 Betreute Mitarbeitende', 'A3 Erledigte Vorstösse']];
        yield 'backwards' => [['A2 Betreute Mitarbeitende', 'A1 Erledigte Vorstösse']];
    }

    public function testTwoCodesOfASeriesBesideAnotherRowWithValuesDoNotQualifyATable(): void
    {
        $rows = [$this->header('', 'Einheit'), $this->row('A1 Betreute Mitarbeitende', '1.0'), $this->row('A2 Erledigte Vorstösse', '2.0'), $this->row('Sauerstoff', '3.0')];

        $this->assertSame($rows, $this->apply($rows));
    }

    public function testTwoNumbersOfOneSeriesAreNoAccountNumbersWithoutAThirdRow(): void
    {
        $rows = [$this->row('30 Personalaufwand', '1.0'), $this->row('31 Sachaufwand', '2.0')];

        $this->assertSame($rows, $this->apply($rows));
    }

    public function testOneCodeAmongRowsWithoutCodesDoesNotQualifyATable(): void
    {
        $rows = [$this->row('H2 Wasserstoff', '1.0'), $this->row('Sauerstoff', '2.0'), $this->row('Stickstoff', '3.0')];

        $this->assertSame($rows, $this->apply($rows));
    }

    public function testACodeWithALowerCaseLabelAndACodeOfThreeDigitsStayWhole(): void
    {
        $rows = [$this->row('A1 prozent', '1.0'), $this->row('B1 prozent', '2.0'), $this->row('C1 prozent', '3.0'), $this->row('C2 ø', '4.0')];

        $this->assertSame($rows, $this->apply($rows));
        $codes = [$this->row('A123 Teil', '1.0'), $this->row('B123 Teil', '2.0'), $this->row('C123 Teil', '3.0')];
        $this->assertSame($codes, $this->apply($codes));
    }

    public function testNumbersAndCodesInOneTableAreSplitEachByItsOwnPattern(): void
    {
        $rows = $this->apply([$this->row('30 Personalaufwand', '1.0'), $this->row('A1 Fälle', '2.0'), $this->row('31 Sachaufwand', '3.0'), $this->row('Total', '6.0')]);

        $this->assertSame([['30', 'Personalaufwand', '1.0'], ['A1', 'Fälle', '2.0'], ['31', 'Sachaufwand', '3.0'], ['', 'Total', '6.0']], $this->texts($rows));
    }

    public function testACodeInFrontOfAnAverageSignIsSplitToo(): void
    {
        // bl-afp page 376: "B2 ø IBB-Punkte", the label starts with the sign for an average.
        $rows = $this->apply([
            $this->row('A1 Betreute Mitarbeitende', '1.0'),
            $this->row('B1 Erledigte Vorstösse', '2.0'),
            $this->row('C1 Fälle', '2.5'),
            $this->row('B2 ø IBB-Punkte', '3.0'),
        ]);

        $this->assertSame(['B2', 'ø IBB-Punkte', '3.0'], $this->texts($rows)[3]);
    }

    public function testTheLabelKeepsBoldItalicAndIndent(): void
    {
        $bold = new TableRow([new TableCell('42 Entgelte', CellAlignment::Left, true, true, 2), new TableCell('9.0', CellAlignment::Right)]);
        $rows = $this->apply([$bold, $this->row('30 Personalaufwand', '1.0'), $this->row('31 Sachaufwand', '2.0')]);

        $label = $rows[0]->cells[1];
        $this->assertTrue($label->bold);
        $this->assertTrue($label->italic);
        $this->assertSame(2, $label->indent);
        $this->assertTrue($rows[0]->cells[0]->bold);
    }

    /**
     * @param non-empty-list<TableRow> $rows
     *
     * @return non-empty-list<TableRow>
     */
    private function apply(array $rows): array
    {
        return (new AccountNumberColumn())->apply($rows);
    }

    private function row(string $label, string $value): TableRow
    {
        return new TableRow([new TableCell($label), new TableCell($value, CellAlignment::Right)]);
    }

    private function header(string $label, string $value): TableRow
    {
        return new TableRow([new TableCell($label), new TableCell($value, CellAlignment::Right)], true);
    }

    /**
     * @param list<TableRow> $rows
     *
     * @return list<list<string>>
     */
    private function texts(array $rows): array
    {
        return array_map(static fn(TableRow $row): array => array_map(static fn(TableCell $cell): string => $cell->text, $row->cells), $rows);
    }
}
