<?php

declare(strict_types=1);

namespace PdfReader\Tests\Unit\Structure;

use PdfReader\Tests\Support\LayoutBuilder;
use PdfReader\Document\BlockKind;
use PdfReader\Layout\LayoutLine;
use PdfReader\Structure\FlowBounds;
use PdfReader\Structure\FlowItem;
use PdfReader\Structure\LineJoiner;
use PdfReader\Structure\StructureDraft;
use PdfReader\Structure\TableBuilder;
use PdfReader\Structure\TableDetector;
use PdfReader\Document\TableCell;
use PdfReader\Document\TableRow;
use PdfReader\Document\TextBlock;
use PHPUnit\Framework\TestCase;

/**
 * Lines one pitch (19) apart unless a test needs a gap; tables in the positions of the recorded documents.
 */
final class TableDetectorTest extends TestCase
{
    private const PITCH = LayoutBuilder::LINE_PITCH;

    public function testTurnsTabularLinesIntoATableAndLeavesTheTextAroundIt(): void
    {
        $result = $this->detect([[
            LayoutBuilder::line('Von folgenden Umsetzungsterminen ist auszugehen:', 100.0),
            $this->dates(['Phasen', 'von'], 100.0 + self::PITCH),
            $this->dates(['Entwurfsplanung', 'Januar 2026'], 100.0 + 2 * self::PITCH),
            $this->dates(['Ausführung', 'Oktober 2027'], 100.0 + 3 * self::PITCH),
            LayoutBuilder::line('Die Kosten werden im nächsten Kapitel dargestellt.', 100.0 + 5 * self::PITCH),
        ]]);

        self::assertSame([
            'Von folgenden Umsetzungsterminen ist auszugehen:',
            'table: Phasen | von / Entwurfsplanung | Januar 2026 / Ausführung | Oktober 2027',
            'Die Kosten werden im nächsten Kapitel dargestellt.',
        ], $this->describe($result));
    }

    public function testATableKeepsTheBoxOfItsLines(): void
    {
        $result = $this->detect([[
            LayoutBuilder::line('Von folgenden Umsetzungsterminen ist auszugehen:', 100.0),
            $this->dates(['Phasen', 'von'], 100.0 + self::PITCH),
            $this->dates(['Entwurfsplanung', 'Januar 2026'], 100.0 + 2 * self::PITCH),
            $this->dates(['Ausführungsplanung', 'September 2027'], 100.0 + 3 * self::PITCH),
        ]]);

        self::assertEquals(new FlowBounds(100.0 + self::PITCH, 102.0, 100.0 + 3 * self::PITCH + 15.0, 484.0 + 7.0 * 14), $result->items[1]->bounds());
    }

    public function testBlankGapsOfUpToTwoLinesStayInsideTheTable(): void
    {
        $result = $this->detect([[
            $this->amount('Hardware', '1’533’000', 400.0),
            $this->amount('Hardware Ersatz', '220’000', 400.0 + self::PITCH),
            $this->amount('Total Investitionskosten', '5’571’000', 400.0 + 2 * self::PITCH),
            $this->amount('Personal', '150’000', 400.0 + 5 * self::PITCH),
            $this->amount('Gesamtkosten', '5’661’000', 400.0 + 7.5 * self::PITCH),
        ]]);

        self::assertCount(1, $result->items);
        self::assertCount(5, $result->items[0]->block->rows ?? []);
    }

    public function testALargerGapEndsTheTable(): void
    {
        $result = $this->detect([[
            $this->amount('Hardware', '1’533’000', 400.0),
            $this->amount('Hardware Ersatz', '220’000', 400.0 + self::PITCH),
            $this->amount('Total Investitionskosten', '5’571’000', 400.0 + 2 * self::PITCH),
            $this->amount('Gesamtkosten', '5’661’000', 400.0 + 6 * self::PITCH),
        ]]);

        self::assertSame([
            'table: Hardware | 1’533’000 / Hardware Ersatz | 220’000 / Total Investitionskosten | 5’571’000',
            'Gesamtkosten 5’661’000',
        ], $this->describe($result));
    }

    public function testJoinsTheContinuationLinesOfAWrappedCell(): void
    {
        $result = $this->detect([[
            $this->dates(['11. Juni 1979', 'Versuchsweise Einführung von Gelbblinken in der Nacht für ein Jahr bei'], 191.0, 106.0, 243.0),
            LayoutBuilder::lineWithRuns([['59 von damals 111 LSA', 243.0, 423.0]], 210.0),
            $this->dates(['01. Dez. 1983', 'Erweiterung des Blinkbetriebs in der Nacht'], 234.0, 106.0, 243.0),
            $this->dates(['19. Feb. 1985', 'Erweiterung des Blinkbetriebs um 7 zusätzliche LSA'], 258.0, 106.0, 243.0),
            $this->dates(['21. März 1985', 'Anzug Dr. Th. Mall umweltschonendere Verkehrsregelung (wurde am'], 282.0, 106.0, 243.0),
            LayoutBuilder::lineWithRuns([['18. Februar 1988 abgeschrieben)', 243.0, 492.0]], 301.0),
            LayoutBuilder::line('Die häufigste Ursache von Verkehrsunfällen ist das Missachten des Rotlichts.', 345.0),
        ]]);

        self::assertSame([
            'table: 11. Juni 1979 | Versuchsweise Einführung von Gelbblinken in der Nacht für ein Jahr bei 59 von damals 111 LSA'
                . ' / 01. Dez. 1983 | Erweiterung des Blinkbetriebs in der Nacht'
                . ' / 19. Feb. 1985 | Erweiterung des Blinkbetriebs um 7 zusätzliche LSA'
                . ' / 21. März 1985 | Anzug Dr. Th. Mall umweltschonendere Verkehrsregelung (wurde am 18. Februar 1988 abgeschrieben)',
            'Die häufigste Ursache von Verkehrsunfällen ist das Missachten des Rotlichts.',
        ], $this->describe($result));
    }

    public function testAWrappedLabelWithACodeStaysInItsRow(): void
    {
        // bl-afp p154: rows 10.65 apart, the second line 9.6 below its row at the label text (72.3), not at the code.
        $result = $this->detect([[
            $this->codedIndicator('C1', 'Erledigte Fälle', '41', 100.0),
            $this->codedIndicator('C2', 'Beschwerdeentscheide und', '33', 110.65),
            LayoutBuilder::lineWithRuns([['Rechtsmittelverfahren', 108.45, 220.0]], 120.25, 9.0, 9.0),
            $this->codedIndicator('C3', 'Neue Fälle', '25', 130.9),
            $this->codedIndicator('C4', 'Offene Fälle', '12', 141.55),
            $this->codedIndicator('C5', 'Weitere Fälle', '8', 152.2),
        ]]);

        self::assertSame([
            'table: C1 | Erledigte Fälle | 41 / C2 | Beschwerdeentscheide und Rechtsmittelverfahren | 33 / C3 | Neue Fälle | 25'
                . ' / C4 | Offene Fälle | 12 / C5 | Weitere Fälle | 8',
        ], $this->describe($result));
    }

    public function testAWrappedLabelWhoseCodeIsARunOfItsOwnStaysInItsRow(): void
    {
        $row = static fn(string $code, string $label, string $value, float $top): LayoutLine => LayoutBuilder::lineWithRuns([
            [$code, 56.85, 66.0], [$label, 72.3, 72.3 + 5.0 * mb_strlen($label)], [$value, 392.0, 400.0],
        ], $top, 9.0, 9.0);
        $result = $this->detect([[
            $row('C1', 'Erledigte Fälle', '41', 100.0),
            $row('C2', 'Beschwerdeentscheide und', '33', 110.65),
            LayoutBuilder::lineWithRuns([['Rechtsmittelverfahren', 72.3, 180.0]], 120.25, 9.0, 9.0),
            $row('C3', 'Neue Fälle', '25', 130.9),
            $row('C4', 'Offene Fälle', '12', 141.55),
        ]]);

        self::assertSame([
            'table: C1 | Erledigte Fälle | 41 / C2 | Beschwerdeentscheide und Rechtsmittelverfahren | 33 / C3 | Neue Fälle | 25 / C4 | Offene Fälle | 12',
        ], $this->describe($result));
    }

    public function testACandidateRefusedWithAWrappedLabelIsTriedAgainWithoutIt(): void
    {
        // bl-afp page 232: a row below the wrapped line has two amounts fused in one cell, so the whole candidate fails;
        // the rows above it were a table before the wrapped labels counted and stay one.
        $result = $this->detect([[
            $this->indicator('Archäologie', '10', 100.0, 51.02),
            $this->indicator('Archivwesen', '11', 112.45, 51.02),
            $this->indicator('Museen', '12', 124.9, 51.02),
            LayoutBuilder::lineWithRuns([['Denkmalpflege und Archive.', 51.02, 130.0]], 133.87, 9.0, 9.0),
            LayoutBuilder::lineWithRuns([['Bibliotheken', 51.02, 120.0], ['-0.900 -100%', 330.0, 400.0]], 149.8, 9.0, 9.0),
        ]]);

        self::assertSame([
            'table: Archäologie | 10 / Archivwesen | 11 / Museen | 12',
            'Denkmalpflege und Archive.',
            'Bibliotheken -0.900 -100%',
        ], $this->describe($result));
    }

