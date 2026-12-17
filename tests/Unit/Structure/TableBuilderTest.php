<?php

declare(strict_types=1);

namespace PdfReader\Tests\Unit\Structure;

use PdfReader\Tests\Support\LayoutBuilder;
use PdfReader\Document\CellAlignment;
use PdfReader\Layout\LayoutLine;
use PdfReader\Profile\Conventions;
use PdfReader\Structure\FlowItem;
use PdfReader\Structure\LineJoiner;
use PdfReader\Structure\TableBuilder;
use PdfReader\Structure\TableLine;
use PdfReader\Document\TableCell;
use PdfReader\Document\TableRow;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Positions follow the recorded documents (pdftohtml pixels): labels at 99 and 207, amounts ending at 815.
 */
final class TableBuilderTest extends TestCase
{
    public function testBuildsATableOfTwoColumns(): void
    {
        $rows = $this->build([
            $this->row([['11. Juni 1979', 106.0, 210.0], ['Versuchsweise Einführung von Gelbblinken', 243.0, 560.0]]),
            $this->row([['01. Dez. 1983', 106.0, 213.0], ['Erweiterung des Blinkbetriebs', 243.0, 480.0]]),
            $this->row([['Juli 1995', 106.0, 177.0], ['Ausdehnung des Blinkbetriebs am Abend', 243.0, 650.0]]),
        ]);

        self::assertSame([
            ['11. Juni 1979', 'Versuchsweise Einführung von Gelbblinken'],
            ['01. Dez. 1983', 'Erweiterung des Blinkbetriebs'],
            ['Juli 1995', 'Ausdehnung des Blinkbetriebs am Abend'],
        ], $this->texts($rows));
        self::assertFalse($rows[0]->header);
        self::assertSame(CellAlignment::Left, $rows[0]->cells[0]->alignment);
    }

    public function testBuildsATableOfThreeColumnsWithAHeaderAndAnEmptyCell(): void
    {
        $rows = $this->build([
            $this->row([['Phasen', 102.0, 154.0, true], ['von', 484.0, 512.0, true], ['bis', 665.0, 688.0, true]]),
            $this->row([['Entwurfsplanung', 102.0, 206.0], ['Januar 2026', 484.0, 563.0], ['Mai 2026', 665.0, 724.0]]),
            $this->row([['Ausführung', 102.0, 175.0], ['Oktober 2027', 484.0, 570.0], ['September 2029', 665.0, 769.0]]),
            $this->row([['Betrieb Simulator', 102.0, 210.0], ['Oktober 2029', 484.0, 570.0]]),
        ]);

        self::assertTrue($rows[0]->header);
        self::assertFalse($rows[1]->header);
        self::assertSame(['Phasen', 'von', 'bis'], $this->texts($rows)[0]);
        self::assertSame(['Betrieb Simulator', 'Oktober 2029', ''], $this->texts($rows)[3]);
        self::assertTrue($rows[3]->cells[2]->isEmpty());
    }

    public function testTheFirstRowIsNoHeaderWhenOneOfItsSegmentsIsNotBold(): void
    {
        $rows = $this->build([
            $this->row([['Phasen', 102.0, 154.0, true], ['von', 484.0, 512.0]]),
            $this->row([['Entwurfsplanung', 102.0, 206.0], ['Januar 2026', 484.0, 563.0]]),
            $this->row([['Ausführung', 102.0, 175.0], ['Oktober 2027', 484.0, 570.0]]),
        ]);

        self::assertFalse($rows[0]->header);
    }

    public function testIndentedLabelsWithRightAlignedAmountsAreTwoColumnsWithIndentation(): void
    {
        $rows = $this->build([
            $this->row([['Investitionskosten', 99.0, 348.0, true], ['In Franken (gerundet)', 673.0, 815.0, true]]),
            $this->row([['Übergeordnete Leistungen', 207.0, 371.0], ['302’000', 763.0, 815.0]]),
            $this->row([['Medienproduktionen', 207.0, 333.0], ['1’087’000', 752.0, 815.0]]),
            $this->row([['Nebenkosten', 207.0, 300.0], ['56’000', 770.0, 815.0]]),
            $this->row([['Zwischentotal I', 99.0, 193.0, false, true], ['3’743’000', 752.0, 815.0, false, true]]),
            $this->row([['Total Investitionskosten', 99.0, 257.0, true], ['5’571’000', 751.0, 815.0, true]]),
        ]);

        self::assertSame([0, 1, 1, 1, 0, 0], array_map(static fn(TableRow $row): int => $row->cells[0]->indent, $rows));
        self::assertSame(['Medienproduktionen', '1’087’000'], $this->texts($rows)[2]);
        foreach ($rows as $row) {
            self::assertCount(2, $row->cells, 'the amounts of different widths are one column');
            self::assertSame(CellAlignment::Right, $row->cells[1]->alignment);
            self::assertSame(CellAlignment::Left, $row->cells[0]->alignment);
        }
        self::assertTrue($rows[4]->cells[0]->italic);
        self::assertTrue($rows[4]->cells[1]->italic);
        self::assertTrue($rows[5]->cells[0]->bold);
        self::assertTrue($rows[5]->cells[1]->bold);
        self::assertFalse($rows[1]->cells[1]->bold);
    }

    public function testDeeperIndentationsCountUpToThree(): void
    {
        $rows = $this->build([
            $this->row([['Ebene 0', 99.0, 160.0], ['1’000', 763.0, 815.0]]),
            $this->row([['Ebene 1', 130.0, 190.0], ['2’000', 763.0, 815.0]]),
            $this->row([['Ebene 2', 160.0, 220.0], ['3’000', 763.0, 815.0]]),
            $this->row([['Ebene 3', 190.0, 250.0], ['4’000', 763.0, 815.0]]),
            $this->row([['Ebene 4', 220.0, 280.0], ['5’000', 763.0, 815.0]]),
        ]);

        self::assertSame([0, 1, 2, 3, 3], array_map(static fn(TableRow $row): int => $row->cells[0]->indent, $rows));
    }

    public function testALabelAtTheLeftEdgeOfALaterColumnBelongsToThatColumn(): void
    {
        // A Ratschlag of 2025, page 10: the sums below the numbered positions start in the column of the positions.
        $rows = $this->build([
            $this->row([['BKP', 102.0, 134.0, true], ['Kostenposition (gerundet)', 163.0, 327.0], ['Fr.', 780.0, 801.0, true]]),
            $this->row([['1', 102.0, 113.0], ['Vorbereitungsarbeiten', 163.0, 300.0], ['425’480', 750.0, 802.0]]),
            $this->row([['2', 102.0, 113.0], ['Werkleitungen', 163.0, 253.0], ['80’000', 757.0, 801.0]]),
            $this->row([['3', 102.0, 113.0], ['Umgebung / Ausstattungen', 163.0, 330.0], ['717’665', 750.0, 802.0]]),
            $this->row([['Zwischentotal exkl. MwSt.', 163.0, 322.0], ['1\'804’647', 740.0, 802.0]]),
            $this->row([['Mehrwertsteuer 8.1%', 163.0, 295.0], ['146’176', 750.0, 802.0]]),
        ]);

        self::assertSame(['', 'Zwischentotal exkl. MwSt.', '1\'804’647'], $this->texts($rows)[4]);
        self::assertSame(['3', 'Umgebung / Ausstattungen', '717’665'], $this->texts($rows)[3]);
        foreach ($rows as $row) {
            self::assertSame(0, $row->cells[0]->indent);
            self::assertSame(0, $row->cells[1]->indent);
        }
    }

    public function testALeftAlignedHeaderOverTheAmountsKeepsTheIndentedLabelsInOneColumn(): void
    {
        $rows = $this->build([
            $this->row([['Kosten', 99.0, 150.0, true], ['Betrag', 740.0, 790.0, true]]),
            $this->row([['Hardware', 120.0, 190.0], ['1’533’000', 752.0, 815.0]]),
            $this->row([['Software', 120.0, 190.0], ['220’000', 763.0, 815.0]]),
            $this->row([['Total', 99.0, 140.0], ['5’571’000', 751.0, 815.0]]),
        ]);

        self::assertSame([['Kosten', 'Betrag'], ['Hardware', '1’533’000'], ['Software', '220’000'], ['Total', '5’571’000']], $this->texts($rows));
        self::assertSame([0, 1, 1, 0], array_map(static fn(TableRow $row): int => $row->cells[0]->indent, $rows));
        self::assertTrue($rows[0]->header);
    }

    public function testALabelRowWithoutAmountKeepsAnEmptyCell(): void
    {
        $rows = $this->build([
            $this->row([['Total Investitionskosten', 99.0, 257.0, true], ['5’571’000', 751.0, 815.0, true]]),
            $this->row([['Wiederkehrende Kosten ab 2029', 99.0, 466.0, true]]),
            $this->row([['Personal', 207.0, 300.0], ['150’000', 763.0, 815.0]]),
            $this->row([['Unterhalt', 207.0, 290.0], ['90’000', 770.0, 815.0]]),
        ]);

        self::assertSame(['Wiederkehrende Kosten ab 2029', ''], $this->texts($rows)[1]);
        self::assertSame(CellAlignment::Right, $rows[1]->cells[1]->alignment);
    }

    public function testJoinsAContinuationLineToTheCellAbove(): void
    {
        $rows = $this->build([
            $this->row([['11. Juni 1979', 106.0, 210.0], ['Versuchsweise Einführung von Gelbblinken in der Nacht für ein Jahr bei', 243.0, 778.0]]),
            $this->continuation([['59 von damals 111 LSA', 243.0, 423.0]]),
            $this->row([['01. Dez. 1983', 106.0, 213.0], ['Erweiterung des Blinkbetriebs', 243.0, 480.0]]),
            $this->row([['21. März 1985', 106.0, 216.0], ['Anzug Dr. Th. Mall umweltschonendere Verkehrs-', 243.0, 759.0]]),
            $this->continuation([['regelung', 243.0, 300.0]]),
        ]);

        self::assertCount(3, $rows);
        self::assertSame('Versuchsweise Einführung von Gelbblinken in der Nacht für ein Jahr bei 59 von damals 111 LSA', $rows[0]->cells[1]->text);
        self::assertSame('Anzug Dr. Th. Mall umweltschonendere Verkehrsregelung', $rows[2]->cells[1]->text, 'hyphens are closed up like in a paragraph');
    }

    public function testJoinsALabelThatWrapsBelowItsRowAtTheTextAfterTheCode(): void
    {
        $rows = $this->build([
            $this->row([['C1 Erledigte Fälle', 56.85, 150.0], ['41', 380.0, 400.0]]),
            $this->row([['C2 Beschwerdeentscheide und', 56.85, 190.0], ['33', 380.0, 400.0]]),
            $this->continuation([['Rechtsmittelverfahren', 72.3, 180.0]]),
            $this->row([['C3 Neue Fälle', 56.85, 130.0], ['25', 380.0, 400.0]]),
        ]);

        self::assertNotNull($rows);
        self::assertSame('Beschwerdeentscheide und Rechtsmittelverfahren', $rows[1]->cells[1]->text);
        self::assertSame('33', $rows[1]->cells[2]->text);
    }

    public function testJoinsTheRestOfAHyphenatedCellThatStartsInsideIt(): void
    {
        $rows = $this->build([
            $this->row([['11. Juni 1979', 106.0, 210.0], ['Versuchsweise Einführung von Gelbblinken', 243.0, 560.0]]),
            $this->row([['01. Dez. 1983', 106.0, 213.0], ['• Anzug Dr. Th. Mall umweltschonendere Verkehrs-', 243.0, 759.0]]),
            $this->continuation([['regelung', 262.0, 320.0]]),
            $this->row([['Juli 1995', 106.0, 177.0], ['Ausdehnung des Blinkbetriebs am Abend', 243.0, 650.0]]),
        ]);

        self::assertSame('• Anzug Dr. Th. Mall umweltschonendere Verkehrsregelung', $rows[1]->cells[1]->text);
    }

    public function testJoinsAContinuationOfAnIndentedLabel(): void
    {
        $rows = $this->build([
            $this->row([['Zwischentotal', 99.0, 193.0], ['3’743’000', 752.0, 815.0]]),
            $this->row([['Projektierung eines ersten Teils (ohne bau-', 207.0, 600.0], ['300’000', 763.0, 815.0]]),
            $this->continuation([['liche Massnahmen)', 207.0, 350.0]]),
            $this->row([['Total', 99.0, 140.0], ['750’000', 763.0, 815.0]]),
        ]);

        self::assertSame('Projektierung eines ersten Teils (ohne bauliche Massnahmen)', $rows[1]->cells[0]->text);
    }

    public function testJoinsALabelThatWrapsAboveItsAmount(): void
    {
        // An Ausgabenbericht of 2025, page 7: the amount stands on the last line of its label.
        $rows = $this->build([
            $this->row([['Investitionskosten (u. a. Projektmanagement, Betriebsaufbau,', 94.0, 554.0]]),
            $this->row([['Hardware, Software)', 94.0, 269.0], ['4\'805’810', 732.0, 808.0]]),
            $this->row([['Einmalige Kosten zu Lasten der Erfolgsrechnung (Pilotbetrieb)', 94.0, 703.0], ['687’000', 746.0, 809.0]]),
            $this->row([['Wiederkehrende Folgekosten für den Betrieb (Personal- und', 94.0, 540.0]]),
            $this->row([['Sachkosten; Lizenzen)', 94.0, 396.0], ['966’000', 746.0, 809.0]]),
        ]);

        self::assertSame([
            ['Investitionskosten (u. a. Projektmanagement, Betriebsaufbau, Hardware, Software)', '4\'805’810'],
            ['Einmalige Kosten zu Lasten der Erfolgsrechnung (Pilotbetrieb)', '687’000'],
            ['Wiederkehrende Folgekosten für den Betrieb (Personal- und Sachkosten; Lizenzen)', '966’000'],
        ], $this->texts($rows));
    }