    public function testALabelWrappedAtTheFullRowPitchBelowACodeStaysInItsRow(): void
    {
        // bl-afp page 179: rows 15 apart, the wrapped line 15 below its row, at the text after the code.
        $result = $this->detect([[
            $this->codedIndicator('F1', 'Erste Leistung', '41', 100.0),
            $this->codedIndicator('F2', 'Zweite Leistung der Verwaltung und', '33', 115.0),
            LayoutBuilder::lineWithRuns([['Steuerfolgen', 108.45, 220.0]], 130.0, 9.0, 9.0),
            $this->codedIndicator('F3', 'Dritte Leistung', '25', 145.0),
            $this->codedIndicator('F4', 'Vierte Leistung', '12', 160.0),
        ]]);

        self::assertSame([
            'table: F1 | Erste Leistung | 41 / F2 | Zweite Leistung der Verwaltung und Steuerfolgen | 33 / F3 | Dritte Leistung | 25 / F4 | Vierte Leistung | 12',
        ], $this->describe($result));
    }

    public function testACapitalisedLineAtTheFullRowPitchBelowARowWithoutACodeIsNoContinuation(): void
    {
        $result = $this->detect([[
            $this->indicator('Archäologie', '10', 100.0, 51.02),
            $this->indicator('Archivwesen', '11', 115.0, 51.02),
            $this->indicator('Museen', '12', 130.0, 51.02),
            LayoutBuilder::lineWithRuns([['Reglementen', 51.02, 130.0]], 145.0, 9.0, 9.0),
        ]]);

        self::assertSame(['table: Archäologie | 10 / Archivwesen | 11 / Museen | 12', 'Reglementen'], $this->describe($result));
    }

    public function testAWrappedLabelBelowARowThatStartsWithABareNumberStandsAtTheSecondSegment(): void
    {
        $row = static fn(string $number, string $label, string $value, float $top): LayoutLine => LayoutBuilder::lineWithRuns([
            [$number, 56.0, 66.0], [$label, 100.0, 100.0 + 5.0 * mb_strlen($label)], [$value, 392.0, 400.0],
        ], $top, 9.0, 9.0);
        $result = $this->detect([[
            $row('10', 'Beitrag Kanton', '1', 100.0),
            $row('11', 'Beitrag Stadt und', '2', 112.45),
            LayoutBuilder::lineWithRuns([['Gemeinden', 100.0, 150.0]], 121.4, 9.0, 9.0),
            $row('12', 'Beitrag Bund', '3', 133.9),
            $row('13', 'Beitrag Dritte', '4', 146.35),
        ]]);

        self::assertSame(1, count($result->items));
        self::assertStringContainsString('Beitrag Stadt und Gemeinden', $this->describe($result)[0]);
    }

    public function testANumberedNextLineIsARowAndNoContinuation(): void
    {
        $result = $this->detect([[
            $this->indicator('Archäologie', '10', 100.0, 51.02),
            $this->indicator('Archivwesen', '11', 112.45, 51.02),
            $this->indicator('Museen', '12', 124.9, 51.02),
            LayoutBuilder::lineWithRuns([['10 Denkmalpflege', 51.02, 130.0]], 133.87, 9.0, 9.0),
            LayoutBuilder::lineWithRuns([['C2 Bibliotheken', 51.02, 130.0]], 142.8, 9.0, 9.0),
        ]]);

        self::assertSame(['table: Archäologie | 10 / Archivwesen | 11 / Museen | 12', '10 Denkmalpflege', 'C2 Bibliotheken'], $this->describe($result));
    }

    public function testTheFullRowPitchBelowARowWithAYearInFrontIsNoContinuation(): void
    {
        $result = $this->detect([[
            $this->codedIndicator('2025', 'Erste Leistung', '41', 100.0),
            $this->codedIndicator('2026', 'Zweite Leistung', '33', 115.0),
            $this->codedIndicator('2027', 'Dritte Leistung', '25', 130.0),
            LayoutBuilder::lineWithRuns([['Steuerfolgen', 108.45, 220.0]], 145.0, 9.0, 9.0),
        ]]);

        self::assertSame('Steuerfolgen', $this->describe($result)[1] ?? null);
    }

    public function testALineNotInBoldBelowARowAtTheLabelAndCloserThanTheRowsIsAWrappedLabel(): void
    {
        // Not told from a title by geometry: a title that close to its row is the next line of that row. Bold titles
        // are told by their weight (testAGroupTitleBetweenTwoRowsStillOpensAGroupAtATighterPitch).
        $result = $this->detect([[
            $this->indicator('Archäologie', '10', 100.0, 51.02),
            $this->indicator('Archivwesen', '11', 112.45, 51.02),
            $this->indicator('Museen', '12', 124.9, 51.02),
            LayoutBuilder::lineWithRuns([['Kultur', 51.02, 90.0]], 136.1, 9.0, 9.0),
        ]]);

        self::assertSame(['table: Archäologie | 10 / Archivwesen | 11 / Museen Kultur | 12'], $this->describe($result));
    }

    public function testAWrappedLabelAtTheEndOfTheCandidateBelongsToTheLastRow(): void
    {
        // bs-budget p120: rows 12.45 apart, the line 8.97 below the last row at the left edge of the label.
        $result = $this->detect([[
            $this->indicator('Archäologie', '10', 100.0, 51.02),
            $this->indicator('Archivwesen', '11', 112.45, 51.02),
            $this->indicator('Museen', '12', 124.9, 51.02),
            $this->indicator('Baudenkmäler und', '13', 137.35, 51.02),
            LayoutBuilder::lineWithRuns([['Denkmalpflege', 51.02, 130.0]], 146.32, 9.0, 9.0),
        ]]);

        self::assertSame([
            'table: Archäologie | 10 / Archivwesen | 11 / Museen | 12 / Baudenkmäler und Denkmalpflege | 13',
        ], $this->describe($result));
    }

    public function testACapitalisedLineAtTheFullRowPitchIsNoContinuation(): void
    {
        $result = $this->detect([[
            $this->indicator('Archäologie', '10', 100.0, 51.02),
            $this->indicator('Archivwesen', '11', 112.45, 51.02),
            $this->indicator('Museen', '12', 124.9, 51.02),
            LayoutBuilder::lineWithRuns([['Reglementen', 51.02, 130.0]], 137.35, 9.0, 9.0),
        ]]);

        self::assertSame([
            'table: Archäologie | 10 / Archivwesen | 11 / Museen | 12',
            'Reglementen',
        ], $this->describe($result));
    }

    public function testACapitalisedLineAtAnUnrelatedLeftEdgeIsNoContinuation(): void
    {
        $result = $this->detect([[
            $this->indicator('Archäologie', '10', 100.0, 51.02),
            $this->indicator('Archivwesen', '11', 112.45, 51.02),
            $this->indicator('Museen', '12', 124.9, 51.02),
            LayoutBuilder::lineWithRuns([['Beanstandungen', 90.0, 170.0]], 133.87, 9.0, 9.0),
        ]]);

        self::assertSame([
            'table: Archäologie | 10 / Archivwesen | 11 / Museen | 12',
            'Beanstandungen',
        ], $this->describe($result));
    }

    public function testAGroupTitleBetweenTwoRowsStillOpensAGroupAtATighterPitch(): void
    {
        $result = $this->detect([[
            $this->indicator('Archäologie', '10', 100.0, 51.02),
            $this->indicator('Archivwesen', '11', 112.45, 51.02),
            $this->indicator('Museen', '12', 124.9, 51.02),
            LayoutBuilder::lineWithRuns([['Kultur', 51.02, 90.0, true]], 133.9, 9.0, 9.0),
            $this->indicator('Bibliotheken', '13', 146.35, 51.02),
            $this->indicator('Theater', '14', 158.8, 51.02),
        ]]);

        self::assertSame([
            'table: Archäologie | 10 / Archivwesen | 11 / Museen | 12 / Kultur |  / Bibliotheken | 13 / Theater | 14',
        ], $this->describe($result));
    }

    public function testACapitalisedLineBelowTheFirstRowKeepsTheOldRule(): void
    {
        // With one row so far there is no row pitch: the line is a label row of its own (a group title), not the second
        // line of the row above.
        $result = $this->detect([[
            $this->indicator('Archäologie', '10', 100.0, 51.02),
            LayoutBuilder::lineWithRuns([['Reglementen', 51.02, 130.0]], 109.0, 9.0, 9.0),
            $this->indicator('Archivwesen', '11', 121.45, 51.02),
            $this->indicator('Museen', '12', 133.9, 51.02),
        ]]);

        self::assertSame(['table: Archäologie | 10 / Reglementen |  / Archivwesen | 11 / Museen | 12'], $this->describe($result));
    }

    public function testTwoHeaderLinesCloserThanTheRowsDoNotSetTheRowPitch(): void
    {
        // bl-afp page 164 (details of the transfer expense): the two bold header lines are 15 apart, the rows 19 to 20,
        // and "Renten" (16 below its row) and "Darlehen" (15) are the second lines of two labels.
        $result = $this->detect([[
            $this->budgetRow('Bezeichnung', ['R 2025', 'B 2026'], 695.0, true),
            LayoutBuilder::lineWithRuns([['VJ abs.', 322.0, 367.0, true], ['VJ %', 395.0, 431.0, true]], 710.0, 11.0, 14.0),
            $this->budgetRow('Ressourcenausgleich', ['-6.958', '-7.018'], 731.0),
            $this->budgetRow('Härteausgleich', ['2.076', '1.868'], 750.0),
            $this->budgetRow('Direkte Bundessteuer', ['13.313', '13.811'], 770.0),
            $this->budgetRow('Ergänzungsleistungen zu AHV/IV', ['177.557', '177.027'], 789.0),
            LayoutBuilder::lineWithRuns([['Renten', 85.0, 121.0]], 805.0, 11.0, 14.0),
            $this->budgetRow('CO2 Abgabe', ['0.208', '0.150'], 825.0),
        ]]);

        self::assertStringContainsString('Ergänzungsleistungen zu AHV/IV Renten | 177.557 | 177.027', implode("\n", $this->describe($result)));
    }