    public function testAGroupTitleAboveARowStaysARowOfItsOwn(): void
    {
        $rows = $this->build([
            $this->row([['Total Investitionskosten', 99.0, 257.0, true], ['5’571’000', 751.0, 815.0, true]]),
            $this->row([['Wiederkehrende Kosten', 99.0, 300.0, true]]),
            $this->row([['Personal', 99.0, 160.0], ['150’000', 763.0, 815.0]]),
            $this->row([['Unterhalt', 99.0, 170.0], ['90’000', 770.0, 815.0]]),
        ]);

        self::assertSame(['Wiederkehrende Kosten', ''], $this->texts($rows)[1]);
    }

    public function testADashOverTheRightEdgeOfAColumnOfAmountsIsTheEmptyCellOfThatColumn(): void
    {
        // bs-fkom page 50 (staff of the public prosecutor's office): the dash of the missing value of the last year
        // stands at 799 to 816, the amounts of its column end at 810.
        $rows = $this->build([
            $this->row([['2017', 685.0, 718.0, true], ['2016', 726.0, 760.0, true], ['2015', 768.0, 806.0, true]]),
            $this->row([['Stawa/Stabsdienste', 133.0, 242.0], ['21.5', 694.0, 724.0], ['21.6', 737.0, 767.0], ['31.8', 780.0, 810.0]]),
            $this->row([['Kriminalpolizei', 133.0, 214.0], ['132.8', 688.0, 725.0], ['129.4', 730.0, 767.0], ['130.9', 773.0, 810.0]]),
            $this->row([['Strafbefehlsabteilung', 133.0, 249.0], ['13.2', 694.0, 724.0], ['13.9', 737.0, 767.0], ['-', 799.0, 816.0]]),
            $this->row([['Total', 133.0, 162.0, true], ['242.0', 688.0, 721.0, true], ['237.5', 730.0, 763.0, true], ['236.5', 773.0, 806.0, true]]),
        ]);

        self::assertSame(['Strafbefehlsabteilung', '13.2', '13.9', '-'], $this->texts($rows)[3]);
    }

    public function testADashThatTouchesNoColumnOfAmountsIsNoCellOfTheLastColumn(): void
    {
        $rows = $this->builder()->build([
            $this->row([['2017', 685.0, 718.0, true], ['2016', 726.0, 760.0, true], ['2015', 768.0, 806.0, true]]),
            $this->row([['Stawa/Stabsdienste', 133.0, 242.0], ['21.5', 694.0, 724.0], ['21.6', 737.0, 767.0], ['31.8', 780.0, 810.0]]),
            $this->row([['Kriminalpolizei', 133.0, 214.0], ['132.8', 688.0, 725.0], ['129.4', 730.0, 767.0], ['130.9', 773.0, 810.0]]),
            $this->row([['Strafbefehlsabteilung', 133.0, 249.0], ['13.2', 694.0, 724.0], ['13.9', 737.0, 767.0], ['-', 745.0, 750.0]]),
        ]);

        self::assertNotNull($rows);
        self::assertSame('', $this->texts($rows)[3][3]);
    }

    public function testAColumnOfUnitsThatEndsAtOneEdgeIsOneColumn(): void
    {
        // bl-afp page 140 (indicators): the units are set right-aligned, "Laufmeter" at 352, "Gigabites" at 357,
        // "Anzahl" at 371, all up to 404; "Gigabites" stands alone.
        $rows = $this->build([
            $this->row([['Einheit', 366.0, 404.0, true], ['R 2025', 432.0, 468.0, true], ['B 2026', 497.0, 533.0, true]]),
            $this->row([['Neue Erschliessungseinheiten', 85.0, 303.0], ['Anzahl', 371.0, 404.0], ['31631', 436.0, 467.0], ['70\'000', 496.0, 531.0]]),
            $this->row([['Umfang analoge Ablieferungen', 85.0, 305.0], ['Laufmeter', 352.0, 404.0], ['213', 448.0, 466.0], ['500', 512.0, 531.0]]),
            $this->row([['Gesamtumfang analoge Archivbestände', 85.0, 326.0], ['Laufmeter', 352.0, 404.0], ['19255', 436.0, 467.0], ['20\'200', 496.0, 531.0]]),
            $this->row([['Gesamtumfang digitale Archivbestände', 85.0, 323.0], ['Gigabites', 357.0, 404.0], ['34074', 436.0, 467.0], ['34\'500', 496.0, 531.0]]),
            $this->row([['Archivdienstleistungen', 85.0, 315.0], ['Anzahl', 371.0, 404.0], ['1376', 442.0, 466.0], ['1\'800', 502.0, 530.0]]),
        ]);

        self::assertSame(['Gesamtumfang digitale Archivbestände', 'Gigabites', '34074', '34\'500'], $this->texts($rows)[4]);
    }

    public function testRefusesTwoRows(): void
    {
        self::assertNull($this->builder()->build([
            $this->row([['An den Grossen Rat', 94.0, 257.0], ['24.5111.02', 686.0, 773.0]]),
            $this->row([['Basel', 94.0, 140.0], ['29. Mai 2024', 686.0, 780.0]]),
        ]));
    }

    public function testRefusesASegmentBetweenTheColumns(): void
    {
        self::assertNull($this->builder()->build([
            $this->row([['Phasen', 102.0, 154.0], ['von', 484.0, 512.0]]),
            $this->row([['Entwurfsplanung', 102.0, 206.0], ['Januar 2026', 484.0, 563.0]]),
            $this->row([['Ausführung', 102.0, 175.0], ['Oktober 2027', 484.0, 570.0]]),
            $this->row([['Präsidialdepartement', 102.0, 260.0], ['Gesundheitsdepartement', 330.0, 470.0]]),
        ]));
    }

    public function testRefusesAHeaderWithTwoSegmentsOverOneColumn(): void
    {
        self::assertNull($this->builder()->build([
            $this->row([['Phase', 102.0, 150.0, true], ['der Planung', 200.0, 280.0, true], ['von', 484.0, 512.0, true]]),
            $this->row([['Entwurfsplanung', 102.0, 206.0], ['Januar 2026', 484.0, 563.0]]),
            $this->row([['Ausführung', 102.0, 175.0], ['Oktober 2027', 484.0, 570.0]]),
        ]));
    }

    public function testAmountsOfRowsWithoutAMarginNumberStayInTheColumnOfTheAmounts(): void
    {
        // Budget 2027 of Basel-Stadt, page 130: the explanations of the deviations, a margin number in some rows only.
        $rows = $this->builder()->build([
            $this->row([['1', 77.0, 85.0], ['-8.8', 98.0, 122.0], ['Der weitere Anstieg der Anzahl Schülerinnen und Schüler', 149.0, 808.0]]),
            $this->row([['-4.6', 98.0, 122.0], ['Die Umsetzung des vom Grossen Rat beschlossenen Pakets', 149.0, 808.0]]),
            $this->row([['-0.7', 98.0, 122.0], ['Das Budget 2027 wurde um den Teuerungsausgleich erhöht.', 149.0, 808.0]]),
            $this->row([['2', 77.0, 85.0], ['-3.7', 98.0, 122.0], ['Die Umsetzung des Massnahmenpakets zur Weiterentwicklung', 149.0, 808.0]]),
        ]);

        self::assertNotNull($rows);
        self::assertSame(['1', '', '', '2'], array_map(static fn(TableRow $row): string => $row->cells[0]->text, $rows));
        self::assertSame(['-8.8', '-4.6', '-0.7', '-3.7'], array_map(static fn(TableRow $row): string => $row->cells[1]->text, $rows));
    }

    public function testKeepsTheOrderOfTheColumnsWhenATextReachesIntoOne(): void
    {
        // Budget 2027 of Basel-Landschaft, page 184: the text of a footnote ends at the right edge of a column.
        $rows = $this->builder()->build([
            $this->row([['Steueranteil', 20.0, 110.0], ['13.320', 460.0, 500.0], ['11.727', 560.0, 600.0]]),
            $this->row([['Ergänzungssteuer', 20.0, 140.0], ['8.182', 468.0, 500.0], ['6.000', 568.0, 600.0]]),
            $this->row([['Transferaufwand', 20.0, 130.0], ['13.132', 460.0, 500.0], ['20.583', 560.0, 600.0]]),
            $this->row([['Transfers (netto)', 20.0, 135.0], ['1.885', 468.0, 500.0], ['2.583', 568.0, 600.0]]),
            $this->row([['1', 20.0, 28.0], ['Der Kanton erhebt von den Personen eine Kirchensteuer', 40.0, 560.0]]),
            $this->continuation([['Landeskirchen. Nach Abzug einer Provision geht sie weiter.', 40.0, 600.0]]),
        ]);

        self::assertNotNull($rows);
        self::assertSame('13.320', $rows[0]->cells[1]->text);
        self::assertSame('11.727', $rows[0]->cells[2]->text);
    }

    public function testTheTotalOfARowWithoutALabelStaysInItsColumnOfAmounts(): void
    {
        // Report of the finance commission of Basel-Stadt, page 45: the last row of the table has no label.
        $rows = $this->builder()->build([
            $this->row([['Kantonspolizei', 90.0, 180.0], ['373’813', 252.0, 300.0], ['7’331’160', 340.0, 400.0]]),
            $this->row([['Rettung', 90.0, 140.0], ['193’000', 252.0, 300.0], ['4’953’324', 340.0, 400.0]]),
            $this->row([['Migration', 90.0, 150.0], ['24’000', 258.0, 300.0], ['4’407’517', 340.0, 400.0]]),
            $this->row([['590’813', 252.0, 300.0], ['20’782’478', 330.0, 400.0]]),
        ]);

        self::assertNotNull($rows);
        self::assertSame(['', '590’813', '20’782’478'], array_map(static fn(TableCell $cell): string => $cell->text, $rows[3]->cells));
    }

    public function testRefusesTheCellsOfSeveralColumnsInOneSegment(): void
    {
        self::assertNull($this->builder()->build([
            $this->row([['Personalkosten', 98.0, 205.0], ['70 27', 230.0, 286.0]]),
            $this->row([['Dienstleistungen', 98.0, 213.0], ['0', 274.0, 286.0]]),
            $this->row([['Hardware', 98.0, 167.0], ['18', 274.0, 286.0]]),
        ]));
    }

    public function testRefusesTextSetInTwoColumns(): void
    {
        self::assertNull($this->builder()->build([
            $this->row([['Eine audiovisuelle Auftaktinszenierung erinnert', 94.0, 420.0], ['In Weiteren können sich die Besuchenden', 470.0, 800.0]]),
            $this->row([['an das zerstörerische Beben von 1356 und', 94.0, 400.0], ['darüber informieren, wie Städte', 470.0, 760.0]]),
            $this->row([['schafft einen emotionalen Bezug zum Thema.', 94.0, 410.0], ['Gebäude und Infrastruktur schützen.', 470.0, 790.0]]),
            $this->row([['Anhand von Sammlungsobjekten, Modellen,', 94.0, 400.0], ['vergangene Beben hautnah und lernen', 470.0, 770.0]]),
        ]));
    }

    public function testRefusesAFewLinesOfTextSetInTwoColumns(): void
    {
        // Too few lines to see the sentences go on from row to row, but no column holds short cells like a table.
        self::assertNull($this->builder()->build([
            $this->row([['Das vorgeschlagene Konzept für die', 94.0, 400.0], ['Das Quartier ist stark geprägt', 460.0, 800.0]]),
            $this->row([['Anlage basiert auf drei Prinzipien.', 94.0, 400.0], ['von Transformationen und Wandel.', 460.0, 800.0]]),
            $this->row([['Diese werden im Folgenden erklärt', 94.0, 400.0], ['Die Dynamik soll sich spiegeln', 460.0, 800.0]]),
        ]));
    }

    public function testRefusesLinesOfTextWithAMarginGlossWhenTheyEndInAHyphen(): void
    {
        // bs-fkom 2027 p14: the text goes on over a hyphen ("be-" / "trägt"), the margin gloss stands beside it.
        self::assertNull($this->builder()->build([
            $this->row([['Der vom Regierungsrat budgetierte Saldo der Investitionsrechnung be-', 128.0, 659.0], ['steigende', 751.0, 808.0]]),
            $this->row([['trägt 513.2 Mio. Franken. Bei einem Selbstfinanzierungsgrad von 58.4%', 128.0, 664.0], ['Nettoschulden', 725.0, 807.0]]),
            $this->row([['Die Nettoschuldenquote – definiert als Verhältnis der Nettoschulden des', 128.0, 660.0], ['Nettoschuldenquote', 700.0, 808.0]]),
            $this->row([['Kantons zum Bruttoinlandprodukt der Schweiz – steigt um 0.3 Promille.', 128.0, 659.0], ['steigt um 0.3‰', 740.0, 808.0]]),
        ]));
    }

    public function testKeepsATableWithAHeaderWhoseLongCellsEndInAHyphen(): void
    {
        // 21.1729.02: "Checkfragen | Antwortmöglichkeiten", a question wraps at the line end.
        self::assertNotNull($this->builder()->build([
            $this->row([['Checkfragen', 94.0, 200.0, true], ['Antwortmöglichkeiten', 600.0, 780.0, true]]),
            $this->row([['Wird durch das Vorhaben neu gebaut oder um-', 94.0, 560.0], ['Ja', 600.0, 620.0]]),
            $this->row([['gebaut? Hat das Vorhaben Einfluss auf die Raumnutzung?', 94.0, 560.0], ['Nein', 600.0, 630.0]]),
            $this->row([['Wird die Landschaft durch das Vorhaben verändert?', 94.0, 560.0], ['Ja', 600.0, 620.0]]),
        ]));
    }

    public function testKeepsAFieldTableWhoseFirstColumnHoldsShortLabelsEvenWhenItsTextEndsInAHyphen(): void
    {
        // bs-budget 2027 p320: "ANTRAG" | "BEGRÜNDUNG" with the long text beside them, cut at the end of its lines.
        self::assertNotNull($this->builder()->build([
            $this->row([['ANTRAG', 94.0, 150.0], ['Erhöhung um Fr. 57’000, Volksschulen, Transferaufwand', 300.0, 780.0]]),
            $this->row([['BEGRÜNDUNG', 94.0, 190.0], ['Das Pilotprojekt hat aufgezeigt, wie wichtig die Sensibilisierung für das Thema ist, die Be-', 300.0, 800.0]]),
            $this->row([['STELLUNGNAHME', 94.0, 210.0], ['troffenen Jugendlichen helfen wir mit einem Angebot, das ausgebaut wird, sodass sie ge-', 300.0, 800.0]]),
        ]));
    }

    public function testRefusesLinesOfWhichFewerThanSixtyPercentAreTabular(): void
    {
        self::assertNull($this->builder()->build([
            $this->row([['Phasen', 102.0, 154.0], ['von', 484.0, 512.0]]),
            $this->row([['Entwurfsplanung', 102.0, 206.0]]),
            $this->row([['Ausführung', 102.0, 175.0]]),
            $this->row([['Betrieb', 102.0, 160.0], ['Oktober 2029', 484.0, 570.0]]),
            $this->row([['Abschluss', 102.0, 170.0]]),
        ]));
    }

    public function testACentredHeaderGoesToTheNearestColumn(): void
    {
        $rows = $this->build([
            $this->row([['Datum', 120.0, 170.0, true], ['Ereignis', 400.0, 470.0, true]]),
            $this->row([['11. Juni 1979', 106.0, 210.0], ['Versuchsweise Einführung', 243.0, 560.0]]),
            $this->row([['01. Dez. 1983', 106.0, 213.0], ['Erweiterung des Blinkbetriebs', 243.0, 480.0]]),
        ]);

        self::assertSame(['Datum', 'Ereignis'], $this->texts($rows)[0]);
    }

    public function testHeaderLabelsGoOverTheColumnsTheyStandOver(): void
    {
        // Left-aligned labels over right-aligned amounts: measured from their right edges, "VV" and "Uni" would be
        // nearer to the column on their left.
        $rows = $this->build([
            $this->row([['Aufwendungen', 98.0, 300.0, true], ['FV', 400.0, 423.0, true], ['VV', 520.0, 544.0, true], ['Uni', 640.0, 668.0, true]]),
            $this->row([['Mieten', 98.0, 200.0], ['1,46 Mio.', 390.0, 456.0], ['3,37 Mio.', 507.0, 573.0], ['1,00 Mio.', 624.0, 690.0]]),
            $this->row([['Kosten', 98.0, 200.0], ['2,46 Mio.', 390.0, 456.0], ['4,37 Mio.', 507.0, 573.0], ['2,00 Mio.', 624.0, 690.0]]),
            $this->row([['Saldo', 98.0, 200.0], ['12,46 Mio.', 382.0, 456.0], ['14,37 Mio.', 499.0, 573.0], ['12,00 Mio.', 616.0, 690.0]]),
        ]);

        self::assertTrue($rows[0]->header);
        self::assertSame(['Aufwendungen', 'FV', 'VV', 'Uni'], $this->texts($rows)[0]);
    }

    public function testRefusesHeaderLabelsThatStandBetweenTheColumns(): void
    {
        // Ratschlag 2025, page 9: "FV" touches the first label, "VV" and "Uni" stand left of their amounts. Placed by
        // their right edges they went over the wrong numbers.
        self::assertNull($this->builder()->build([
            $this->row([['Aufwendungen / Erträge wieder- FV', 98.0, 365.0, true], ['VV', 460.0, 484.0, true], ['Uni', 600.0, 628.0, true]]),
            $this->row([['Erträge / Mietzins Netto Dritte', 98.0, 299.0], ['1,46 Mio.', 390.0, 456.0]]),
            $this->row([['Erträge / Mietzins Netto Uni', 98.0, 286.0], ['3,37 Mio.', 507.0, 573.0], ['-3,37 Mio.', 619.0, 690.0]]),
            $this->row([['Erträge / Mietzins Netto VV->FV', 98.0, 316.0], ['3,37 Mio.', 389.0, 455.0], ['-3,37 Mio.', 502.0, 573.0]]),
            $this->row([['Jährliche Kosten IH/IS Netto', 98.0, 291.0], ['-0,89 Mio.', 384.0, 455.0], ['-1,92 Mio.', 619.0, 690.0]]),
        ]));
    }

    public function testRefusesAHeaderLabelOverTwoColumns(): void
    {
        // Centred over both amount columns: it belongs to neither.
        self::assertNull($this->builder()->build([
            $this->row([['Posten', 98.0, 150.0, true], ['Kosten in Franken', 416.0, 546.0, true]]),
            $this->row([['Mieten', 98.0, 200.0], ['146’000', 400.0, 456.0], ['337’000', 517.0, 573.0]]),
            $this->row([['Kosten', 98.0, 200.0], ['246’000', 400.0, 456.0], ['437’000', 517.0, 573.0]]),
            $this->row([['Saldo', 98.0, 200.0], ['1’246’000', 389.0, 456.0], ['1’437’000', 506.0, 573.0]]),
        ]));
    }

    public function testEveryRowHasACellForEveryColumn(): void
    {
        $rows = $this->build([
            $this->row([['Phasen', 102.0, 154.0], ['von', 484.0, 512.0], ['bis', 665.0, 688.0]]),
            $this->row([['Entwurfsplanung', 102.0, 206.0], ['Januar 2026', 484.0, 563.0]]),
            $this->row([['Ausführung', 102.0, 175.0], ['bis', 665.0, 688.0]]),
        ]);

        foreach ($rows as $row) {
            self::assertCount(3, $row->cells);
        }
        self::assertEquals(new TableCell(''), $rows[2]->cells[1]);
    }

    public function testOtherThousandsSeparatorsMakeAColumnOfAmounts(): void
    {
        $lines = [
            $this->row([['Hardware', 120.0, 190.0], ['1,533,000', 752.0, 815.0]]),
            $this->row([['Software', 120.0, 190.0], ['220,000', 763.0, 815.0]]),
            $this->row([['Total', 99.0, 140.0], ['5,571,000', 751.0, 815.0]]),
        ];

        $rows = (new TableBuilder(new LineJoiner(), new Conventions(thousandsSeparators: [','])))->build($lines);

        self::assertNotNull($rows);
        self::assertSame(CellAlignment::Right, $rows[0]->cells[1]->alignment);
        $default = $this->builder()->build($lines);
        self::assertTrue($default === null || $default[0]->cells[1]->alignment === CellAlignment::Left, 'the default conventions do not know the comma');
    }

    public function testAReferenceBesideTheSecondLineOfTheHeaderStaysWithTheHeader(): void
    {
        $rows = $this->build([
            $this->row([['Posten', 102.0, 154.0, true], ['Stellen', 484.0, 540.0, true], ['Plan', 665.0, 700.0, true]]),
            $this->continuation([['2027', 484.0, 520.0, true], ['1', 800.0, 806.0, false, false, true]]),
            $this->row([['Personal', 102.0, 206.0], ['26.4', 500.0, 540.0], ['31.6', 665.0, 700.0]]),
            $this->row([['Befristet', 102.0, 175.0], ['3.5', 510.0, 540.0], ['2.4', 675.0, 700.0]]),
            $this->row([['Total', 102.0, 140.0], ['30.9', 500.0, 540.0], ['35.0', 665.0, 700.0]]),
        ]);

        self::assertSame(['Posten', 'Stellen 2027', 'Plan', '1'], $this->texts($rows)[0]);
        self::assertSame(['Personal', '26.4', '31.6', ''], $this->texts($rows)[1]);
        self::assertTrue($rows[0]->header);
    }

    /** bl-afp-2027-2030, page 154: the footnote digit of a row stands 5 px right of its last value, in normal size. */
    public function testASmallNumberBehindTheLastValueOfSomeRowsIsAReferenceOfTheRow(): void
    {
        $rows = $this->build([
            $this->row([['A1 Mitarbeitende', 85.0, 225.0], ['Anzahl', 371.0, 404.0], ['628', 448.0, 467.0], ['639', 767.0, 786.0], ['1', 791.0, 797.0, false, false, true]]),
            $this->row([['B1 Vorstösse', 85.0, 204.0], ['Anzahl', 371.0, 404.0], ['45', 454.0, 467.0], ['50', 773.0, 786.0]]),
            $this->row([['B2 RRB', 85.0, 131.0], ['Anzahl', 371.0, 404.0], ['318', 448.0, 466.0], ['300', 766.0, 785.0]]),
            $this->row([['C3 Anfragen', 85.0, 262.0], ['Anzahl', 371.0, 404.0], ['343', 448.0, 467.0], ['400', 766.0, 785.0], ['2', 791.0, 797.0, false, false, true]]),
            $this->row([['D1 Mitglieder', 85.0, 291.0], ['Anzahl', 371.0, 404.0], ['132\'600', 426.0, 466.0], ['116\'090', 747.0, 786.0], ['3', 791.0, 797.0]]),
        ]);

        self::assertSame(['A1', 'Mitarbeitende', 'Anzahl', '628', '639', '1'], $this->texts($rows)[0]);
        self::assertSame(['B1', 'Vorstösse', 'Anzahl', '45', '50', ''], $this->texts($rows)[1]);
        self::assertSame(['D1', 'Mitglieder', 'Anzahl', '132\'600', '116\'090', '3'], $this->texts($rows)[4]);
        self::assertSame(CellAlignment::Right, $rows[0]->cells[4]->alignment);
    }

    /** bl-afp-2027-2030, page 179: the reader marked the references of all rows but one. */
    public function testALoneUnmarkedNumberBehindTheLastValueIsAReferenceWhenTheOtherRowsHaveMarkedOnes(): void
    {
        $marked = fn(string $label, string $first, string $last, string $reference): TableLine => $this->row([
            [$label, 85.0, 225.0], ['Anzahl', 371.0, 404.0], [$first, 448.0, 467.0], [$last, 767.0, 786.0], [$reference, 791.0, 797.0, false, false, true],
        ]);
        $rows = $this->build([
            $marked('F1 Erste Leistung', '628', '639', '1'),
            $marked('F3 Dritte Leistung', '45', '50', '3'),
            $marked('F4 Vierte Leistung', '318', '300', '4'),
            $this->row([['F2 Zweite Leistung', 85.0, 225.0], ['Anzahl', 371.0, 404.0], ['343', 448.0, 467.0], ['400', 767.0, 786.0], ['9', 791.0, 797.0]]),
        ]);

        self::assertSame(['F2', 'Zweite Leistung', 'Anzahl', '343', '400', '9'], $this->texts($rows)[3]);
    }

    public function testANarrowColumnOfNumbersInEveryRowStaysAColumn(): void
    {
        $rows = $this->build([
            $this->row([['Hauptleistung', 85.0, 225.0], ['628', 448.0, 467.0], ['639', 767.0, 786.0], ['1', 791.0, 797.0]]),
            $this->row([['Vorstösse', 85.0, 204.0], ['45', 454.0, 467.0], ['50', 773.0, 786.0], ['2', 791.0, 797.0]]),
            $this->row([['Beschwerden', 85.0, 131.0], ['318', 448.0, 466.0], ['300', 766.0, 785.0], ['7', 791.0, 797.0]]),
            $this->row([['Anfragen', 85.0, 262.0], ['343', 448.0, 467.0], ['400', 766.0, 785.0], ['3', 791.0, 797.0]]),
        ]);

        self::assertSame(['Hauptleistung', '628', '639', '1'], $this->texts($rows)[0]);
        self::assertSame(CellAlignment::Right, $rows[0]->cells[3]->alignment);
    }

    public function testASmallNumberInTheMiddleOfARowStaysACell(): void
    {
        $rows = $this->build([
            $this->row([['A1 Mitarbeitende', 85.0, 225.0], ['628', 448.0, 467.0], ['2', 500.0, 506.0], ['639', 767.0, 786.0]]),
            $this->row([['B1 Vorstösse', 85.0, 204.0], ['45', 454.0, 467.0], ['3', 500.0, 506.0], ['50', 773.0, 786.0]]),
            $this->row([['B2 RRB', 85.0, 131.0], ['318', 448.0, 466.0], ['4', 500.0, 506.0], ['300', 766.0, 785.0]]),
            $this->row([['C3 Anfragen', 85.0, 262.0], ['343', 448.0, 467.0], ['5', 500.0, 506.0], ['400', 766.0, 785.0]]),
        ]);

        self::assertSame(['A1', 'Mitarbeitende', '628', '2', '639'], $this->texts($rows)[0]);
        self::assertSame(['C3', 'Anfragen', '343', '5', '400'], $this->texts($rows)[3]);
    }

    public function testTheSameLowerCaseCellInEveryRowIsNoRunningText(): void
    {
        $rows = $this->build([
            $this->row([['Beitrag Kanton', 85.0, 200.0], ['jährlich', 300.0, 340.0], ['1’000', 440.0, 480.0]]),
            $this->row([['Beitrag Stadt', 85.0, 200.0], ['jährlich', 300.0, 340.0], ['2’000', 440.0, 480.0]]),
            $this->row([['Beitrag Bund', 85.0, 200.0], ['jährlich', 300.0, 340.0], ['3’000', 440.0, 480.0]]),
            $this->row([['Beitrag Dritte', 85.0, 200.0], ['jährlich', 300.0, 340.0], ['4’000', 440.0, 480.0]]),
        ]);

        self::assertSame(['Beitrag Kanton', 'jährlich', '1’000'], $this->texts($rows)[0]);
    }

    public function testTextAndAmountsOfOneColumnAreOneColumn(): void
    {
        $rows = $this->build([
            $this->row([['Strassen', 99.0, 160.0], ['-9’006', 440.0, 490.0], ['100.0%', 640.0, 690.0]]),
            $this->row([['Mobilien', 99.0, 160.0], ['-1’283', 440.0, 490.0], ['45.4%', 648.0, 690.0]]),
            $this->row([['Darlehen', 99.0, 160.0], ['-2’563', 440.0, 490.0], ['n.a.', 662.0, 690.0]]),
            $this->row([['Anlagen', 99.0, 160.0], ['-12’852', 432.0, 490.0], ['n.a.', 662.0, 690.0]]),
        ]);

        self::assertSame(['Strassen', '-9’006', '100.0%'], $this->texts($rows)[0]);
        self::assertSame(['Darlehen', '-2’563', 'n.a.'], $this->texts($rows)[2]);
    }