    public function testALineAtTheRowPitchBelowTwoHeaderLinesIsNoContinuation(): void
    {
        $result = $this->detect([[
            $this->budgetRow('Bezeichnung', ['R 2025', 'B 2026'], 695.0, true),
            LayoutBuilder::lineWithRuns([['VJ abs.', 322.0, 367.0, true], ['VJ %', 395.0, 431.0, true]], 710.0, 11.0, 14.0),
            $this->budgetRow('Ressourcenausgleich', ['-6.958', '-7.018'], 731.0),
            $this->budgetRow('Härteausgleich', ['2.076', '1.868'], 750.0),
            $this->budgetRow('Direkte Bundessteuer', ['13.313', '13.811'], 770.0),
            LayoutBuilder::lineWithRuns([['Renten', 85.0, 121.0]], 789.0, 11.0, 14.0),
        ]]);

        self::assertSame('Renten', $this->describe($result)[1]);
    }

    public function testAYearOnTheWrappedLineBelongsToTheLabelAboveIt(): void
    {
        // bl-afp page 140 (indicators): "2023" is the end of the label "A3 Gesamtumfang analoge Archivbestände ab",
        // 15 below its row (the rows are 16 apart), at the label text after the code (108).
        $result = $this->detect([[
            $this->codedIndicator('A1', 'Neue Erschliessungseinheiten', '31631', 919.0),
            $this->codedIndicator('A2', 'Umfang analoge Ablieferungen', '213', 935.0),
            $this->codedIndicator('A3', 'Gesamtumfang analoge Archivbestände ab', '19255', 951.0),
            LayoutBuilder::lineWithRuns([['2023', 108.0, 133.0]], 966.0, 9.0, 9.0),
            $this->codedIndicator('A4', 'Gesamtumfang digitale Archivbestände ab', '34074', 981.0),
            LayoutBuilder::lineWithRuns([['2023', 108.0, 133.0]], 996.0, 9.0, 9.0),
            $this->codedIndicator('B1', 'Archivdienstleistungen für Private', '1982', 1011.0),
        ]]);

        self::assertStringContainsString('Gesamtumfang analoge Archivbestände ab 2023 | 19255', implode("\n", $this->describe($result)));
    }

    public function testANumberAtTheFullRowPitchIsNoWrappedLabel(): void
    {
        $result = $this->detect([[
            $this->codedIndicator('A1', 'Neue Erschliessungseinheiten', '31631', 919.0),
            $this->codedIndicator('A2', 'Umfang analoge Ablieferungen', '213', 935.0),
            $this->codedIndicator('A3', 'Gesamtumfang analoge Archivbestände ab', '19255', 951.0),
            LayoutBuilder::lineWithRuns([['2023', 108.0, 133.0]], 969.0, 9.0, 9.0),
        ]]);

        self::assertSame('2023', $this->describe($result)[1]);
    }

    public function testTheRestOfAReferenceOnTheWrappedLineStaysWithItsRow(): void
    {
        // bl-afp page 172 (indicators): the reference "1,10" of C3 breaks after "1,1" (791 to 807); its last digit
        // stands on the line of the label's second line, "Weiterbildungsangebote)" at the text after the code (108).
        $result = $this->detect([[
            $this->referencedIndicator('B2', 'Lohnausweise', '16500', '1', 624.0),
            $this->referencedIndicator('C1', 'Seminar- und Weiterbildungsangebote', '150', '1,8', 640.0),
            $this->referencedIndicator('C2', 'Seminar- und Weiterbildungsangebote', '1250', '1,9', 670.0),
            $this->referencedIndicator('C3', 'Teilnehmende Personen (alle Seminar- und', '1850', '1,1', 686.0),
            LayoutBuilder::lineWithRuns([['Weiterbildungsangebote)', 108.0, 233.0], ['0', 791.0, 797.0]], 700.0, 14.0, 14.0),
            $this->referencedIndicator('D1', 'Davon Seminar- und Weiterbildungsangebote', '25', '1,9', 715.0),
            LayoutBuilder::lineWithRuns([['für Führungskräfte', 108.0, 200.0], [',11', 791.0, 805.0]], 730.0, 14.0, 14.0),
            $this->referencedIndicator('E1', 'Inklusive Arbeitsplätze', '13', '1', 745.0),
        ]]);

        self::assertStringContainsString('Teilnehmende Personen (alle Seminar- und Weiterbildungsangebote) | Anzahl | 1850 | 1,10', implode("\n", $this->describe($result)));
        self::assertStringContainsString('Davon Seminar- und Weiterbildungsangebote für Führungskräfte | Anzahl | 25 | 1,9,11', implode("\n", $this->describe($result)));
    }

    public function testALineWithAValueInAColumnBelowARowIsNoWrappedLabelWithAReference(): void
    {
        $result = $this->detect([[
            $this->referencedIndicator('C1', 'Seminar- und Weiterbildungsangebote', '150', '1,8', 640.0),
            $this->referencedIndicator('C2', 'Seminar- und Weiterbildungsangebote', '1250', '1,9', 656.0),
            $this->referencedIndicator('C3', 'Teilnehmende Personen (alle Seminar- und', '1850', '1,1', 672.0),
            LayoutBuilder::lineWithRuns([['Weiterbildungsangebote)', 108.0, 233.0], ['500', 686.0, 704.0]], 686.0, 14.0, 14.0),
            $this->referencedIndicator('D1', 'Davon Seminar- und Weiterbildungsangebote', '25', '1,9', 701.0),
        ]]);

        self::assertStringNotContainsString('(alle Seminar- und Weiterbildungsangebote)', implode("\n", $this->describe($result)));
    }

    public function testAPageNumberUnderAPageNumberIsNoRestOfAReference(): void
    {
        // bl-afp page 2 (table of contents): the entries stand 16 to 17 apart, the page numbers at 765.
        $entry = static fn(string $text, string $page, float $top): LayoutLine => LayoutBuilder::lineWithRuns([
            [$text, 85.0, 85.0 + 6.0 * mb_strlen($text)],
            [$page, 765.0, 786.0],
        ], $top, 14.0, 16.0);
        $result = $this->detect([[
            $entry('1 LANGFRISTPLANUNG', '11', 174.0),
            $entry('2 MITTELFRISTPLANUNG', '39', 197.0),
            $entry('2.1 Landeskanzlei', '39', 214.0),
            $entry('2.2 Finanz- und Kirchendirektion', '40', 230.0),
            $entry('2.3 Volkswirtschafts- und Gesundheitsdirektion', '45', 246.0),
            $entry('2.4 Bau- und Umweltschutzdirektion', '50', 263.0),
        ]]);

        self::assertStringNotContainsString('Landeskanzlei 2.2', implode("\n", $this->describe($result)));
    }

    public function testTheNextNumberOfAChartAxisIsNoWrappedLabel(): void
    {
        // bl-afp page 36 (a bar chart axis beside the text of the strengths): "0,0" under "0,5" is the next tick.
        $tick = static fn(string $number, string $text, float $top): LayoutLine => LayoutBuilder::lineWithRuns([
            [$number, 96.0, 109.0],
            [$text, 480.0, 480.0 + 6.0 * mb_strlen($text)],
        ], $top, 14.0, 17.0);
        $text = static fn(string $text, float $top): LayoutLine => LayoutBuilder::lineWithRuns([[$text, 480.0, 480.0 + 6.0 * mb_strlen($text)]], $top, 14.0, 17.0);
        $result = $this->detect([[
            $tick('2,5', '– Der Einzigartigkeit der Römerstadt Augusta Raurica', 600.0),
            $tick('2,0', 'kann noch mehr Rechnung getragen werden.', 620.0),
            $tick('1,5', 'Sportverbänden soll weiter gestärkt werden.', 661.0),
            $tick('1,0', '– Es gilt, die starke wirtschaftliche Entwicklung, die', 684.0),
            $text('Lagegunst und den Anlagedruck auf Boden und', 701.0),
            $tick('0,5', 'Immobilien proaktiv zu nutzen, um dem Druck auf den', 719.0),
            $text('Wohnungsmarkt zu begegnen.', 736.0),
            LayoutBuilder::lineWithRuns([['0,0', 96.0, 109.0]], 752.0, 11.0, 11.0),
        ]]);

        self::assertStringNotContainsString('0,5 0,0', implode("\n", $this->describe($result)));
        self::assertStringNotContainsString('0,50,0', implode("\n", $this->describe($result)));
    }