    public function testSparseColumnsBesideEachOtherStayTwo(): void
    {
        $rows = $this->build([
            $this->row([['Strassen', 99.0, 160.0], ['12', 470.0, 490.0]]),
            $this->row([['Mobilien', 99.0, 160.0], ['34', 470.0, 490.0]]),
            $this->row([['Darlehen', 99.0, 160.0], ['56', 570.0, 590.0]]),
            $this->row([['Anlagen', 99.0, 160.0], ['78', 570.0, 590.0]]),
        ]);

        self::assertSame(['Strassen', '12', ''], $this->texts($rows)[0]);
        self::assertSame(['Darlehen', '', '56'], $this->texts($rows)[2]);
    }

    public function testAmountsJoinedWithShortTextStayAColumnOfAmounts(): void
    {
        $rows = $this->build([
            $this->row([['Strassen', 99.0, 160.0], ['Budget', 420.0, 470.0], ['100.0%', 648.0, 690.0]]),
            $this->row([['Mobilien', 99.0, 160.0], ['Budget', 420.0, 470.0], ['45.4%', 648.0, 690.0]]),
            $this->row([['Darlehen', 99.0, 160.0], ['-2’563', 440.0, 490.0], ['n.a.', 662.0, 690.0]]),
            $this->row([['Anlagen', 99.0, 160.0], ['-12’852', 432.0, 490.0], ['n.a.', 662.0, 690.0]]),
        ]);

        self::assertSame([CellAlignment::Left, CellAlignment::Right, CellAlignment::Right], $this->alignments($rows[0]));
    }

    public function testAColumnThatJoinedRunningTextWithAmountsIsNotRightAligned(): void
    {
        $rows = $this->build([
            $this->row([['Strassen', 99.0, 160.0], ['Der Stellenaufbau wird abgeschlossen', 420.0, 700.0]]),
            $this->row([['Mobilien', 99.0, 160.0], ['Die Zunahme ist auf Projekte verteilt', 420.0, 700.0]]),
            $this->row([['Darlehen', 99.0, 160.0], ['-2’563', 440.0, 490.0]]),
            $this->row([['Anlagen', 99.0, 160.0], ['-12’852', 432.0, 490.0]]),
        ]);

        self::assertSame(CellAlignment::Left, $this->alignments($rows[0])[1]);
    }

    public function testJoiningColumnsDoesNotMakeThemRunningText(): void
    {
        $rows = $this->build([
            $this->row([['Clinnova', 77.0, 240.0], ['2024 - 2026', 327.0, 379.0], ['4’000', 426.0, 451.0]]),
            $this->row([['Spitäler', 77.0, 113.0], ['jährlich', 344.0, 380.0], ['2’300', 426.0, 451.0]]),
            $this->row([['Therapiebad', 77.0, 177.0], ['jährlich', 344.0, 380.0], ['1’161', 426.0, 451.0]]),
            $this->row([['TRAS', 77.0, 102.0], ['2025 - 2028', 327.0, 379.0], ['80', 440.0, 451.0]]),
        ]);

        self::assertCount(3, $rows[0]->cells);
    }

    public function testAmountsAreNotJoinedWithTheTextsBelowThem(): void
    {
        $rows = $this->build([
            $this->row([['Personal', 77.0, 140.0], ['1.282', 400.0, 440.0]]),
            $this->row([['Sachaufwand', 77.0, 170.0], ['0.225', 400.0, 440.0]]),
            $this->row([['1', 77.0, 85.0], ['Der Personalaufwand ist in diesen Jahren deutlich kleiner', 420.0, 800.0]]),
            $this->row([['2', 77.0, 85.0], ['Die Abweichung entsteht durch die Auflösung der Reserven', 420.0, 800.0]]),
        ]);

        self::assertCount(3, $rows[0]->cells);
        self::assertSame(CellAlignment::Right, $this->alignments($rows[0])[1]);
    }

    public function testARowAboveAHeaderOfOtherLabelsIsNoHeader(): void
    {
        $rows = $this->build([
            $this->row([['Posten', 77.0, 140.0, true], ['R 2025', 420.0, 450.0, true], ['B 2027', 500.0, 530.0, true]]),
            $this->row([['Stunden', 77.0, 140.0], ['91', 430.0, 450.0], ['100', 510.0, 530.0]]),
            $this->row([['Konto', 77.0, 130.0, true], ['B 2027', 420.0, 450.0, true], ['F 2028', 500.0, 530.0, true]]),
            $this->row([['Personal', 77.0, 140.0], ['12', 435.0, 450.0], ['13', 515.0, 530.0]]),
        ]);

        self::assertFalse($rows[0]->header);
    }

    public function testARepeatedHeaderAndASecondHeaderLineKeepTheHeader(): void
    {
        $rows = $this->build([
            $this->row([['Posten', 77.0, 140.0, true], ['Abw.', 420.0, 450.0, true], ['Abw.', 500.0, 530.0, true]]),
            $this->row([['Konto', 77.0, 130.0, true], ['VJ abs.', 415.0, 450.0, true], ['VJ %', 500.0, 530.0, true]]),
            $this->row([['Personal', 77.0, 140.0], ['12', 435.0, 450.0], ['13', 515.0, 530.0]]),
            $this->row([['Posten', 77.0, 140.0, true], ['Abw.', 420.0, 450.0, true], ['Abw.', 500.0, 530.0, true]]),
            $this->row([['Sachen', 77.0, 140.0], ['14', 435.0, 450.0], ['15', 515.0, 530.0]]),
        ]);

        self::assertTrue($rows[0]->header);
    }

    public function testAFirstRowThatIsNoHeaderIsSeenByTheRunningTextCheck(): void
    {
        $rows = $this->builder()->build([
            $this->row([['Posten', 77.0, 140.0, true], ['Der Aufwand wird über die Jahre', 420.0, 700.0, true]]),
            $this->row([['Alpha', 77.0, 130.0], ['sinkt weiter', 420.0, 490.0], ['1.0', 660.0, 680.0]]),
            $this->row([['Beta', 77.0, 120.0], ['und bleibt so', 420.0, 490.0], ['2.0', 660.0, 680.0]]),
            $this->row([['Gamma', 77.0, 130.0], ['Neu', 420.0, 450.0], ['3.0', 660.0, 680.0]]),
        ]);

        self::assertNull($rows);
    }

    private function builder(): TableBuilder
    {
        return new TableBuilder(new LineJoiner());
    }

    /**
     * @param non-empty-list<TableLine> $lines
     *
     * @return non-empty-list<TableRow>
     */
    private function build(array $lines): array
    {
        $rows = $this->builder()->build($lines);
        self::assertNotNull($rows, 'the lines are a table');

        return $rows;
    }

    /**
     * @param non-empty-list<TableLine> $lines
     *
     * @return non-empty-list<TableRow>
     */
    private function buildWithSparseColumns(array $lines): array
    {
        $rows = $this->builder()->buildWithSparseColumns($lines);
        self::assertNotNull($rows, 'the lines are a table with columns of single cells');

        return $rows;
    }

    /**
     * @return non-empty-list<TableLine> the table of school classes with the given mark under the first "Ist"
     */
    private function schoolClasses(string $mark, float $markLeft, float $markRight = 475.0): array
    {
        return [
            $this->row([['2024', 457.0, 475.0], ['2025', 512.0, 530.0], ['2026', 566.0, 584.0], ['2027', 621.0, 639.0]]),
            $this->row([['Einheit', 374.0, 399.0], ['Ist', 466.0, 475.0], ['Ist', 521.0, 530.0], ['Prognose', 549.0, 584.0], ['Prognose', 604.0, 639.0]]),
            $this->row([['Schulklassen', 77.0, 137.0], ['Anz.', 374.0, 395.0], ['304', 459.0, 475.0], ['408', 514.0, 530.0], ['310', 568.0, 584.0], ['310', 623.0, 639.0]]),
            $this->row([['Schulklassen mit Vermittlungsangebot', 77.0, 256.0], ['Anz.', 374.0, 395.0], [$mark, $markLeft, $markRight], ['181', 568.0, 584.0], ['181', 623.0, 639.0]]),
            $this->row([['Vermittlungsaufwand Schulklassen BS', 77.0, 255.0], ['Fr.', 374.0, 386.0], [$mark, $markLeft, $markRight], ['22’000', 554.0, 584.0], ['22’000', 609.0, 639.0]]),
        ];
    }

    /**
     * @param non-empty-list<array{0: string, 1: float, 2: float, 3?: bool, 4?: bool, 5?: bool}> $runs
     */
    private function row(array $runs): TableLine
    {
        return TableLine::row(0, $this->item(LayoutBuilder::lineWithRuns($runs, 200.0)));
    }

    /**
     * @param non-empty-list<array{0: string, 1: float, 2: float, 3?: bool, 4?: bool, 5?: bool}> $runs
     */
    private function continuation(array $runs): TableLine
    {
        return TableLine::continuation(0, $this->item(LayoutBuilder::lineWithRuns($runs, 200.0)));
    }

    /** The transfers of bl-afp-2027-2030, page 141: only one row has an account number under "Kt.". */
    public function testASingleCellBelowItsHeaderLabelIsAColumn(): void
    {
        $lines = [
            $this->row([['Kt.', 283.0, 298.0, true], ['R 2025', 331.0, 367.0, true], ['B 2026', 395.0, 431.0, true]]),
            $this->row([['Beitrag Archiv ehem. Fürstbistum', 85.0, 255.0], ['36', 283.0, 296.0], ['0.100', 336.0, 367.0], ['0.100', 400.0, 431.0]]),
            $this->row([['Total Transferaufwand', 85.0, 190.0, true], ['0.100', 336.0, 367.0, true], ['0.100', 400.0, 431.0, true]]),
            $this->row([['Total Transferertrag', 85.0, 190.0, true], ['0.100', 336.0, 367.0, true], ['0.100', 400.0, 431.0, true]]),
        ];

        $rows = $this->buildWithSparseColumns($lines);

        self::assertNull($this->builder()->build($lines), 'the normal build knows no column of one cell');
        self::assertSame(['Beitrag Archiv ehem. Fürstbistum', '36', '0.100', '0.100'], $this->texts($rows)[1]);
        self::assertSame(['Total Transferaufwand', '', '0.100', '0.100'], $this->texts($rows)[2]);
    }