    public function testJoinsTheRestOfAHyphenatedLabelThatStartsAtItsText(): void
    {
        // A Ratschlag of 2025, page 10: the label starts with a bullet and spaces, its second line under the text.
        $result = $this->detect([[
            $this->amount('Neue Ausgaben Grün- und Freiraum', '1’951’000', 400.0, 137.0),
            $this->amount('Entwicklungsbeitrag Grün- und Freiraum', '96’000', 400.0 + self::PITCH, 137.0),
            $this->amount('Jährliche zusätzliche Folgekosten Unterhalt Grün- und Frei-', '11’500', 400.0 + 2 * self::PITCH, 137.0),
            LayoutBuilder::lineWithRuns([['raum (ZBE)', 164.0, 254.0]], 400.0 + 3 * self::PITCH),
            $this->amount('Total Gesamtkosten (inkl. MwSt.)', '2’058’500', 400.0 + 4 * self::PITCH, 110.0),
        ]]);

        self::assertSame([
            'table: Neue Ausgaben Grün- und Freiraum | 1’951’000 / Entwicklungsbeitrag Grün- und Freiraum | 96’000'
                . ' / Jährliche zusätzliche Folgekosten Unterhalt Grün- und Freiraum (ZBE) | 11’500'
                . ' / Total Gesamtkosten (inkl. MwSt.) | 2’058’500',
        ], $this->describe($result));
    }

    public function testKeepsALabelRowInsideTheTableAndGivesOneAtTheEndBack(): void
    {
        $result = $this->detect([[
            $this->amount('Total Investitionskosten', '5’571’000', 400.0, 99.0),
            LayoutBuilder::lineWithRuns([['Wiederkehrende Kosten ab 2029', 99.0, 466.0, true]], 400.0 + self::PITCH),
            $this->amount('Personal', '150’000', 400.0 + 2 * self::PITCH, 207.0),
            $this->amount('Unterhalt', '90’000', 400.0 + 3 * self::PITCH, 207.0),
            LayoutBuilder::lineWithRuns([['Weitere Kosten entstehen nicht', 99.0, 400.0]], 400.0 + 4 * self::PITCH),
        ]]);

        self::assertSame([
            'table: Total Investitionskosten | 5’571’000 / Wiederkehrende Kosten ab 2029 |  / Personal | 150’000 / Unterhalt | 90’000',
            'Weitere Kosten entstehen nicht',
        ], $this->describe($result));
    }

    public function testAShortGroupTitleWithoutBoldStaysInsideTheTable(): void
    {
        // The cost overview of a Ratschlag of 2025 (green spaces Kronenplatz and Schulgasse), page 10: rows 1.6 pitches apart.
        $rowPitch = 1.6 * self::PITCH;
        $result = $this->detect([[
            ...LayoutBuilder::bodyLines([
                'Nachfolgend dargestellte Kosten sind als Bruttokosten zu verstehen, sie belaufen sich auf',
                '2,058 Mio. Franken und setzen sich wie folgt zusammen:',
                'Die Kosten sind gerundet und verstehen sich inklusive Mehrwertsteuer.',
            ], 300.0),
            LayoutBuilder::lineWithRuns([['Übersicht Gesamtkosten', 110.0, 309.0, true], ['Fr.', 789.0, 815.0, true]], 400.0),
            LayoutBuilder::lineWithRuns([['zu Lasten Investitionsrechnung (s. Kap. 6.1)', 110.0, 437.0]], 400.0 + $rowPitch),
            $this->amount('Neue Ausgaben Grün- und Freiraum', '1’951’000', 400.0 + 2 * $rowPitch, 137.0),
            LayoutBuilder::lineWithRuns([['zu Lasten Erfolgsrechnung (s. Kap. 6.2)', 110.0, 405.0]], 400.0 + 3 * $rowPitch),
            $this->amount('Entwicklungsbeitrag Grün- und Freiraum', '96’000', 400.0 + 4 * $rowPitch, 137.0),
            $this->amount('Total Gesamtkosten', '2’058’500', 400.0 + 5 * $rowPitch, 110.0),
        ]]);

        self::assertSame([
            'Nachfolgend dargestellte Kosten sind als Bruttokosten zu verstehen, sie belaufen sich auf',
            '2,058 Mio. Franken und setzen sich wie folgt zusammen:',
            'Die Kosten sind gerundet und verstehen sich inklusive Mehrwertsteuer.',
            'table: Übersicht Gesamtkosten | Fr. / zu Lasten Investitionsrechnung (s. Kap. 6.1) |  / Neue Ausgaben Grün- und Freiraum | 1’951’000'
                . ' / zu Lasten Erfolgsrechnung (s. Kap. 6.2) |  / Entwicklungsbeitrag Grün- und Freiraum | 96’000 / Total Gesamtkosten | 2’058’500',
        ], $this->describe($result));
    }

    public function testAParagraphBetweenTwoGroupsOfRowsIsNoRow(): void
    {
        $result = $this->detect([[
            $this->amount('Hardware', '1’533’000', 400.0),
            $this->amount('Software', '220’000', 400.0 + self::PITCH),
            $this->amount('Total', '5’571’000', 400.0 + 2 * self::PITCH),
            LayoutBuilder::lineWithRuns([['Nachstehend folgen die gebundenen Ausgaben, die der Grosse Rat', 99.0, 700.0]], 400.0 + 4 * self::PITCH),
            LayoutBuilder::lineWithRuns([['nicht bewilligen muss, weil sie gebunden sind.', 99.0, 500.0]], 400.0 + 5 * self::PITCH),
            $this->amount('Unterhalt', '15’000', 400.0 + 7 * self::PITCH),
            $this->amount('Betrieb', '20’000', 400.0 + 8 * self::PITCH),
        ]]);

        self::assertSame([
            'table: Hardware | 1’533’000 / Software | 220’000 / Total | 5’571’000',
            'Nachstehend folgen die gebundenen Ausgaben, die der Grosse Rat',
            'nicht bewilligen muss, weil sie gebunden sind.',
            'Unterhalt 15’000',
            'Betrieb 20’000',
        ], $this->describe($result));
    }

    public function testASentenceThatIntroducesTheNextRowsIsNoRow(): void
    {
        $result = $this->detect([[
            $this->amount('Hardware', '1’533’000', 400.0),
            $this->amount('Software', '220’000', 400.0 + self::PITCH),
            $this->amount('Total', '5’571’000', 400.0 + 2 * self::PITCH),
            LayoutBuilder::lineWithRuns([['Nachstehend sind die gebundenen Ausgaben aufgeführt:', 99.0, 500.0]], 400.0 + 3 * self::PITCH),
            $this->amount('Unterhalt', '15’000', 400.0 + 4 * self::PITCH),
            $this->amount('Betrieb', '20’000', 400.0 + 5 * self::PITCH),
        ]]);

        self::assertSame('table: Hardware | 1’533’000 / Software | 220’000 / Total | 5’571’000', $this->describe($result)[0]);
        self::assertSame('Nachstehend sind die gebundenen Ausgaben aufgeführt:', $this->describe($result)[1]);
    }

    public function testTwoLabelRowsInARowEndTheTable(): void
    {
        $result = $this->detect([[
            $this->amount('Hardware', '1’533’000', 400.0),
            $this->amount('Software', '220’000', 400.0 + self::PITCH),
            $this->amount('Total', '5’571’000', 400.0 + 2 * self::PITCH),
            LayoutBuilder::lineWithRuns([['Weitere Angaben', 99.0, 220.0]], 400.0 + 3 * self::PITCH),
            LayoutBuilder::lineWithRuns([['Die Folgekosten', 99.0, 220.0]], 400.0 + 4 * self::PITCH),
            $this->amount('Unterhalt', '15’000', 400.0 + 5 * self::PITCH),
        ]]);

        self::assertSame([
            'table: Hardware | 1’533’000 / Software | 220’000 / Total | 5’571’000',
            'Weitere Angaben',
            'Die Folgekosten',
            'Unterhalt 15’000',
        ], $this->describe($result));
    }

    public function testALabelThatWrapsAboveItsAmountBelongsToTheTable(): void
    {
        // An Ausgabenbericht of 2025, page 7: wrapped labels set tighter than the body text, the amount on their last line.
        $result = $this->detect([[
            ...LayoutBuilder::bodyLines([
                'Für den Aufbau und den Betrieb einer kantonalen Daten- und KI-Plattform werden gesamthaft fol-',
                'gende Mittel benötigt:',
            ], 136.0),
            LayoutBuilder::lineWithRuns([['Investitionskosten (u. a. Projektmanagement, Betriebsaufbau,', 94.0, 554.0]], 193.0),
            LayoutBuilder::lineWithRuns([['Hardware, Software)', 94.0, 269.0], ['4\'805’810', 732.0, 808.0]], 209.0),
            LayoutBuilder::lineWithRuns([['Einmalige Kosten zu Lasten der Erfolgsrechnung (Pilotbetrieb)', 94.0, 703.0], ['687’000', 746.0, 809.0]], 228.0),
            LayoutBuilder::lineWithRuns([['Wiederkehrende Folgekosten für den Betrieb (Personal- und', 94.0, 540.0]], 250.0),
            LayoutBuilder::lineWithRuns([['Sachkosten; Lizenzen)', 94.0, 396.0], ['966’000', 746.0, 809.0]], 266.0),
            ...LayoutBuilder::bodyLines(['Die Umsetzung des Vorhabens ist für die Jahre 2026 bis 2028 geplant.'], 307.0),
        ]]);

        self::assertSame([
            'Für den Aufbau und den Betrieb einer kantonalen Daten- und KI-Plattform werden gesamthaft fol-',
            'gende Mittel benötigt:',
            'table: Investitionskosten (u. a. Projektmanagement, Betriebsaufbau, Hardware, Software) | 4\'805’810'
                . ' / Einmalige Kosten zu Lasten der Erfolgsrechnung (Pilotbetrieb) | 687’000'
                . ' / Wiederkehrende Folgekosten für den Betrieb (Personal- und Sachkosten; Lizenzen) | 966’000',
            'Die Umsetzung des Vorhabens ist für die Jahre 2026 bis 2028 geplant.',
        ], $this->describe($result));
    }

    public function testATableDoesNotContinueOnTheNextPage(): void
    {
        // The rows of the second page lie a little lower than the last row of the first: only the page break separates them.
        $result = $this->detect([
            [
                $this->dates(['Phasen', 'von'], 100.0),
                $this->dates(['Entwurfsplanung', 'Januar 2026'], 100.0 + self::PITCH),
                $this->dates(['Ausführung', 'Oktober 2027'], 100.0 + 2 * self::PITCH),
            ],
            [
                $this->dates(['Betrieb', 'Oktober 2029'], 150.0),
                $this->dates(['Abschluss', 'Dezember 2029'], 150.0 + self::PITCH),
                $this->dates(['Übergabe', 'Januar 2030'], 150.0 + 2 * self::PITCH),
            ],
        ]);

        self::assertSame([BlockKind::Table, BlockKind::Table], array_map(static fn(FlowItem $item): ?BlockKind => $item->block?->kind, $result->items));
        self::assertSame([0, 1], array_map(static fn(FlowItem $item): int => $item->pageIndex, $result->items));
    }

    public function testALoneOAtItsOwnTabStopNextToOneTextIsNoTableRow(): void
    {
        // 26.5406.01: Word's second bullet. Three such lines in a row look like a table of two columns, but they are the
        // items of a list (ListDetector takes them).
        $lines = [];
        foreach (['[... bisherige Buchstaben a–g]', 'h) die Informatikkommission (IK).', 'i) die Kommission für Bildung.'] as $index => $text) {
            $lines[] = LayoutBuilder::lineWithRuns([['o', 106.0, 117.0], [$text, 159.0, 360.0]], 917.0 + $index * self::PITCH);
        }

        $draft = StructureDraft::fromLayout(LayoutBuilder::layout([LayoutBuilder::page($lines)]));

        self::assertSame($draft, $this->detector()->apply($draft));
    }

    public function testANumberedListWithTheTextAtATabStopStaysLines(): void
    {
        $lines = [];
        foreach (['Auf welcher Grundlage basiert die Ausserbetriebnahme?', 'Wie viele Unfälle sind bekannt?', 'Ist der Regierungsrat bereit?'] as $index => $question) {
            $lines[] = LayoutBuilder::lineWithRuns([[($index + 1) . '.', 136.0, 153.0], [$question, 168.0, 717.0]], 695.0 + $index * 22.0);
        }

        $draft = StructureDraft::fromLayout(LayoutBuilder::layout([LayoutBuilder::page($lines)]));

        self::assertSame($draft, $this->detector()->apply($draft));
    }

    public function testBodyTextWithAStrayGapStaysLines(): void
    {
        $result = $this->detect([[
            LayoutBuilder::lineWithRuns([['An den Grossen Rat', 94.0, 257.0, true], ['24.5111.02', 686.0, 773.0, true]], 216.0),
            ...LayoutBuilder::bodyLines(['Das Büro des Grossen Rates hat die nachstehende Schriftliche Anfrage', 'dem Regierungsrat zur Beantwortung überwiesen.'], 216.0 + self::PITCH),
        ]]);

        self::assertSame([
            'An den Grossen Rat 24.5111.02',
            'Das Büro des Grossen Rates hat die nachstehende Schriftliche Anfrage',
            'dem Regierungsrat zur Beantwortung überwiesen.',
        ], $this->describe($result));
    }

    public function testAStrayLineRightAboveATableDoesNotHideTheTable(): void
    {
        $result = $this->detect([[
            LayoutBuilder::lineWithRuns([['Die Kosten zeigt die folgende Übersicht', 94.0, 400.0], ['Seite 3', 600.0, 650.0]], 400.0),
            $this->amount('Hardware', '1’533’000', 400.0 + self::PITCH),
            $this->amount('Software', '220’000', 400.0 + 2 * self::PITCH),
            $this->amount('Reserve', '10’000', 400.0 + 3 * self::PITCH),
            $this->amount('Total', '1’763’000', 400.0 + 4 * self::PITCH),
        ]]);

        self::assertSame([
            'Die Kosten zeigt die folgende Übersicht Seite 3',
            'table: Hardware | 1’533’000 / Software | 220’000 / Reserve | 10’000 / Total | 1’763’000',
        ], $this->describe($result));
    }

    public function testInsideARefusedCandidateOnlyATableWithAmountsIsTaken(): void
    {
        // The columns of a page set in two columns of text with bold key words: refused as a whole, and its lower lines
        // line up like a table of short keys, but nothing confirms it as a table.
        $result = $this->detect([[
            LayoutBuilder::lineWithRuns([['Die Querung muss mit der Entwicklung', 94.0, 400.0], ['Kosten:', 600.0, 650.0, true]], 400.0),
            $this->dates(['Zuständigkeiten:', 'Stadtgärtnerei'], 400.0 + self::PITCH),
            $this->dates(['Abhängigkeiten:', 'Amt für Mobilität'], 400.0 + 2 * self::PITCH),
            $this->dates(['Kosten:', 'Immobilien Basel-Stadt'], 400.0 + 3 * self::PITCH),
        ]]);

        self::assertSame([
            'Die Querung muss mit der Entwicklung Kosten:',
            'Zuständigkeiten: Stadtgärtnerei',
            'Abhängigkeiten: Amt für Mobilität',
            'Kosten: Immobilien Basel-Stadt',
        ], $this->describe($result));
    }

    /**
     * Known limit, documented: three lines of keys and values at tab stops (a letterhead) look like a table of two short
     * columns, and nothing tells them apart from a real one.
     */
    public function testKeysAndValuesAtTabStopsBecomeATable(): void
    {
        $result = $this->detect([[
            LayoutBuilder::lineWithRuns([['Nr.', 94.0, 110.0], ['23/23/11.9G', 200.0, 290.0]], 100.0),
            LayoutBuilder::lineWithRuns([['Vom', 94.0, 120.0], ['07.06.2023', 200.0, 280.0]], 100.0 + self::PITCH),
            LayoutBuilder::lineWithRuns([['Basel,', 94.0, 130.0], ['7. Juni 2023', 200.0, 290.0]], 100.0 + 2 * self::PITCH),
        ]]);

        self::assertSame(['table: Nr. | 23/23/11.9G / Vom | 07.06.2023 / Basel, | 7. Juni 2023'], $this->describe($result));
    }

    public function testAFootnoteOfTheSameSizeUnderATableIsNoRowOfIt(): void
    {
        // The tasks and finance plan of Basel-Landschaft 2027–2030, page 164: the footnotes are set as large as the rows.
        $result = $this->detect([[
            $this->budgetRow('46 Transferertrag', ['-348.398', '-455.775', '-468.806'], 338.0),
            $this->budgetRow('49 Interne Fakturen', ['-0.023', '-0.026', '-0.026'], 357.0),
            $this->budgetRow('Total Ertrag', ['-510.409', '-578.317', '-591.220'], 377.0),
            $this->budgetRow('Ergebnis Erfolgsrechnung', ['-7.613', '-60.851', '-59.247'], 397.0),
            // Page 181: a short note ends inside the second column of amounts.
            LayoutBuilder::lineWithRuns([['1', 85.0, 94.0], ['Es wird auf die Kommentierung des Teils Personal verwiesen.', 111.0, 417.0]], 433.0, 11.0, 14.0),
            LayoutBuilder::lineWithRuns([['2', 85.0, 94.0], ['Der Transferaufwand im Budget 2027 steigt hauptsächlich aufgrund des höheren Aufwands um 12.5', 111.0, 797.0]], 449.0, 11.0, 14.0),
        ]]);

        self::assertSame([
            'table: 46 Transferertrag | -348.398 | -455.775 | -468.806 / 49 Interne Fakturen | -0.023 | -0.026 | -0.026'
                . ' / Total Ertrag | -510.409 | -578.317 | -591.220 / Ergebnis Erfolgsrechnung | -7.613 | -60.851 | -59.247',
            '1 Es wird auf die Kommentierung des Teils Personal verwiesen.',
            '2 Der Transferaufwand im Budget 2027 steigt hauptsächlich aufgrund des höheren Aufwands um 12.5',
        ], $this->describe($result));
    }

    public function testAShortFootnoteSetOffFromTheTableIsNoRowOfIt(): void
    {
        // The same plan, page 352: the note ends before the columns of values begin; a gap sets it off.
        $result = $this->detect([[
            $this->budgetRow('46 Transferertrag', ['-5.372', '-5.252', '-4.877'], 885.0),
            $this->budgetRow('49 Interne Fakturen', ['-0.426', '-0.289', '-0.391'], 905.0),
            $this->budgetRow('Total Ertrag', ['-5.857', '-5.597', '-5.289'], 924.0),
            $this->budgetRow('Ergebnis Erfolgsrechnung', ['96.787', '97.808', '102.487'], 945.0),
            LayoutBuilder::lineWithRuns([['1', 85.0, 94.0], ['Details siehe Transferaufwand und -Ertrag', 111.0, 317.0]], 980.0, 11.0, 14.0),
        ]]);

        self::assertCount(2, $result->items);
        self::assertCount(4, $result->items[0]->block->rows ?? []);
    }