    /**
     * The school classes of bs-budget-2027, page 80: one number under each "Ist", the other rows have a dash (moved
     * left a little here, so that it does not end where "304" ends). The other marks of a missing value are made up.
     */
    #[DataProvider('missingValueMarks')]
    public function testASingleNumberAboveMarksInTheSamePositionIsAColumn(string $mark): void
    {
        // The marks stand across the column, not at the edge of "304": else build() takes them for its cells.
        $lines = $this->schoolClasses($mark, 464.0, 470.0);
        $rows = $this->buildWithSparseColumns($lines);

        self::assertNull($this->builder()->build($lines), 'the year row anchors "408", nothing anchors "304"');

        self::assertSame(['Schulklassen', 'Anz.', '304', '408', '310', '310'], $this->texts($rows)[2]);
        self::assertSame(['Schulklassen mit Vermittlungsangebot', 'Anz.', $mark, '', '181', '181'], $this->texts($rows)[3]);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function missingValueMarks(): iterable
    {
        foreach (['-', '–', '—', 'n.a.', 'n.v.', 'k.A.', 'x'] as $mark) {
            yield $mark => [$mark];
        }
    }

    public function testAMarkBesideTheSingleCellDoesNotShareItsColumn(): void
    {
        // "Kt." is wide enough to cover a dash that stands left of an amount column and not below "36".
        $total = static fn(string $label): array => [[$label, 85.0, 190.0, true], ['-', 318.0, 323.0, true], ['0.100', 400.0, 431.0, true]];

        self::assertNull($this->builder()->buildWithSparseColumns([
            $this->row([['Kt.', 270.0, 326.0, true], ['R 2025', 331.0, 367.0, true], ['B 2026', 395.0, 431.0, true]]),
            $this->row([['Beitrag Archiv', 85.0, 160.0], ['36', 283.0, 296.0], ['12’000’000', 319.0, 367.0], ['0.100', 400.0, 431.0]]),
            $this->row($total('Total Aufwand')),
            $this->row($total('Total Ertrag')),
        ]));
    }

    public function testASingleCellWithoutAHeaderLabelOverItIsNoColumn(): void
    {
        self::assertNull($this->builder()->buildWithSparseColumns([
            $this->row([['R 2025', 331.0, 367.0, true], ['B 2026', 395.0, 431.0, true]]),
            $this->row([['Beitrag Archiv ehem. Fürstbistum', 85.0, 255.0], ['36', 283.0, 296.0], ['0.100', 336.0, 367.0], ['0.100', 400.0, 431.0]]),
            $this->row([['Total Transferaufwand', 85.0, 190.0, true], ['0.100', 336.0, 367.0, true], ['0.100', 400.0, 431.0, true]]),
            $this->row([['Total Transferertrag', 85.0, 190.0, true], ['0.100', 336.0, 367.0, true], ['0.100', 400.0, 431.0, true]]),
        ]));
    }

    public function testASingleCellUnderALabelThatAlsoCoversOtherTextIsNoColumn(): void
    {
        $total = static fn(string $label): array => [[$label, 85.0, 160.0, true], ['netto', 262.0, 290.0], ['0.100', 336.0, 367.0, true], ['0.100', 400.0, 431.0, true]];

        self::assertNull($this->builder()->buildWithSparseColumns([
            $this->row([['Kontogruppe', 256.0, 298.0, true], ['R 2025', 331.0, 367.0, true], ['B 2026', 395.0, 431.0, true]]),
            $this->row([['Beitrag Archiv', 85.0, 160.0], ['36', 283.0, 296.0], ['0.100', 336.0, 367.0], ['0.100', 400.0, 431.0]]),
            $this->row($total('Total Aufwand')),
            $this->row($total('Total Ertrag')),
        ]));
    }

    public function testALabelThatOnlyTouchesTheNextColumnStillStandsOverTheSingleCell(): void
    {
        $rows = $this->buildWithSparseColumns([
            $this->row([['Kontonummer', 283.0, 340.0, true], ['R 2025', 345.0, 367.0, true], ['B 2026', 395.0, 431.0, true]]),
            $this->row([['Beitrag Archiv ehem. Fürstbistum', 85.0, 255.0], ['36', 283.0, 296.0], ['0.100', 336.0, 367.0], ['0.100', 400.0, 431.0]]),
            $this->row([['Total Transferaufwand', 85.0, 190.0, true], ['0.100', 336.0, 367.0, true], ['0.100', 400.0, 431.0, true]]),
            $this->row([['Total Transferertrag', 85.0, 190.0, true], ['0.100', 336.0, 367.0, true], ['0.100', 400.0, 431.0, true]]),
        ]);

        self::assertSame(['Beitrag Archiv ehem. Fürstbistum', '36', '0.100', '0.100'], $this->texts($rows)[1]);
    }

    public function testAnIndentedLabelUnderAHeaderLabelStaysInTheLabelColumn(): void
    {
        $total = static fn(string $label): array => [[$label, 85.0, 160.0, true], ['0.100', 336.0, 367.0, true], ['0.100', 400.0, 431.0, true]];

        $rows = $this->buildWithSparseColumns([
            $this->row([['Art', 215.0, 240.0, true], ['Kt.', 283.0, 298.0, true], ['R 2025', 331.0, 367.0, true], ['B 2026', 395.0, 431.0, true]]),
            $this->row([['davon netto', 200.0, 262.0], ['36', 283.0, 296.0], ['0.100', 336.0, 367.0], ['0.100', 400.0, 431.0]]),
            $this->row($total('Total Aufwand')),
            $this->row($total('Total Ertrag')),
        ]);

        self::assertSame(['davon netto', '36', '0.100', '0.100'], $this->texts($rows)[1]);
    }

    public function testTwoNumbersDrawnOverEachOtherAtOneColumnGetNoSecondColumn(): void
    {
        // "5" overlaps the amount and ends 3 pixels right of it; "Nr." covers only the "5".
        $total = static fn(string $label): array => [[$label, 85.0, 190.0, true], ['0.100', 336.0, 367.0, true], ['0.100', 420.0, 451.0, true]];

        self::assertNull($this->builder()->buildWithSparseColumns([
            $this->row([['R 2025', 331.0, 360.0, true], ['Nr.', 366.0, 392.0, true], ['B 2026', 420.0, 451.0, true]]),
            $this->row([['Beitrag Archiv', 85.0, 160.0], ['0.100', 336.0, 367.0], ['5', 363.0, 370.0], ['0.100', 420.0, 451.0]]),
            $this->row($total('Total Aufwand')),
            $this->row($total('Total Ertrag')),
        ]));
    }

    public function testASingleCellOfARowWithoutAnyAmountIsNoColumn(): void
    {
        self::assertNull($this->builder()->buildWithSparseColumns([
            $this->row([['Kt.', 283.0, 298.0, true], ['R 2025', 331.0, 367.0, true], ['B 2026', 395.0, 431.0, true]]),
            $this->row([['Total Transferaufwand', 85.0, 190.0, true], ['0.100', 336.0, 367.0, true], ['0.100', 400.0, 431.0, true]]),
            $this->row([['Einheit', 85.0, 120.0], ['neu', 274.0, 292.0]]),
            $this->row([['Total Transferertrag', 85.0, 190.0, true], ['0.100', 336.0, 367.0, true], ['0.100', 400.0, 431.0, true]]),
        ]));
    }

    /** The notes of the accounts of the BVB (26.0720.01): the number of a note stands alone beside its label. */
    public function testASingleNumberInARowWithoutOtherAmountsIsAColumn(): void
    {
        $item = static fn(string $label, bool $bold = false): array => [[$label, 130.0, 330.0, $bold], ['104 161', 640.0, 690.0, $bold], ['98 649', 750.0, 800.0, $bold]];

        $rows = $this->buildWithSparseColumns([
            $this->row([['Note', 70.0, 100.0, true], ['Details zu', 130.0, 195.0, true], ['2025', 660.0, 690.0, true], ['2024', 770.0, 800.0, true]]),
            $this->row([['1', 70.0, 78.0, true], ['Verkehrserlöse', 130.0, 230.0, true]]),
            $this->row($item('Ticketverkäufe')),
            $this->row($item('Beiträge der öffentlichen Hand')),
            $this->row($item('Verkehrserlöse', true)),
        ]);

        self::assertSame(['1', 'Verkehrserlöse', '', ''], $this->texts($rows)[1]);
    }

    public function testASingleCellAtTheFootnoteReferencesIsNoColumn(): void
    {
        $total = static fn(string $label, array ...$reference): array => [[$label, 85.0, 190.0, true], ['0.100', 336.0, 367.0, true], ['0.100', 400.0, 431.0, true], ...$reference];

        self::assertNull($this->builder()->buildWithSparseColumns([
            $this->row([['R 2025', 331.0, 367.0, true], ['B 2026', 395.0, 431.0, true], ['Nr.', 770.0, 800.0, true]]),
            $this->row([['Beitrag Archiv', 85.0, 160.0], ['0.100', 336.0, 367.0], ['0.100', 400.0, 431.0], ['*)', 787.0, 798.0]]),
            $this->row($total('Total Aufwand', ['2', 791.0, 797.0, false, false, true])),
            $this->row($total('Total Ertrag')),
        ]));
    }

    public function testASingleLongTextUnderALabelIsNoColumn(): void
    {
        self::assertNull($this->builder()->buildWithSparseColumns([
            $this->row([['Bemerkung', 250.0, 310.0, true], ['R 2025', 431.0, 467.0, true], ['B 2026', 495.0, 531.0, true]]),
            $this->row([['Beitrag Archiv', 85.0, 160.0], ['läuft mit dem Ende des Jahres aus', 250.0, 400.0], ['0.100', 436.0, 467.0], ['0.100', 500.0, 531.0]]),
            $this->row([['Total Aufwand', 85.0, 160.0, true], ['0.100', 436.0, 467.0, true], ['0.100', 500.0, 531.0, true]]),
            $this->row([['Total Ertrag', 85.0, 160.0, true], ['0.100', 436.0, 467.0, true], ['0.100', 500.0, 531.0, true]]),
        ]));
    }

    public function testATableWithoutAHeaderIsNotBuiltWithSparseColumns(): void
    {
        $row = fn(string $label): TableLine => $this->row([[$label, 85.0, 190.0], ['0.100', 336.0, 367.0], ['0.100', 400.0, 431.0]]);
        $lines = [$row('Aufwand'), $row('Ertrag'), $row('Saldo')];

        self::assertNotNull($this->builder()->build($lines));
        self::assertNull($this->builder()->buildWithSparseColumns($lines));
    }

    /** The top of the income statement of bs-budget-2027, page 103: two header rows, only one label of them bold. */
    public function testEveryLeadingRowOfLabelsAboveAmountsIsAHeaderRow(): void
    {
        $rows = $this->build([
            $this->row([['in 1’000 Franken', 85.0, 146.0], ['2025', 370.0, 388.0], ['2026', 441.0, 459.0], ['2027', 513.0, 531.0, true], ['Abweichungen', 760.0, 814.0]]),
            $this->row([['Rechnung', 350.0, 388.0], ['Budget', 434.0, 460.0], ['Budget', 503.0, 531.0, true], ['B27/B26', 641.0, 673.0], ['B27/R25', 782.0, 814.0]]),
            $this->row([['30 Personalaufwand', 85.0, 179.0], ['-11’862.9', 346.0, 388.0], ['-14’164.2', 417.0, 459.0], ['-14’273.0', 489.0, 531.0], ['-108.7', 574.0, 603.0], ['-0.8%', 647.0, 673.0], ['-2’410.0', 707.0, 744.0], ['-20.3%', 782.0, 814.0]]),
            $this->row([['31 Sach- und Betriebsaufwand', 85.0, 227.0], ['-13’895.8', 346.0, 388.0], ['-15’045.1', 417.0, 459.0], ['-14’955.9', 489.0, 531.0], ['89.2', 584.0, 603.0], ['0.6%', 651.0, 673.0], ['-1’060.1', 707.0, 744.0], ['-7.6%', 788.0, 814.0]]),
            $this->row([['36 Transferaufwand', 85.0, 177.0], ['-625.4', 359.0, 388.0], ['-618.6', 431.0, 460.0], ['-639.6', 503.0, 532.0], ['-21.0', 580.0, 603.0], ['-3.4%', 647.0, 673.0], ['-14.2', 721.0, 744.0], ['-2.3%', 788.0, 814.0]]),
        ]);

        self::assertSame([true, true, false, false, false], array_map(static fn(TableRow $row): bool => $row->header, $rows));
        self::assertSame(['Rechnung', 'Budget', 'Budget'], array_slice($this->texts($rows)[1], 2, 3));
    }

    /** bs-budget-2027, page 246: "Ist" stands under the years, not in the column of the row labels. */
    public function testASecondHeaderLineGoesOverItsColumnsNotIntoTheLabelColumn(): void
    {
        $rows = $this->build([
            $this->row([['2023', 504.0, 522.0], ['2024', 575.0, 593.0], ['2025', 646.0, 664.0], ['2026', 718.0, 736.0], ['2027', 789.0, 807.0, true]]),
            $this->row([['Ist', 514.0, 523.0], ['Ist', 585.0, 594.0], ['Ist', 656.0, 665.0], ['Prognose', 701.0, 736.0], ['Prognose', 769.0, 807.0, true]]),
            $this->row([['Vollzeitstellen (inkl. refinanzierte Stellen 100%)', 77.0, 295.0], ['205.3', 498.0, 523.0], ['222.9', 569.0, 594.0], ['236.7', 640.0, 665.0], ['249.4', 711.0, 736.0], ['250.0', 783.0, 808.0]]),
            $this->row([['Vollzeitstellen (Headcount 100%)', 77.0, 231.0], ['40.7', 503.0, 522.0], ['43.2', 574.0, 593.0], ['44.4', 646.0, 665.0], ['45.1', 717.0, 736.0], ['46.1', 788.0, 807.0]]),
            $this->row([['Vollzeitstellen (Headcount ohne Lehre)', 77.0, 250.0], ['39.0', 503.0, 522.0], ['40.0', 574.0, 593.0], ['41.0', 646.0, 665.0], ['42.0', 717.0, 736.0], ['43.0', 788.0, 807.0]]),
        ]);

        self::assertSame(['', '2023', '2024', '2025', '2026', '2027'], $this->texts($rows)[0]);
        self::assertSame(['', 'Ist', 'Ist', 'Ist', 'Prognose', 'Prognose'], $this->texts($rows)[1]);
        self::assertSame([true, true, false, false, false], array_map(static fn(TableRow $row): bool => $row->header, $rows));
    }

    public function testATwoLineHeaderOfTextColumnsStaysAsItIs(): void
    {
        $rows = $this->build([
            $this->row([['Name', 102.0, 154.0], ['Ort', 484.0, 512.0]]),
            $this->row([['Verein Alpha', 102.0, 206.0], ['Liestal', 484.0, 530.0]]),
            $this->row([['Verein Beta', 102.0, 200.0], ['Basel', 484.0, 520.0]]),
        ]);

        self::assertSame([false, false, false], array_map(static fn(TableRow $row): bool => $row->header, $rows));
    }

    /** The indicators of bl-afp-2027-2030, page 163: the first row below the bold header is a row of ratings. */
    public function testARowOfTextsBelowABoldHeaderIsNoHeaderRow(): void
    {
        $rows = $this->build([
            $this->row([['Einheit', 500.0, 550.0, true], ['R 2025', 600.0, 640.0, true], ['B 2026', 660.0, 700.0, true]]),
            $this->row([['A1 Rating', 85.0, 200.0], ['Code', 522.0, 550.0], ['AAA', 615.0, 640.0], ['AAA', 675.0, 700.0]]),
            $this->row([['B1 Mitberichte', 85.0, 180.0], ['Anzahl', 510.0, 550.0], ['302', 620.0, 640.0], ['330', 680.0, 700.0]]),
            $this->row([['C1 Belege', 85.0, 180.0], ['Anzahl', 510.0, 550.0], ['5’726', 610.0, 640.0], ['5’800', 670.0, 700.0]]),
        ]);

        self::assertSame([true, false, false, false], array_map(static fn(TableRow $row): bool => $row->header, $rows));
        self::assertSame(['A1', 'Rating', 'Code', 'AAA', 'AAA'], $this->texts($rows)[1]);
    }

    /**
     * The income statement of bs-budget-2027, page 103: "B27/B26" and "B27/R25" are right-aligned over an amount and a
     * percentage, "Abweichungen" over both pairs. The reference reads each above its first column.
     */
    public function testALabelOverSeveralColumnsStandsAboveItsFirstColumn(): void
    {
        $rows = $this->build([
            $this->row([['in 1’000 Franken', 85.0, 146.0], ['2025', 370.0, 388.0], ['2026', 441.0, 459.0], ['2027', 513.0, 531.0, true], ['Abweichungen', 760.0, 814.0]]),
            $this->row([['Rechnung', 350.0, 388.0], ['Budget', 434.0, 460.0], ['Budget', 503.0, 531.0, true], ['B27/B26', 641.0, 673.0], ['B27/R25', 782.0, 814.0]]),
            $this->row([['30 Personalaufwand', 85.0, 179.0], ['-11’862.9', 346.0, 388.0], ['-14’164.2', 417.0, 459.0], ['-14’273.0', 489.0, 531.0], ['-108.7', 574.0, 603.0], ['-0.8%', 647.0, 673.0], ['-2’410.0', 707.0, 744.0], ['-20.3%', 782.0, 814.0]]),
            $this->row([['31 Sach- und Betriebsaufwand', 85.0, 227.0], ['-13’895.8', 346.0, 388.0], ['-15’045.1', 417.0, 459.0], ['-14’955.9', 489.0, 531.0], ['89.2', 584.0, 603.0], ['0.6%', 651.0, 673.0], ['-1’060.1', 707.0, 744.0], ['-7.6%', 788.0, 814.0]]),
            $this->row([['36 Transferaufwand', 85.0, 177.0], ['-625.4', 359.0, 388.0], ['-618.6', 431.0, 460.0], ['-639.6', 503.0, 532.0], ['-21.0', 580.0, 603.0], ['-3.4%', 647.0, 673.0], ['-14.2', 721.0, 744.0], ['-2.3%', 788.0, 814.0]]),
        ]);

        self::assertSame(['', 'in 1’000 Franken', '2025', '2026', '2027', 'Abweichungen', '', '', ''], $this->texts($rows)[0]);
        self::assertSame(['', '', 'Rechnung', 'Budget', 'Budget', 'B27/B26', '', 'B27/R25', ''], $this->texts($rows)[1]);
    }

    /** bs-budget-2027, page 46: "Abweichung" spans an amount and a percentage, "Ausblick" the three years of the outlook. */
    public function testLabelsBesideEachOtherEachStandAboveTheirOwnColumns(): void
    {
        $rows = $this->build([
            $this->row([['in Mio. Franken', 77.0, 133.0], ['2025', 350.0, 368.0], ['2026', 413.0, 431.0], ['2027', 476.0, 494.0, true], ['Abweichung', 574.0, 619.0], ['Ausblick', 775.0, 805.0]]),
            $this->row([['Rechnung', 330.0, 368.0], ['Budget', 405.0, 431.0], ['Budget', 466.0, 494.0, true], ['B27/26', 593.0, 619.0], ['2028', 664.0, 682.0], ['2029', 726.0, 744.0], ['2030', 789.0, 807.0]]),
            $this->row([['30 Personalaufwand', 77.0, 171.0], ['-87.1', 345.0, 368.0], ['-86.1', 408.0, 431.0], ['-88.6', 471.0, 494.0], ['-2.4', 540.0, 558.0], ['-2.8%', 593.0, 619.0], ['-89.1', 659.0, 682.0], ['-89.8', 721.0, 744.0], ['-90.8', 784.0, 807.0]]),
            $this->row([['31 Sach- und Betriebsaufwand', 77.0, 219.0], ['-87.1', 345.0, 368.0], ['-54.5', 408.0, 431.0], ['-58.9', 471.0, 494.0], ['-4.3', 540.0, 558.0], ['-7.9%', 593.0, 619.0], ['-61.3', 659.0, 682.0], ['-58.6', 721.0, 744.0], ['-57.3', 784.0, 807.0]]),
            $this->row([['36 Transferaufwand', 77.0, 169.0], ['-102.1', 339.0, 368.0], ['-109.3', 403.0, 432.0], ['-111.7', 466.0, 495.0], ['-2.4', 540.0, 558.0], ['-2.2%', 593.0, 619.0], ['-113.4', 654.0, 683.0], ['-117.9', 716.0, 745.0], ['-117.9', 778.0, 807.0]]),
        ]);

        self::assertSame(['', 'in Mio. Franken', '2025', '2026', '2027', 'Abweichung', '', 'Ausblick', '', ''], $this->texts($rows)[0]);
        self::assertSame(['', '', 'Rechnung', 'Budget', 'Budget', 'B27/26', '', '2028', '2029', '2030'], $this->texts($rows)[1]);
    }

    public function testASecondHeaderLineBelowAFullRowDoesNotMoveItsLabels(): void
    {
        $rows = $this->build([
            $this->row([['B 2027', 460.0, 495.0, true], ['Abw.', 522.0, 550.0, true], ['Abw.', 568.0, 596.0, true]]),
            $this->row([['VJ abs.', 511.0, 550.0, true], ['VJ %', 568.0, 596.0, true]]),
            $this->row([['Personal', 85.0, 186.0], ['4.095', 463.0, 494.0], ['0.220', 519.0, 550.0], ['6%', 579.0, 597.0]]),
            $this->row([['Sachaufwand', 85.0, 200.0], ['1.271', 464.0, 495.0], ['-2.250', 519.0, 550.0], ['-64%', 569.0, 596.0]]),
            $this->row([['Transfer', 85.0, 183.0], ['79.981', 457.0, 495.0], ['-31.529', 513.0, 551.0], ['-28%', 569.0, 596.0]]),
        ]);

        self::assertSame(['', '', 'VJ abs.', 'VJ %'], $this->texts($rows)[1]);
    }

    /** 26.0555.01, page 18: "Fr." stands over the totals; the column of the single amounts left of it is no pair. */
    public function testALabelOverTotalsBesideAColumnOfSingleAmountsStays(): void
    {
        $rows = $this->build([
            $this->row([['BKP', 85.0, 115.0, true], ['Kostenposition (gerundet)', 150.0, 330.0, true], ['Fr.', 780.0, 800.0, true]]),
            $this->row([['1', 85.0, 93.0], ['Vorbereitungsarbeiten', 150.0, 300.0], ['494´000', 745.0, 800.0]]),
            $this->row([['Baustelleneinrichtung', 150.0, 290.0], ['46’000', 640.0, 690.0]]),
            $this->row([['Rodungen', 150.0, 230.0], ['313’000', 635.0, 690.0]]),
            $this->row([['2', 85.0, 93.0], ['Werkleitungen', 150.0, 250.0], ['59’000', 752.0, 800.0]]),
        ]);

        self::assertSame('Fr.', $this->texts($rows)[0][3]);
    }

    /** bs-budget-2027, page 71: all percentages of the first pair are "n.a.". */
    public function testALabelOverAPairWithoutAPercentageStandsAboveItsFirstColumn(): void
    {
        $rows = $this->build([
            $this->row([['in 1’000 Franken', 85.0, 146.0], ['2027', 513.0, 531.0, true], ['Abweichungen', 760.0, 814.0]]),
            $this->row([['Budget', 503.0, 531.0, true], ['B27/B26', 641.0, 673.0], ['B27/R25', 782.0, 814.0]]),
            $this->row([['506 Mobilien', 85.0, 146.0], ['0.0', 518.0, 532.0], ['0.0', 589.0, 603.0], ['n.a.', 656.0, 673.0], ['20.8', 725.0, 744.0], ['100.0%', 781.0, 814.0]]),
            $this->row([['50 Sachanlagen', 85.0, 157.0], ['0.0', 518.0, 532.0], ['0.0', 589.0, 603.0], ['n.a.', 656.0, 673.0], ['20.8', 725.0, 744.0], ['100.0%', 781.0, 814.0]]),
            $this->row([['5 Investitionsausgaben', 85.0, 190.0], ['0.0', 518.0, 532.0], ['0.0', 589.0, 603.0], ['n.a.', 656.0, 673.0], ['20.8', 725.0, 744.0], ['100.0%', 781.0, 814.0]]),
        ]);

        self::assertSame(['in 1’000 Franken', '2027', 'Abweichungen', '', '', ''], $this->texts($rows)[0]);
        self::assertSame(['', 'Budget', 'B27/B26', '', 'B27/R25', ''], $this->texts($rows)[1]);
    }

    /** The headcount of bl-afp-2027-2030, page 151: the column headings stand closer than a column gap. */
    public function testHeaderLabelsThatStandCloseGoOverTheirOwnColumns(): void
    {
        $rows = $this->build([
            $this->row([['Stellen', 331.0, 371.0, true], ['Stellenplan', 373.0, 433.0, true], ['Stellenplan', 437.0, 497.0, true], ['Abw.', 522.0, 550.0, true]]),
            $this->row([['2025', 342.0, 367.0, true], ['2026', 405.0, 433.0, true], ['2027', 472.0, 497.0, true], ['VJ abs.', 511.0, 550.0, true]]),
            $this->row([['Unbefristete Stellen', 87.0, 187.0], ['410.9', 335.0, 365.0], ['467.0', 401.0, 432.0], ['495.9', 465.0, 496.0], ['28.9', 524.0, 549.0]]),
            $this->row([['Befristete Stellen', 87.0, 173.0], ['12.5', 341.0, 365.0], ['5.4', 414.0, 433.0], ['9.8', 478.0, 497.0], ['4.4', 530.0, 549.0]]),
            $this->row([['Ausbildungsstellen', 87.0, 181.0], ['37.2', 340.0, 365.0], ['41.8', 408.0, 433.0], ['42.6', 472.0, 497.0], ['0.8', 530.0, 549.0]]),
        ]);

        self::assertSame(['', 'Stellen', 'Stellenplan', 'Stellenplan', 'Abw.'], $this->texts($rows)[0]);
        self::assertSame(['', '2025', '2026', '2027', 'VJ abs.'], $this->texts($rows)[1]);
    }

    /** bl-afp-2027-2030, page 169: "B" heads the column of margin numbers, pdftohtml joins it to the year. */
    public function testTheTabLetterOfTheMarginGoesOverTheMarginNumbers(): void
    {
        $rows = $this->build([
            $this->row([['Kt. Bezeichnung', 85.0, 172.0, true], ['F 2029', 688.0, 726.0, true], ['F 2030 B', 752.0, 801.0, true]]),
            $this->row([['30 Personalaufwand', 85.0, 186.0], ['4.137', 692.0, 723.0], ['4.137', 756.0, 787.0], ['1', 791.0, 797.0]]),
            $this->row([['31 Sachaufwand', 85.0, 180.0], ['1.651', 691.0, 722.0], ['1.921', 755.0, 786.0], ['2', 791.0, 797.0]]),
            $this->row([['36 Transferaufwand', 85.0, 183.0], ['59.705', 685.0, 723.0], ['56.091', 749.0, 787.0], ['3', 791.0, 797.0]]),
        ]);

        self::assertSame(['Kt.', 'Bezeichnung', 'F 2029', 'F 2030', 'B'], $this->texts($rows)[0]);
    }

    /**
     * bl-afp-2027-2030, page 201 (upper table): the numbers in the margin are marked references, so they are no column
     * of the body; the "B" of the header still stands over them and heads their column.
     */
    public function testTheTabLetterOfTheHeaderHeadsTheColumnOfMarkedReferences(): void
    {
        $rows = $this->build([
            $this->row([['Kt.', 283.0, 298.0, true], ['F 2029', 688.0, 726.0, true], ['F 2030', 752.0, 788.0, true], ['B', 793.0, 800.0, true]]),
            $this->row([['Verbandsbeiträge', 85.0, 172.0], ['36', 283.0, 296.0], ['0.011', 693.0, 722.0], ['0.011', 757.0, 786.0]]),
            $this->row([['Arbeitslosenversicherung', 85.0, 211.0], ['36', 283.0, 296.0], ['6.262', 691.0, 722.0], ['6.262', 755.0, 786.0], ['1', 793.0, 799.0, false, false, true]]),
            $this->row([['Wirtschaft', 85.0, 137.0], ['46', 283.0, 296.0], ['-0.269', 691.0, 722.0], ['-0.269', 755.0, 786.0], ['2', 793.0, 799.0, false, false, true]]),
        ]);

        self::assertSame(['', 'Kt.', 'F 2029', 'F 2030', 'B'], $this->texts($rows)[0]);
        self::assertSame(['Arbeitslosenversicherung', '36', '6.262', '6.262', '1'], $this->texts($rows)[2]);
    }

    /** The same header with the letter joined to the year in one run, as pdftohtml sets it on some pages. */
    public function testTheTabLetterJoinedToTheYearHeadsTheColumnOfMarkedReferences(): void
    {
        $rows = $this->build([
            $this->row([['Kt.', 283.0, 298.0, true], ['F 2029', 688.0, 726.0, true], ['F 2030 B', 752.0, 800.0, true]]),
            $this->row([['Verbandsbeiträge', 85.0, 172.0], ['36', 283.0, 296.0], ['0.011', 693.0, 722.0], ['0.011', 757.0, 786.0]]),
            $this->row([['Arbeitslosenversicherung', 85.0, 211.0], ['36', 283.0, 296.0], ['6.262', 691.0, 722.0], ['6.262', 755.0, 786.0], ['1', 793.0, 799.0, false, false, true]]),
            $this->row([['Wirtschaft', 85.0, 137.0], ['46', 283.0, 296.0], ['-0.269', 691.0, 722.0], ['-0.269', 755.0, 786.0], ['2', 793.0, 799.0, false, false, true]]),
        ]);

        self::assertSame(['', 'Kt.', 'F 2029', 'F 2030', 'B'], $this->texts($rows)[0]);
    }

    /** The letter is taken off only when the label before it does not stand over the references itself. */
    public function testALabelThatStandsOverTheReferencesKeepsItsLetter(): void
    {
        $rows = $this->build([
            $this->row([['Kt.', 283.0, 298.0, true], ['F 2029', 688.0, 726.0, true], ['F 2030 B', 752.0, 800.0, true]]),
            $this->row([['Verbandsbeiträge', 85.0, 172.0], ['36', 283.0, 296.0], ['0.011', 693.0, 722.0], ['0.011', 757.0, 786.0]]),
            $this->row([['Arbeitslosenversicherung', 85.0, 211.0], ['36', 283.0, 296.0], ['6.262', 691.0, 722.0], ['6.262', 755.0, 786.0], ['1', 740.0, 799.0, false, false, true]]),
            $this->row([['Wirtschaft', 85.0, 137.0], ['46', 283.0, 296.0], ['-0.269', 691.0, 722.0], ['-0.269', 755.0, 786.0], ['2', 793.0, 799.0, false, false, true]]),
        ]);

        self::assertSame(['', 'Kt.', 'F 2029', 'F 2030 B', ''], $this->texts($rows)[0]);
    }

    /** A decimal under a decimal in the last column of figures is no rest of a list of references. */
    public function testADecimalUnderADecimalIsNotJoinedAsAListOfReferences(): void
    {
        $rows = $this->build([
            $this->row([['Posten', 85.0, 140.0, true], ['Anzahl', 420.0, 470.0, true], ['Quote', 520.0, 580.0, true]]),
            $this->row([['Personal', 85.0, 140.0], ['12', 450.0, 470.0], ['12,5', 556.0, 580.0]]),
            $this->continuation([['3,0', 556.0, 580.0]]),
            $this->row([['Sachen', 85.0, 140.0], ['14', 450.0, 470.0], ['15,5', 556.0, 580.0]]),
            $this->row([['Material', 85.0, 140.0], ['15', 450.0, 470.0], ['16,5', 556.0, 580.0]]),
        ]);

        self::assertStringNotContainsString('12,53,0', implode(' ', array_map(static fn(array $texts): string => implode(' ', $texts), $this->texts($rows))));
    }

    /** A label that ends in a letter stays whole over a column of values even where references stand beside the table. */
    public function testALabelWithALetterStaysWholeBesideMarkedReferences(): void
    {
        $rows = $this->build([
            $this->row([['Posten', 85.0, 140.0, true], ['Gruppe A', 420.0, 480.0, true], ['Gruppe B', 520.0, 580.0, true]]),
            $this->row([['Personal', 85.0, 140.0], ['12', 462.0, 480.0], ['13', 562.0, 580.0], ['1', 590.0, 596.0, false, false, true]]),
            $this->row([['Sachen', 85.0, 140.0], ['14', 462.0, 480.0], ['15', 562.0, 580.0]]),
        ]);

        self::assertSame(['Posten', 'Gruppe A', 'Gruppe B', ''], $this->texts($rows)[0]);
    }

    /**
     * zh-budgetentwurf-2027, page 10 (Budgetentwurf 2027, annex 2): a bold group title is no wrapped label of the row
     * below it, although that row starts in lower case.
     */
    public function testABoldGroupTitleIsNotJoinedToTheRowBelowItThatStartsInLowerCase(): void
    {
        $rows = $this->build([
            $this->row([['Budgetkredit Erfolgsrechnung', 41.0, 225.0], ['–121 280 909', 715.0, 801.0]]),
            $this->row([['Budgetkredit Investitionsrechnung', 41.0, 251.0], ['–5 000 000', 730.0, 801.0]]),
            $this->row([['9800 Legate', 41.0, 124.0, true]]),
            $this->row([['Budgetkredit Erfolgsrechnung', 41.0, 225.0], ['–1 058 429', 730.0, 801.0]]),
            $this->row([['Budgetkredit Investitionsrechnung', 41.0, 251.0], ['0', 789.0, 800.0]]),
            $this->row([['9510 Universitätsspital Zürich', 41.0, 235.0, true]]),
            $this->row([['geplanter Gewinn (+) / Verlust (–)', 41.0, 241.0], ['23 536 195', 729.0, 800.0]]),
            $this->row([['geplante Investitionsausgaben', 41.0, 228.0], ['–167 934 880', 715.0, 801.0]]),
        ]);

        self::assertSame(['9510 Universitätsspital Zürich', ''], $this->texts($rows)[5]);
        self::assertSame(['geplanter Gewinn (+) / Verlust (–)', '23 536 195'], $this->texts($rows)[6]);
    }

    /** A label of two lines in the same weight, the second starting in lower case, is still one label. */
    public function testALabelOfTwoLinesInOneWeightStaysOneLabel(): void
    {
        $rows = $this->build([
            $this->row([['Beiträge an die Gemeinden', 41.0, 225.0], ['12', 730.0, 750.0]]),
            $this->row([['Verband der Gemeinden für', 41.0, 241.0]]),
            $this->row([['die Landwirtschaft', 41.0, 228.0], ['34', 730.0, 750.0]]),
            $this->row([['Übriges', 41.0, 120.0], ['56', 730.0, 750.0]]),
        ]);

        self::assertSame(['Verband der Gemeinden für die Landwirtschaft', '34'], $this->texts($rows)[1]);
    }

    public function testALabelThatEndsInALetterStaysWholeOverAColumnOfValues(): void
    {
        $rows = $this->build([
            $this->row([['Posten', 85.0, 140.0, true], ['Gruppe A', 420.0, 480.0, true], ['Gruppe B', 520.0, 580.0, true]]),
            $this->row([['Personal', 85.0, 140.0], ['12', 462.0, 480.0], ['13', 562.0, 580.0]]),
            $this->row([['Sachen', 85.0, 140.0], ['14', 462.0, 480.0], ['15', 562.0, 580.0]]),
        ]);

        self::assertSame(['Posten', 'Gruppe A', 'Gruppe B'], $this->texts($rows)[0]);
    }

    /** bl-afp-2027-2030, page 147: no explanation is printed beside this table, so no column is there for "B". */
    public function testATabLetterOverNoColumnStaysWithTheLabelBeforeIt(): void
    {
        $rows = $this->build([
            $this->row([['Stellen', 330.0, 370.0, true], ['Stellenplan', 371.0, 431.0, true], ['B', 440.0, 448.0, true]]),
            $this->row([['2025', 342.0, 367.0, true], ['2026', 404.0, 432.0, true]]),
            $this->row([['Unbefristete Stellen', 86.0, 186.0], ['5.6', 348.0, 367.0], ['5.6', 413.0, 432.0]]),
            $this->row([['Befristete Stellen', 86.0, 180.0], ['0.7', 348.0, 367.0], ['1.0', 413.0, 432.0]]),
        ]);

        self::assertSame(['', 'Stellen', 'Stellenplan B'], $this->texts($rows)[0]);
        self::assertTrue($rows[1]->header);
    }

    /** bs-budget-2027, page 80: a dash stands for no value where "121" is the one amount of its column. */
    public function testADashThatEndsWhereAnAmountEndsIsACellOfItsColumn(): void
    {
        $rows = $this->build([
            $this->row([['Sonderausstellungen', 77.0, 175.0], ['Anz.', 374.0, 395.0], ['-', 471.0, 475.0], ['1', 579.0, 584.0], ['1', 634.0, 639.0]]),
            $this->row([['Öffentliche Veranstaltungen und Vermittlungsangebote', 77.0, 335.0], ['Anz.', 374.0, 395.0], ['121', 459.0, 475.0], ['82', 574.0, 585.0], ['82', 628.0, 639.0]]),
            $this->row([['Programme/Projekte', 77.0, 175.0], ['Anz.', 374.0, 395.0], ['-', 471.0, 475.0], ['8', 579.0, 584.0], ['8', 634.0, 639.0]]),
        ]);

        self::assertSame(['-', '121', '-'], array_column($this->texts($rows), 2));
        self::assertSame(CellAlignment::Right, $rows[0]->cells[2]->alignment);
        self::assertCount(5, $rows[0]->cells);
    }

    /** bs-budget-2027, page 165 (Investitionsrechnung): one "n.a." in a column of percentages. */
    public function testAMarkThatEndsWhereThePercentagesEndIsACellOfThatColumn(): void
    {
        $rows = $this->build([
            $this->row([['509 Übrige Sachanlagen', 85.0, 197.0], ['0.0', 374.0, 388.0], ['2’400.0', 570.0, 603.0], ['4.9%', 651.0, 673.0], ['n.a.', 797.0, 814.0]]),
            $this->row([['50 Sachanlagen', 85.0, 157.0], ['0.0', 374.0, 388.0], ['2’400.0', 570.0, 603.0], ['4.9%', 651.0, 673.0], ['n.a.', 797.0, 814.0]]),
            $this->row([['56 Eigene Investitionsbeiträge', 85.0, 225.0], ['-1’058.1', 351.0, 388.0], ['0.0', 589.0, 603.0], ['n.a.', 656.0, 673.0], ['100.0%', 781.0, 814.0]]),
            $this->row([['5 Investitionsausgaben', 85.0, 199.0, true], ['-1’058.1', 350.0, 388.0, true], ['2’400.0', 569.0, 603.0, true], ['4.9%', 650.0, 673.0, true], ['<-100.0%', 770.0, 814.0, true]]),
        ]);

        self::assertSame(['4.9%', '4.9%', 'n.a.', '4.9%'], array_column($this->texts($rows), 4));
        self::assertSame(CellAlignment::Right, $rows[2]->cells[4]->alignment);
        self::assertCount(6, $rows[0]->cells);
    }

    /**
     * bs-budget-2027, page 88: one row holds its values as one text that starts where the dashes of the column start, so
     * the dash of "-davon" stays with it, although it also ends where "2025" and "36’518" end.
     */
    public function testAMarkThatStartsWhereATextStartsStaysInTheColumnOfThatText(): void
    {
        $rows = $this->build([
            $this->row([['2024', 457.0, 475.0], ['2025', 512.0, 530.0], ['2026', 566.0, 584.0], ['2027', 621.0, 639.0], ['2028', 676.0, 694.0], ['2029', 731.0, 749.0], ['2026-2029', 764.0, 803.0]]),
            $this->row([['Einheit', 374.0, 399.0], ['Ist', 466.0, 475.0], ['Ist', 521.0, 530.0], ['Prognose', 549.0, 584.0], ['Prognose', 604.0, 639.0], ['Prognose', 659.0, 694.0], ['Prognose', 714.0, 749.0], ['Prognose', 766.0, 804.0]]),
            $this->row([['Inventarisierte und verstandortete Objekte', 77.0, 276.0], ['Anz.', 374.0, 395.0], ['-', 471.0, 475.0], ['- 11’918’573 11’934’689 11’950’805 11’966’921 11’966’921', 526.0, 808.0]]),
            $this->row([['-davon in digitaler Datenbank', 77.0, 221.0], ['%', 374.0, 383.0], ['-', 471.0, 475.0], ['-', 526.0, 530.0], ['5', 579.0, 584.0], ['5', 634.0, 639.0], ['5', 689.0, 694.0], ['5', 743.0, 748.0], ['5', 798.0, 803.0]]),
            $this->row([['Aufnahme neuer Objekte in die Sammlung', 77.0, 275.0], ['Anz.', 374.0, 395.0], ['12’448', 445.0, 475.0], ['36’518', 500.0, 530.0], ['10’000', 554.0, 584.0], ['5’000', 615.0, 640.0], ['5’000', 669.0, 694.0], ['5’000', 724.0, 749.0], ['25’000', 773.0, 803.0]]),
        ]);

        self::assertSame(['Aufnahme neuer Objekte in die Sammlung', 'Anz.', '12’448', '36’518', '10’000', '5’000', '5’000', '5’000', '25’000'], $this->texts($rows)[4]);
        self::assertSame('-', $this->texts($rows)[3][3]);
    }

    /** bs-budget-2027, page 80: no amount ends where the dashes of the first year end. */
    public function testAColumnOfMarksAloneStaysLeftAligned(): void
    {
        $rows = $this->build([
            $this->row([['Fachbesuche in/an der Sammlung', 77.0, 237.0], ['Anz.', 374.0, 395.0], ['-', 471.0, 475.0], ['150', 568.0, 584.0]]),
            $this->row([['Teilnahme an wissenschaftlichen Tagungen', 77.0, 280.0], ['Anz.', 374.0, 395.0], ['-', 471.0, 475.0], ['15', 574.0, 585.0]]),
            $this->row([['Wissenschaftliche Publikationen', 77.0, 229.0], ['Anz.', 374.0, 395.0], ['-', 471.0, 475.0], ['12', 574.0, 585.0]]),
        ]);

        self::assertSame(['-', '-', '-'], array_column($this->texts($rows), 2));
        self::assertSame(CellAlignment::Left, $rows[0]->cells[2]->alignment);
    }

    /** bs-budget-2027, page 165 (and 168): marks and a bound below the percentages do not make their column a text. */
    public function testAPercentColumnWithMarksAndBoundsStaysRightAligned(): void
    {
        $rows = $this->build([
            $this->row([['509 Übrige Sachanlagen', 85.0, 197.0], ['0.0', 374.0, 388.0], ['-46’900.0', 702.0, 744.0], ['n.a.', 797.0, 814.0]]),
            $this->row([['50 Sachanlagen', 85.0, 157.0], ['0.0', 374.0, 388.0], ['-46’900.0', 702.0, 744.0], ['n.a.', 797.0, 814.0]]),
            $this->row([['56 Eigene Investitionsbeiträge', 85.0, 225.0], ['-1’058.1', 351.0, 388.0], ['1’058.1', 711.0, 744.0], ['100.0%', 781.0, 814.0]]),
            $this->row([['5 Investitionsausgaben', 85.0, 199.0, true], ['-1’058.1', 350.0, 388.0, true], ['-45’841.9', 700.0, 744.0, true], ['<-100.0%', 770.0, 814.0, true]]),
            $this->row([['Saldo Investitionsrechnung', 85.0, 220.0, true], ['-1’058.1', 350.0, 388.0, true], ['-45’841.9', 700.0, 744.0, true], ['<-100.0%', 770.0, 814.0, true]]),
        ]);

        $last = count($rows[0]->cells) - 1;
        self::assertSame(['n.a.', 'n.a.', '100.0%', '<-100.0%', '<-100.0%'], array_column($this->texts($rows), $last));
        self::assertSame(CellAlignment::Right, $rows[0]->cells[$last]->alignment);
    }

    /** The columns of bs-budget-2027, page 80; the row that starts with its dash is made up. */
    public function testAMarkAsTheFirstCellOfARowBelongsToItsColumnOfAmounts(): void
    {
        $rows = $this->build([
            $this->row([['Sonderausstellungen', 77.0, 175.0], ['-', 471.0, 475.0], ['1', 579.0, 584.0]]),
            $this->row([['Öffentliche Veranstaltungen', 90.0, 240.0], ['121', 459.0, 475.0], ['82', 574.0, 584.0]]),
            $this->row([['-', 471.0, 475.0], ['8', 579.0, 584.0]]),
            $this->row([['Programme/Projekte', 90.0, 188.0], ['-', 471.0, 475.0], ['8', 579.0, 584.0]]),
        ]);

        self::assertSame(['', '-', '8'], $this->texts($rows)[2]);
        // The empty label cell takes the level of the labels left of it, as beside an amount; no third level exists.
        self::assertSame([0, 1, 1, 1], array_map(static fn(TableRow $row): int => $row->cells[0]->indent, $rows));
    }

    /** The columns of bs-budget-2027, page 80, with a header word that starts where the dashes do. */
    public function testAHeaderLabelDoesNotKeepTheDashesBelowItLeftAligned(): void
    {
        $rows = $this->build([
            $this->row([['Einheit', 374.0, 399.0, true], ['Ist', 469.0, 478.0, true], ['Prognose', 549.0, 584.0, true]]),
            $this->row([['Sonderausstellungen', 77.0, 175.0], ['Anz.', 374.0, 395.0], ['-', 471.0, 475.0], ['1', 579.0, 584.0]]),
            $this->row([['Öffentliche Veranstaltungen', 77.0, 215.0], ['Anz.', 374.0, 395.0], ['121', 459.0, 475.0], ['82', 574.0, 584.0]]),
            $this->row([['Programme/Projekte', 77.0, 175.0], ['Anz.', 374.0, 395.0], ['-', 471.0, 475.0], ['8', 579.0, 584.0]]),
        ]);

        self::assertSame(['-', '121', '-'], array_column(array_slice($this->texts($rows), 1), 2));
    }

    /** Made up: marks of different widths set left-aligned, where no amount ends, are one column of their own. */
    public function testMarksThatEndWhereNoAmountEndsAreAlignedAtTheirLeftEdge(): void
    {
        $rows = $this->build([
            $this->row([['Sonderausstellungen', 77.0, 175.0], ['-', 471.0, 475.0], ['1', 579.0, 584.0]]),
            $this->row([['Öffentliche Veranstaltungen', 77.0, 215.0], ['n.a.', 471.0, 488.0], ['82', 574.0, 584.0]]),
            $this->row([['Programme/Projekte', 77.0, 175.0], ['-', 471.0, 475.0], ['8', 579.0, 584.0]]),
        ]);

        self::assertSame(['-', 'n.a.', '-'], array_column($this->texts($rows), 1));
    }

    /** bs-budget-2027: "Ist" below the years is read as a row of the body; the dashes must not turn its column left. */
    public function testAShortLabelAboveDashesAndAmountsKeepsTheColumnRightAligned(): void
    {
        $rows = $this->build([
            $this->row([['Einheit', 374.0, 399.0], ['Ist', 466.0, 475.0]]),
            $this->row([['Sonderausstellungen', 77.0, 175.0], ['Anz.', 374.0, 395.0], ['-', 471.0, 475.0]]),
            $this->row([['Öffentliche Veranstaltungen', 77.0, 215.0], ['Anz.', 374.0, 395.0], ['121', 459.0, 475.0]]),
            $this->row([['Programme/Projekte', 77.0, 175.0], ['Anz.', 374.0, 395.0], ['18.6', 455.0, 475.0]]),
        ]);

        self::assertSame(CellAlignment::Right, $rows[1]->cells[2]->alignment);
    }

    /** bl-afp-2027-2030, page 362: the change and its percentage are one text in one row. */
    public function testSplitsFusedValuesIntoTheColumnsOfTheOtherRows(): void
    {
        $rows = $this->build([
            $this->row([['check-in aprentas', 85.0, 173.0], ['36', 283.0, 296.0], ['0.374', 336.0, 367.0], ['0.374', 400.0, 431.0], ['-0.374 -100%', 519.0, 596.0]]),
            $this->row([['Berufsintegration', 85.0, 171.0], ['36', 283.0, 296.0], ['0.150', 400.0, 431.0], ['0.000', 518.0, 550.0], ['0%', 578.0, 596.0]]),
            $this->row([['Sprachförderung', 85.0, 168.0], ['36', 283.0, 296.0], ['0.448', 336.0, 367.0], ['0.480', 399.0, 430.0], ['0.000', 518.0, 550.0], ['0%', 578.0, 596.0]]),
        ]);

        self::assertSame(['check-in aprentas', '36', '0.374', '0.374', '-0.374', '-100%'], $this->texts($rows)[0]);
    }

    /** bs-budget-2027, page 88: the dash of 2025 and five numbers are one text. */
    public function testSplitsADashAndFiveNumbersIntoSixColumns(): void
    {
        $rows = $this->build([
            $this->row([['Inventarisierte und verstandortete Objekte', 77.0, 276.0], ['Anz.', 374.0, 395.0], ['-', 471.0, 475.0], ['- 11’918’573 11’934’689 11’950’805 11’966’921 11’966’921', 526.0, 808.0]]),
            $this->row([['-davon in digitaler Datenbank', 77.0, 221.0], ['%', 374.0, 383.0], ['-', 471.0, 475.0], ['-', 526.0, 530.0], ['5', 579.0, 584.0], ['5', 634.0, 639.0], ['5', 689.0, 694.0], ['5', 743.0, 748.0], ['5', 798.0, 803.0]]),
            $this->row([['Aufnahme neuer Objekte in die Sammlung', 77.0, 275.0], ['Anz.', 374.0, 395.0], ['12’448', 445.0, 475.0], ['36’518', 500.0, 530.0], ['10’000', 554.0, 584.0], ['5’000', 615.0, 640.0], ['5’000', 669.0, 694.0], ['5’000', 724.0, 749.0], ['25’000', 773.0, 803.0]]),
        ]);

        self::assertSame(['Inventarisierte und verstandortete Objekte', 'Anz.', '-', '-', '11’918’573', '11’934’689', '11’950’805', '11’966’921', '11’966’921'], $this->texts($rows)[0]);
    }

    /** bl-afp-2027-2030, page 141, personnel: "1" is the reference of the column "B". */
    public function testAReferenceFusedToTheLastValueGetsTheColumnOfItsHeaderLabel(): void
    {
        $rows = $this->buildWithSparseColumns([
            $this->row([['Stellen', 330.0, 370.0, true], ['Stellenplan', 662.0, 722.0, true], ['Stellenplan', 726.0, 786.0, true], ['B', 792.0, 800.0, true]]),
            $this->row([['2025', 342.0, 367.0, true], ['2029', 698.0, 726.0, true], ['2030', 762.0, 790.0, true]]),
            $this->row([['Unbefristete Stellen', 86.0, 186.0], ['9.9', 348.0, 367.0], ['12.6', 698.0, 722.0], ['12.6 1', 762.0, 799.0]]),
            $this->row([['Ausbildungsstellen', 86.0, 180.0], ['0.5', 348.0, 367.0], ['1.0', 704.0, 723.0], ['1.0', 768.0, 787.0]]),
            $this->row([['Total', 86.0, 112.0, true], ['10.4', 342.0, 366.0, true], ['13.6', 698.0, 723.0, true], ['13.6', 762.0, 787.0, true]]),
        ]);

        self::assertSame(['Unbefristete Stellen', '9.9', '12.6', '12.6', '1'], $this->texts($rows)[2]);
        self::assertSame('B', $this->texts($rows)[0][4]);
    }

    /**
     * bl-afp-2027-2030, page 232: all references stand at 791, but the layout reader marks only "5" and "6", not "3,4".
     */
    public function testMarkedReferencesGoIntoTheColumnOfTheUnmarkedOnes(): void
    {
        $rows = $this->build([
            $this->row([['Akutsomatik Spitäler BS', 85.0, 205.0], ['165.370', 324.0, 367.0], ['169.820', 388.0, 431.0], ['3,4', 791.0, 807.0]]),
            $this->row([['Akutsomatik UKBB', 85.0, 187.0], ['12.265', 330.0, 367.0], ['14.936', 394.0, 431.0], ['3,4', 791.0, 807.0]]),
            $this->row([['GWL Kantonsspital BL', 85.0, 205.0], ['10.061', 330.0, 367.0], ['9.122', 394.0, 431.0], ['5', 791.0, 797.0, false, false, true]]),
            $this->row([['GWL Psychiatrie BL', 85.0, 196.0], ['9.786', 330.0, 367.0], ['9.703', 394.0, 431.0], ['6', 791.0, 797.0, false, false, true]]),
        ]);

        self::assertSame(['3,4', '3,4', '5', '6'], array_column($this->texts($rows), 3));
        self::assertCount(4, $rows[0]->cells);
        self::assertSame(CellAlignment::Left, $rows[0]->cells[3]->alignment);
    }

    /** Made up: a column of counts that ends left of the margin is not the column of the references. */
    public function testAColumnOfSmallNumbersLeftOfTheMarginKeepsTheReferencesApart(): void
    {
        $rows = $this->build([
            $this->row([['Ausbildungsstellen', 86.0, 180.0], ['10.4', 342.0, 366.0], ['3', 750.0, 757.0]]),
            $this->row([['Unbefristete Stellen', 86.0, 186.0], ['12.6', 342.0, 366.0], ['4', 750.0, 757.0]]),
            $this->row([['Befristete Stellen', 86.0, 172.0], ['13.6', 342.0, 366.0], ['1', 791.0, 797.0, false, false, true]]),
        ]);

        self::assertSame(['Befristete Stellen', '13.6', '', '1'], $this->texts($rows)[2]);
    }

    /**
     * bl-afp-2027-2030, page 174: "1" is split off the last value and gets the column "B"; "2" stands alone behind the
     * last value of another row. Neither is marked as a margin reference.
     */
    public function testAnUnmarkedReferenceAloneGoesIntoTheColumnOfTheSplitOne(): void
    {
        $rows = $this->buildWithSparseColumns([
            $this->row([['Stellen', 330.0, 370.0, true], ['Stellenplan', 662.0, 722.0, true], ['Stellenplan', 726.0, 786.0, true], ['B', 792.0, 800.0, true]]),
            $this->row([['2025', 342.0, 367.0, true], ['2029', 698.0, 726.0, true], ['2030', 762.0, 790.0, true]]),
            $this->row([['Unbefristete Stellen', 86.0, 186.0], ['42.6', 341.0, 366.0], ['2.3', 532.0, 551.0], ['46.0', 698.0, 723.0], ['46.0 1', 762.0, 800.0]]),
            $this->row([['Befristete Stellen', 86.0, 172.0], ['0.4', 348.0, 367.0], ['0.0', 532.0, 551.0]]),
            $this->row([['Ausbildungsstellen', 86.0, 180.0], ['17.4', 342.0, 366.0], ['0.0', 532.0, 551.0], ['20.0', 698.0, 723.0], ['20.0', 762.0, 787.0]]),
            $this->row([['Geschützte Arbeitspl', 86.0, 190.0], ['5.4', 348.0, 367.0], ['-5.9', 532.0, 551.0], ['2', 793.0, 799.0]]),
            $this->row([['Total', 86.0, 112.0, true], ['65.8', 341.0, 366.0, true], ['-3.7', 532.0, 551.0, true], ['66.0', 698.0, 723.0, true], ['66.0', 762.0, 787.0, true]]),
        ]);

        self::assertSame(['Unbefristete Stellen', '42.6', '2.3', '46.0', '46.0', '1'], $this->texts($rows)[2]);
        self::assertSame(['Geschützte Arbeitspl', '5.4', '-5.9', '', '', '2'], $this->texts($rows)[5]);
    }

    /** Made up: a row with a cell and a marked reference beside it keeps both. */
    public function testARowWithACellAndAMarkedReferenceKeepsTheColumnsApart(): void
    {
        $rows = $this->build([
            $this->row([['Akutsomatik Spitäler BS', 85.0, 205.0], ['165.370', 324.0, 367.0], ['3,4', 791.0, 807.0]]),
            $this->row([['Akutsomatik UKBB', 85.0, 187.0], ['12.265', 330.0, 367.0], ['3,4', 791.0, 807.0]]),
            $this->row([['GWL Kantonsspital BL', 85.0, 205.0], ['10.061', 330.0, 367.0], ['3,4', 791.0, 807.0], ['5', 800.0, 806.0, false, false, true]]),
        ]);

        self::assertSame(['GWL Kantonsspital BL', '10.061', '3,4', '5'], $this->texts($rows)[2]);
    }

    /** The column of references of bl-afp-2027-2030, page 232, below its header label. */
    public function testMarkedReferencesGoIntoAColumnWithAHeaderLabel(): void
    {
        $rows = $this->build([
            $this->row([['R 2025', 331.0, 367.0, true], ['B', 792.0, 800.0, true]]),
            $this->row([['Akutsomatik Spitäler BS', 85.0, 205.0], ['165.370', 324.0, 367.0], ['3,4', 791.0, 807.0]]),
            $this->row([['Akutsomatik UKBB', 85.0, 187.0], ['12.265', 330.0, 367.0], ['3,4', 791.0, 807.0]]),
            $this->row([['GWL Kantonsspital BL', 85.0, 205.0], ['10.061', 330.0, 367.0], ['5', 791.0, 797.0, false, false, true]]),
        ]);

        self::assertSame(['', 'R 2025', 'B'], $this->texts($rows)[0]);
        self::assertSame(['GWL Kantonsspital BL', '10.061', '5'], $this->texts($rows)[3]);
    }

    /** Made up: words where the references stand are no reference lists. */
    public function testAColumnOfWordsAtTheMarginKeepsTheReferencesApart(): void
    {
        $rows = $this->build([
            $this->row([['Stipendien', 85.0, 150.0], ['6.233', 336.0, 367.0], ['neu', 789.0, 806.0]]),
            $this->row([['Berufsschau', 85.0, 147.0], ['0.810', 336.0, 367.0], ['neu', 789.0, 806.0]]),
            $this->row([['Sprachförderung', 85.0, 168.0], ['0.448', 336.0, 367.0], ['5', 791.0, 797.0, false, false, true]]),
        ]);

        self::assertSame(['Sprachförderung', '0.448', '', '5'], $this->texts($rows)[2]);
    }

    /** Made up: nor is a column that starts right of the references. */
    public function testAColumnOfSmallNumbersRightOfTheReferencesKeepsThemApart(): void
    {
        $rows = $this->build([
            $this->row([['Ausbildungsstellen', 86.0, 180.0], ['10.4', 342.0, 366.0], ['3', 830.0, 837.0]]),
            $this->row([['Unbefristete Stellen', 86.0, 186.0], ['12.6', 342.0, 366.0], ['4', 830.0, 837.0]]),
            $this->row([['Befristete Stellen', 86.0, 172.0], ['13.6', 342.0, 366.0], ['1', 791.0, 797.0, false, false, true]]),
        ]);

        self::assertSame(['Befristete Stellen', '13.6', '', '1'], $this->texts($rows)[2]);
    }

    private function item(LayoutLine $line): FlowItem
    {
        return FlowItem::ofLine($line, 0, LayoutBuilder::PAGE_HEIGHT);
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

    /**
     * @return list<CellAlignment>
     */
    private function alignments(TableRow $row): array
    {
        return array_map(static fn(TableCell $cell): CellAlignment => $cell->alignment, $row->cells);
    }
}