    public function testAHeadingInLargerTypeKeepsTheNotesAboveItOutOfTheNextTable(): void
    {
        // The same plan, page 213: two notes, the heading of the comparison in larger type and its table.
        $result = $this->detect([[
            LayoutBuilder::lineWithRuns([['1', 85.0, 94.0], ['Für den Vollzug des Fischereigesetzes ist eine Aufstockung im Bereich Wildtiere', 111.0, 797.0]], 421.0, 11.0, 14.0),
            LayoutBuilder::lineWithRuns([['2', 85.0, 94.0], ['Ab 2027 erfolgt eine durch den Kanton Basel-Stadt finanzierte Erhöhung', 111.0, 792.0]], 454.0, 11.0, 14.0),
            LayoutBuilder::line('ABWEICHUNGEN ZUM AFP VORJAHR (IN MIO. CHF)', 489.0, 14.0, false, 88.0, 412.0, 17.0),
            $this->budgetRow('AFP 2027-2030', ['7.135', '6.572', '7.020'], 526.0),
            $this->budgetRow('AFP 2026-2029', ['6.317', '5.754', '6.325'], 545.0),
            $this->budgetRow('Abweichung', ['0.818', '0.818', '0.695'], 564.0),
        ]]);

        self::assertSame([
            '1 Für den Vollzug des Fischereigesetzes ist eine Aufstockung im Bereich Wildtiere',
            '2 Ab 2027 erfolgt eine durch den Kanton Basel-Stadt finanzierte Erhöhung',
            'ABWEICHUNGEN ZUM AFP VORJAHR (IN MIO. CHF)',
            'table: AFP 2027-2030 | 7.135 | 6.572 | 7.020 / AFP 2026-2029 | 6.317 | 5.754 | 6.325 / Abweichung | 0.818 | 0.818 | 0.695',
        ], $this->describe($result));
    }

    public function testAFootnoteBelowTwoRowsMakesNoThirdRow(): void
    {
        // The same plan, page 323: the unit of the row above does not line up, so only two indicator rows are left.
        $result = $this->detect([[
            $this->budgetRow('A2 Belegungsquote Gefängnisse', ['92', '80', '90'], 254.0),
            $this->budgetRow('B1 Belegungsquote MZJE Arxhof', ['48', '74', '74'], 270.0),
            LayoutBuilder::lineWithRuns([['1', 85.0, 94.0], ['Die Massnahmen- und Vollzugstage sind gestiegen, deshalb wird dieser Wert erhöht.', 111.0, 533.0]], 302.0, 11.0, 14.0),
        ]]);

        self::assertCount(3, $result->items);
    }

    public function testARowWithAShortNoteBesideItsNumberStaysInTheTable(): void
    {
        // A number before a text that reaches over no two columns of values is a row, not a footnote.
        $result = $this->detect([[
            $this->budgetRow('Total Aufwand', ['502.796', '517.466', '531.973'], 259.0),
            $this->budgetRow('Total Ertrag', ['-510.409', '-578.317', '-591.220'], 278.0),
            $this->budgetRow('Ergebnis', ['-7.613', '-60.851', '-59.247'], 297.0),
            LayoutBuilder::lineWithRuns([['46', 85.0, 99.0], ['Transferertrag', 111.0, 200.0], ['-0.165', 400.0, 431.0]], 316.0),
        ]]);

        self::assertCount(1, $result->items);
        self::assertCount(4, $result->items[0]->block->rows ?? []);
    }

    public function testAHeadingInLargerTypeEndsTheTable(): void
    {
        // The same document, page 357: the heading of the next table stands in larger type right under the notes.
        $result = $this->detect([[
            $this->budgetRow('Ergebnis Erfolgsrechnung', ['39.548', '42.271', '43.732'], 837.0),
            $this->budgetRow('Total Ertrag', ['-29.648', '-27.734', '-28.223'], 856.0),
            $this->budgetRow('Total Aufwand', ['69.197', '70.005', '71.955'], 875.0),
            LayoutBuilder::line('DETAILS TRANSFERAUFWAND UND -ERTRAG (IN MIO. CHF)', 910.0, 14.0, false, 85.0, 463.0, 17.0),
            $this->budgetRow('Berufsbildung', ['19.305', '18.540', '19.326'], 945.0),
        ]]);

        self::assertSame([
            'table: Ergebnis Erfolgsrechnung | 39.548 | 42.271 | 43.732 / Total Ertrag | -29.648 | -27.734 | -28.223 / Total Aufwand | 69.197 | 70.005 | 71.955',
            'DETAILS TRANSFERAUFWAND UND -ERTRAG (IN MIO. CHF)',
            'Berufsbildung 19.305 18.540 19.326',
        ], $this->describe($result));
    }

    public function testProseInLargerTypeUnderATableIsNoRowOfIt(): void
    {
        // The budget report of the finance commission 2027, page 50: rows of 12 points, prose of 17 points below with the
        // margin note beside its lines.
        $result = $this->detect([[
            $this->staff(['Jugendanwaltschaft', '28.2', '27.8'], 606.0),
            $this->staff(['Strafbefehlsabteilung', '18.3', '16.6'], 639.0),
            $this->staff(['Total', '323.8', '305.7'], 672.0),
            LayoutBuilder::lineWithRuns([['Aus Sicht der Finanzkommission ist es deshalb wichtig, dass die zusätz-', 128.0, 659.0], ['FKom formuliert', 716.0, 810.0]], 714.0, 17.0, 18.0),
            LayoutBuilder::lineWithRuns([['lichen Stellen mit den entsprechenden organisatorischen Anpassungen', 128.0, 664.0], ['Erwartungen', 734.0, 807.0]], 733.0, 17.0, 18.0),
        ]]);

        self::assertSame([
            'table: Jugendanwaltschaft | 28.2 | 27.8 / Strafbefehlsabteilung | 18.3 | 16.6 / Total | 323.8 | 305.7',
            'Aus Sicht der Finanzkommission ist es deshalb wichtig, dass die zusätz- FKom formuliert',
            'lichen Stellen mit den entsprechenden organisatorischen Anpassungen Erwartungen',
        ], $this->describe($result));
    }

    public function testAHeaderOfItsOwnOverOtherColumnsStartsAnotherTable(): void
    {
        // The same report, page 43: below the operating figures a second table of the headcount, set off by a blank line.
        $result = $this->detect([[
            $this->figures(['in Mio. Franken', 'Rechnung 2025', 'Budget 2026', 'Budget 2027'], 135.0, true),
            $this->figures(['Betriebsaufwand', '467.2', '468.0', '493.1'], 155.0),
            $this->figures(['Betriebsertrag', '141.2', '147.5', '149.6'], 173.0),
            $this->figures(['Betriebsergebnis', '326.0', '320.5', '343.4'], 190.0),
            LayoutBuilder::lineWithRuns([['2026', 365.0, 395.0], ['2027', 502.0, 532.0], ['Differenz', 617.0, 668.0]], 222.0, 12.0, 13.0),
            LayoutBuilder::lineWithRuns([['Headcount (Plafond)', 133.0, 247.0], ['1’977.3', 353.0, 392.0], ['2’005.9', 489.0, 528.0], ['+ 28.6', 632.0, 669.0]], 243.0, 12.0, 13.0),
        ]]);

        self::assertSame([
            'table: in Mio. Franken | Rechnung 2025 | Budget 2026 | Budget 2027 / Betriebsaufwand | 467.2 | 468.0 | 493.1'
                . ' / Betriebsertrag | 141.2 | 147.5 | 149.6 / Betriebsergebnis | 326.0 | 320.5 | 343.4',
            '2026 2027 Differenz',
            'Headcount (Plafond) 1’977.3 2’005.9 + 28.6',
        ], $this->describe($result));
    }

    public function testLabelsSetOffInsideATableWithoutAHeaderStayInIt(): void
    {
        // The annual accounts of the Verein Regio Basiliensis (26.0645.01, page 38): the balance sheet items share their
        // columns, each under its dates; nothing tells that the dates head another table.
        $result = $this->detect([[
            $this->figures(['Total Forderungen', '36’276.69', '2’079.50', '1.00'], 190.0),
            $this->figures(['Vorräte', '1’000.00', '2’000.00', '2.00'], 208.0),
            $this->figures(['Guthaben', '3’000.00', '4’000.00', '3.00'], 226.0),
            LayoutBuilder::lineWithRuns([['31.12.2025', 339.0, 399.0], ['31.12.2024', 476.0, 536.0]], 262.0, 12.0, 13.0),
            $this->figures(['Mietzinskaution', '3’030.80', '3’028.80', '4.00'], 280.0),
        ]]);

        self::assertCount(1, $result->items);
        self::assertCount(5, $result->items[0]->block->rows ?? []);
    }

    public function testLabelsWithYearsInTheFirstColumnStayInTheTable(): void
    {
        // The finance plan of Basel-Landschaft, page 93: one table of two plans and their difference, each under labels
        // of its own, set without a gap.
        $result = $this->detect([[
            $this->figures(['AFP 2026–2029', 'B 2026', 'F 2027', 'F 2028'], 135.0, true),
            $this->figures(['Ressourcenausgleich', '-7,0', '-22,5', '-31,8'], 155.0),
            $this->figures(['Ressourcenindex', '97,7', '95,5', '94,6'], 173.0),
            $this->figures(['AFP 2027–2030', 'B 2027', 'F 2028', 'F 2029'], 190.0, true),
            $this->figures(['Ressourcenausgleich', '-18,5', '-22,6', '-19,5'], 208.0),
        ]]);

        self::assertCount(1, $result->items);
        self::assertCount(5, $result->items[0]->block->rows ?? []);
    }

    public function testARefusedTableIsNotCutAboveTheRowThatDoesNotFit(): void
    {
        // The budget of Basel-Stadt for 2027, page 317: the number of the total stands apart from its label, unlike in
        // the rows above. A table without
        // its total would be a piece of a table.
        $lines = [
            LayoutBuilder::lineWithRuns([['in Mio. Franken', 85.0, 141.0], ['2025', 375.0, 393.0], ['2026', 446.0, 464.0], ['2027', 516.0, 534.0, true], ['Abweichungen', 760.0, 814.0]], 987.0, 8.0, 8.0),
            LayoutBuilder::lineWithRuns([['Rechnung', 356.0, 394.0], ['Budget', 438.0, 464.0], ['Budget', 506.0, 534.0, true], ['B27/B26', 643.0, 675.0], ['B27/R25', 782.0, 814.0]], 1005.0, 8.0, 8.0),
            LayoutBuilder::lineWithRuns([['411 Anteil Nationalbankgewinn', 85.0, 236.0], ['55.2', 374.0, 393.0], ['44.6', 445.0, 464.0], ['44.6', 516.0, 535.0], ['0.0', 592.0, 606.0], ['0.0%', 652.0, 674.0], ['-10.6', 722.0, 745.0], ['-19.3%', 782.0, 814.0]], 1034.0, 10.0, 10.0),
            LayoutBuilder::lineWithRuns([['412 Konzessionen', 85.0, 173.0], ['28.3', 374.0, 393.0], ['28.1', 445.0, 464.0], ['28.6', 516.0, 535.0], ['0.5', 592.0, 606.0], ['1.7%', 652.0, 674.0], ['0.4', 731.0, 745.0], ['1.3%', 792.0, 814.0]], 1053.0, 10.0, 10.0),
            LayoutBuilder::lineWithRuns([['41', 85.0, 96.0, true], ['Regalien und Konzessionen', 108.0, 245.0, true], ['83.5', 373.0, 393.0, true], ['72.7', 444.0, 464.0, true], ['73.2', 515.0, 535.0, true], ['0.5', 591.0, 605.0, true], ['0.7%', 651.0, 674.0, true], ['-10.3', 721.0, 744.0, true], ['-12.3%', 782.0, 815.0, true]], 1081.0, 10.0, 10.0),
        ];

        self::assertSame($this->textsOf($lines), $this->describe($this->detect([$lines])));
    }

    public function testNumberedNotesAreNoTable(): void
    {
        // The finance plan of Basel-Landschaft, page 154: the notes below the indicators, their numbers at the left.
        $lines = [
            LayoutBuilder::lineWithRuns([['1', 85.0, 94.0], ['Gründe für die Erhöhung sind insbesondere Teilzeitanstellungen, befristete Ersatzanstellungen aufgrund von Mutterschaft oder Krankheit,', 111.0, 796.0]], 352.0, 11.0, 14.0),
            LayoutBuilder::lineWithRuns([['die Besetzung von Vakanzen, neue Stellen in der Steuerverwaltung und der Aufbau der kantonalen Cyberorganisation. Dieser Indikator', 111.0, 779.0]], 368.0, 11.0, 14.0),
            LayoutBuilder::lineWithRuns([['bezieht sich auf die Anzahl der Mitarbeitenden, nicht auf die Anzahl der Vollzeitäquivalente (FTE).', 111.0, 589.0]], 383.0, 11.0, 14.0),
            LayoutBuilder::lineWithRuns([['2', 85.0, 94.0], ['Der mit dem AFP 2025-2028 eingeführte Indikator «Anfragen zu Gemeindethemen» wurde anhand des Gemeinderats-Wahljahres 2023', 111.0, 787.0]], 397.0, 11.0, 14.0),
            LayoutBuilder::lineWithRuns([['budgetiert, welches aussergewöhnlich viele Anfragen aufwies. In der Folge wurde der Fokus vermehrt auf die Schulung von', 111.0, 731.0]], 413.0, 11.0, 14.0),
            LayoutBuilder::lineWithRuns([['Gemeindebehörden gelegt, was sich auszuzahlen scheint. Zudem besteht ein Trend zu weniger Anfragen, welche dafür umfangreicher', 111.0, 782.0]], 428.0, 11.0, 14.0),
            LayoutBuilder::lineWithRuns([['und komplexer ausfallen.', 111.0, 235.0]], 443.0, 11.0, 14.0),
            LayoutBuilder::lineWithRuns([['3', 85.0, 94.0], ['In den vergangenen Jahren führte der konsequente Rückgang der Mitgliederzahlen zu abnehmenden Kantonsbeiträgen. Voraussichtlich', 111.0, 787.0]], 457.0, 11.0, 14.0),
            LayoutBuilder::lineWithRuns([['wird sich dies auch in den kommenden Jahren fortsetzen. Die Entwicklung der Mitgliederzahlen berechnet sich anhand des Mittelwerts', 111.0, 790.0]], 473.0, 11.0, 14.0),
            LayoutBuilder::lineWithRuns([['der letzten 3 Jahre, um aktuellere Tendenzen besser abzubilden. Es handelt sich jeweils um den Wert per Ende September des Vorjahres.', 111.0, 792.0]], 488.0, 11.0, 14.0),
        ];

        self::assertSame($this->textsOf($lines), $this->describe($this->detect([$lines])));
    }

    public function testABoldRowOfAmountsIsNoHeader(): void
    {
        // The same report, page 141: the totals of a table whose rows above are not part of it.
        $result = $this->detect([[
            LayoutBuilder::lineWithRuns([['Total Transferaufwand', 85.0, 201.0, true], ['0.100', 336.0, 367.0, true], ['0.100', 400.0, 431.0, true], ['0.100', 464.0, 495.0, true], ['0.000', 518.0, 550.0, true], ['0%', 579.0, 595.0, true], ['0.100', 628.0, 659.0, true], ['0.100', 692.0, 723.0, true], ['0.100', 756.0, 787.0, true]], 513.0, 11.0, 15.0),
            LayoutBuilder::lineWithRuns([['Total Transferertrag', 85.0, 186.0, true]], 536.0, 11.0, 15.0),
            LayoutBuilder::lineWithRuns([['Transfers (netto)', 85.0, 171.0, true], ['0.100', 336.0, 367.0, true], ['0.100', 400.0, 431.0, true], ['0.100', 464.0, 495.0, true], ['0.000', 518.0, 550.0, true], ['0%', 579.0, 595.0, true], ['0.100', 628.0, 659.0, true], ['0.100', 692.0, 723.0, true], ['0.100', 756.0, 787.0, true]], 557.0, 11.0, 15.0),
        ]]);

        $rows = $result->items[0]->block->rows ?? [];
        self::assertCount(3, $rows);
        self::assertFalse($rows[0]->header);
    }

    public function testABoldOpeningBalanceIsNoHeaderAndStaysInItsTable(): void
    {
        // The annual report of the BVB for 2025 (26.0720.01, page 17): the statement of equity opens with a bold row
        // of figures, which does not line up like the rows below it.
        $result = $this->detect([[
            LayoutBuilder::lineWithRuns([['Bestand am 1. Januar 2025', 986.0, 1134.0, true], ['172', 1265.0, 1284.0, true], ['631', 1286.0, 1305.0, true], ['540', 1307.0, 1326.0, true], ['–2129', 1388.0, 1422.0, true], ['300', 1424.0, 1443.0, true], ['24 035 881', 1506.0, 1561.0, true], ['194 538 121', 1616.0, 1677.0, true]], 256.0, 11.0, 15.0),
            LayoutBuilder::lineWithRuns([['Ergebnisverwendung 2024', 986.0, 1120.0], ['—', 1313.0, 1326.0], ['–1 396 564', 1387.0, 1444.0], ['1 396 564', 1510.0, 1560.0], ['—', 1664.0, 1677.0]], 275.0, 11.0, 15.0),
            LayoutBuilder::lineWithRuns([['Jahreserfolg', 986.0, 1046.0], ['—', 1313.0, 1326.0], ['—', 1427.0, 1444.0], ['–1 353 318', 1504.0, 1561.0], ['–1 353 318', 1620.0, 1677.0]], 294.0, 11.0, 15.0),
            LayoutBuilder::lineWithRuns([['Bestand am 31. Dezember 2025', 986.0, 1161.0, true], ['172', 1265.0, 1284.0, true], ['631', 1286.0, 1305.0, true], ['540', 1307.0, 1326.0, true], ['–3 525 864', 1384.0, 1446.0, true], ['24 079 127', 1506.0, 1561.0, true], ['193 184 803', 1616.0, 1677.0, true]], 326.0, 11.0, 15.0),
        ]]);

        $rows = $result->items[0]->block->rows ?? [];
        self::assertCount(4, $rows);
        self::assertFalse($rows[0]->header);
    }

    public function testADraftWithoutTabularLinesStaysAsItIs(): void
    {
        $draft = new StructureDraft([FlowItem::ofBlock(TextBlock::paragraph('Fertig.'), 0)], []);

        self::assertSame($draft, $this->detector()->apply($draft));
    }

    public function testReadsATableWithAColumnOfOneCell(): void
    {
        $result = $this->detect([[...$this->transfers(100.0)]]);

        self::assertSame([
            'table:  | Kt. | R 2025 | B 2026 / Beitrag Archiv | 36 | 0.100 | 0.100 / Total Aufwand |  | 0.100 | 0.100 / Total Ertrag |  | 0.100 | 0.100',
        ], $this->describe($result));
    }

    public function testTheShorterTableWithoutWrappedLabelsGoesBeforeColumnsOfOneCell(): void
    {
        // The header and two rows are a table by themselves. "Basel" wraps below its row, so the full candidate goes
        // on to the row with the single "36". "Kt." stands so close to "R 2025" that both are one segment.
        $number = LayoutBuilder::lineWithRuns([['Beitrag Archiv', 85.0, 190.0], ['36', 305.0, 318.0], ['0.100', 336.0, 367.0], ['0.100', 400.0, 431.0]], 190.0);
        $result = $this->detect([[
            LayoutBuilder::lineWithRuns([['Konto', 85.0, 190.0, true], ['Kt.', 305.0, 320.0, true], ['R 2025', 325.0, 367.0, true], ['B 2026', 400.0, 431.0, true]], 100.0),
            $this->transfersRow(['Total Aufwand', null, '0.100', '0.100'], 119.0),
            $this->transfersRow(['Total Ertrag', null, '0.100', '0.100'], 138.0),
            LayoutBuilder::line('Basel', 152.0, left: 85.0, right: 110.0),
            LayoutBuilder::line('Übrige Beiträge', 171.0, left: 85.0, right: 170.0),
            $number,
        ]]);

        self::assertSame('table: Konto | Kt. R 2025 | B 2026 / Total Aufwand | 0.100 | 0.100 / Total Ertrag | 0.100 | 0.100', $this->describe($result)[0]);
    }

    /** bl-afp-2027-2030, page 237: the first row wraps to "(Abschr.)", which only the rows below tell apart. */
    public function testARowCutOffAtItsWrappedLabelIsNoTableOfItsOwn(): void
    {
        $result = $this->detect([[
            $this->transfersRow(['', 'Kt.', 'R 2025', 'B 2026'], 100.0, true),
            $this->transfersRow(['', '', 'VJ abs.', 'VJ %'], 115.0, true),
            $this->transfersRow(['CH Innovationspark', '36', '0.100', '0.100'], 115.0 + self::PITCH),
            LayoutBuilder::line('(Abschr.)', 115.0 + self::PITCH + 15.0, left: 85.0, right: 129.0),
            $this->transfersRow(['Verbandsbeiträge', '36', '0.100', '0.100'], 115.0 + 3 * self::PITCH),
        ]]);

        self::assertStringContainsString('CH Innovationspark (Abschr.) | 36', implode("\n", $this->describe($result)));
    }

    /**
     * The transfers of bl-afp-2027-2030, page 141: only one row has an account number under "Kt.".
     *
     * @return list<LayoutLine>
     */
    private function transfers(float $top): array
    {
        return [
            $this->transfersRow(['', 'Kt.', 'R 2025', 'B 2026'], $top, true),
            $this->transfersRow(['Beitrag Archiv', '36', '0.100', '0.100'], $top + self::PITCH),
            $this->transfersRow(['Total Aufwand', null, '0.100', '0.100'], $top + 2 * self::PITCH),
            $this->transfersRow(['Total Ertrag', null, '0.100', '0.100'], $top + 3 * self::PITCH),
        ];
    }

    /**
     * @param array{string, ?string, string, string} $cells label, account number, two amounts; empty or null: no cell
     */
    private function transfersRow(array $cells, float $top, bool $bold = false): LayoutLine
    {
        $extents = [[85.0, 190.0], [283.0, 296.0], [336.0, 367.0], [400.0, 431.0]];
        $runs = [];

        foreach ($cells as $column => $text) {
            if ($text !== null && $text !== '') {
                $runs[] = [$text, $extents[$column][0], $extents[$column][1], $bold];
            }
        }

        return LayoutBuilder::lineWithRuns($runs, $top);
    }

    private function detector(): TableDetector
    {
        return new TableDetector(new TableBuilder(new LineJoiner()));
    }

    /**
     * @param list<list<LayoutLine>> $pages
     */
    private function detect(array $pages): StructureDraft
    {
        $layout = LayoutBuilder::layout(array_map(static fn(array $lines) => LayoutBuilder::page($lines), $pages));

        return $this->detector()->apply(StructureDraft::fromLayout($layout));
    }

    /**
     * A row of the table "Termine" (25.0711.01, page 11): cells at the left edges 102 and 484, or the given ones.
     *
     * @param array{string, string} $cells
     */
    private function dates(array $cells, float $top, float $firstLeft = 102.0, float $secondLeft = 484.0): LayoutLine
    {
        return LayoutBuilder::lineWithRuns([
            [$cells[0], $firstLeft, $firstLeft + 7.0 * mb_strlen($cells[0])],
            [$cells[1], $secondLeft, $secondLeft + 7.0 * mb_strlen($cells[1])],
        ], $top);
    }

    /**
     * A row of an indicator table: a label and a value that ends at 400.
     */
    private function indicator(string $label, string $value, float $top, float $labelLeft = 56.85): LayoutLine
    {
        return LayoutBuilder::lineWithRuns([
            [$label, $labelLeft, $labelLeft + 5.0 * mb_strlen($label)],
            [$value, 400.0 - 5.0 * mb_strlen($value), 400.0],
        ], $top, 9.0, 9.0);
    }

    /**
     * A row of an indicator table as pdftohtml delivers it: the code and the label are one fragment at 85 (56.85 pt).
     */
    private function codedIndicator(string $code, string $label, string $value, float $top): LayoutLine
    {
        $text = $code . ' ' . $label;

        return LayoutBuilder::lineWithRuns([
            [$text, 85.3, 85.3 + 6.0 * mb_strlen($text)],
            [$value, 600.0 - 8.0 * mb_strlen($value), 600.0],
        ], $top, 9.0, 9.0);
    }

    /**
     * A row of the indicator table of bl-afp page 172: the code and the label are one fragment at 85, the unit, one
     * value that ends at 722 and the references of the footnotes at 791.
     */
    private function referencedIndicator(string $code, string $label, string $value, string $reference, float $top): LayoutLine
    {
        $text = $code . ' ' . $label;

        return LayoutBuilder::lineWithRuns([
            [$text, 85.0, 85.0 + 6.0 * mb_strlen($text)],
            ['Anzahl', 371.0, 404.0],
            [$value, 722.0 - 6.0 * mb_strlen($value), 722.0],
            [$reference, 791.0, 791.0 + 5.0 * mb_strlen($reference)],
        ], $top, 14.0, 14.0);
    }

    /**
     * A row of the cost table: a label and an amount that ends at 815.
     */
    private function amount(string $label, string $amount, float $top, float $labelLeft = 99.0): LayoutLine
    {
        return LayoutBuilder::lineWithRuns([
            [$label, $labelLeft, $labelLeft + 7.0 * mb_strlen($label)],
            [$amount, 815.0 - 7.0 * mb_strlen($amount), 815.0],
        ], $top);
    }

    /**
     * @param list<string> $amounts
     */
    private function budgetRow(string $label, array $amounts, float $top, bool $bold = false): LayoutLine
    {
        $runs = [[$label, 85.0, 85.0 + 6.0 * mb_strlen($label), $bold]];

        foreach ($amounts as $column => $amount) {
            $right = 367.0 + 64.0 * $column;
            $runs[] = [$amount, $right - 6.0 * mb_strlen($amount), $right, $bold];
        }

        return LayoutBuilder::lineWithRuns($runs, $top, 11.0, 14.0);
    }

    /**
     * @param array{string, string, string} $cells
     */
    private function staff(array $cells, float $top): LayoutLine
    {
        return LayoutBuilder::lineWithRuns([
            [$cells[0], 133.0, 249.0],
            [$cells[1], 269.0, 299.0],
            [$cells[2], 312.0, 342.0],
        ], $top, 12.0, 13.0);
    }

    /**
     * A row with a label at 133 and three columns that end at 399, 536 and 668.
     *
     * @param array{string, string, string, string} $cells
     */
    private function figures(array $cells, float $top, bool $bold = false): LayoutLine
    {
        $runs = [[$cells[0], 133.0, 133.0 + 6.0 * mb_strlen($cells[0]), $bold]];

        foreach ([399.0, 536.0, 668.0] as $column => $right) {
            $runs[] = [$cells[$column + 1], $right - 6.0 * mb_strlen($cells[$column + 1]), $right, $bold];
        }

        return LayoutBuilder::lineWithRuns($runs, $top, 12.0, 13.0);
    }

    /**
     * @param list<LayoutLine> $lines
     *
     * @return list<string>
     */
    private function textsOf(array $lines): array
    {
        return array_map(static fn(LayoutLine $line): string => $line->text, $lines);
    }

    /**
     * @return list<string> the text of each line, and "table: a | b / c | d" for each table
     */
    private function describe(StructureDraft $draft): array
    {
        return array_map(static function (FlowItem $item): string {
            if ($item->line !== null) {
                return $item->line->text;
            }

            $rows = $item->block?->rows ?? [];

            return 'table: ' . implode(' / ', array_map(
                static fn(TableRow $row): string => implode(' | ', array_map(static fn(TableCell $cell): string => $cell->text, $row->cells)),
                $rows,
            ));
        }, $draft->items);
    }
}
