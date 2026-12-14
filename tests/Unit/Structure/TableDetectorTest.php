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

    public function testKeepsTheTableAboveATotalThatDoesNotFitItsColumns(): void
    {
        // The budget of Basel-Stadt for 2027, page 317: the number of the total stands apart from its label, unlike in
        // the rows above.
        $result = $this->detect([[
            LayoutBuilder::lineWithRuns([['in Mio. Franken', 85.0, 141.0], ['2025', 375.0, 393.0], ['2026', 446.0, 464.0], ['2027', 516.0, 534.0, true], ['Abweichungen', 760.0, 814.0]], 987.0, 8.0, 8.0),
            LayoutBuilder::lineWithRuns([['Rechnung', 356.0, 394.0], ['Budget', 438.0, 464.0], ['Budget', 506.0, 534.0, true], ['B27/B26', 643.0, 675.0], ['B27/R25', 782.0, 814.0]], 1005.0, 8.0, 8.0),
            LayoutBuilder::lineWithRuns([['411 Anteil Nationalbankgewinn', 85.0, 236.0], ['55.2', 374.0, 393.0], ['44.6', 445.0, 464.0], ['44.6', 516.0, 535.0], ['0.0', 592.0, 606.0], ['0.0%', 652.0, 674.0], ['-10.6', 722.0, 745.0], ['-19.3%', 782.0, 814.0]], 1034.0, 10.0, 10.0),
            LayoutBuilder::lineWithRuns([['412 Konzessionen', 85.0, 173.0], ['28.3', 374.0, 393.0], ['28.1', 445.0, 464.0], ['28.6', 516.0, 535.0], ['0.5', 592.0, 606.0], ['1.7%', 652.0, 674.0], ['0.4', 731.0, 745.0], ['1.3%', 792.0, 814.0]], 1053.0, 10.0, 10.0),
            LayoutBuilder::lineWithRuns([['41', 85.0, 96.0, true], ['Regalien und Konzessionen', 108.0, 245.0, true], ['83.5', 373.0, 393.0, true], ['72.7', 444.0, 464.0, true], ['73.2', 515.0, 535.0, true], ['0.5', 591.0, 605.0, true], ['0.7%', 651.0, 674.0, true], ['-10.3', 721.0, 744.0, true], ['-12.3%', 782.0, 815.0, true]], 1081.0, 10.0, 10.0),
        ]]);

        self::assertSame([
            'table: in Mio. Franken | 2025 | 2026 | 2027 |  |  |  | Abweichungen'
                . ' / Rechnung |  | Budget | Budget |  | B27/B26 |  | B27/R25'
                . ' / 411 Anteil Nationalbankgewinn | 55.2 | 44.6 | 44.6 | 0.0 | 0.0% | -10.6 | -19.3%'
                . ' / 412 Konzessionen | 28.3 | 28.1 | 28.6 | 0.5 | 1.7% | 0.4 | 1.3%',
            '41 Regalien und Konzessionen 83.5 72.7 73.2 0.5 0.7% -10.3 -12.3%',
        ], $this->describe($result));
    }

    public function testAShortenedTableEndsBelowTheWholeOfAWrappedRow(): void
    {
        // A report of the Universitaetsspital (26.0655.02, page 5): the rows below do not fit, and the label "Sachaufwand
        // inkl. Finanzaufwand" goes on in the next line, so the table ends below the whole of that row.
        $result = $this->detect([[
            LayoutBuilder::lineWithRuns([['In Mio. Franken', 136.0, 262.0, true], ['2025', 495.0, 536.0, true], ['2024', 691.0, 732.0, true]], 213.0, 17.0, 18.0),
            LayoutBuilder::lineWithRuns([['Gesamtbetrag', 136.0, 251.0, true], ['165,9', 493.0, 539.0], ['156,6', 689.0, 735.0]], 233.0, 17.0, 18.0),
            LayoutBuilder::lineWithRuns([['Personalaufwand', 136.0, 277.0, true], ['-112,8', 490.0, 541.0], ['-110,9', 686.0, 737.0]], 253.0, 17.0, 18.0),
            LayoutBuilder::lineWithRuns([['Sachaufwand inkl. Finanzaufwand', 136.0, 408.0, true], ['-59,9', 494.0, 536.0], ['-56,8', 691.0, 733.0]], 272.0, 17.0, 18.0),
            LayoutBuilder::lineWithRuns([['und Abschreibungen', 136.0, 306.0, true]], 291.0, 17.0, 18.0),
            LayoutBuilder::lineWithRuns([['EBITDA', 136.0, 202.0, true], ['1,7 (1,0 %)', 473.0, 558.0], ['−3,0 (−1,9 %)', 660.0, 760.0]], 311.0, 17.0, 18.0),
            LayoutBuilder::lineWithRuns([['Unternehmensergebnis', 136.0, 325.0, true], ['−5,9', 497.0, 530.0], ['−9,8', 694.0, 727.0]], 331.0, 17.0, 18.0),
        ]]);

        self::assertSame([
            'table: In Mio. Franken | 2025 | 2024 / Gesamtbetrag | 165,9 | 156,6 / Personalaufwand | -112,8 | -110,9'
                . ' / Sachaufwand inkl. Finanzaufwand und Abschreibungen | -59,9 | -56,8',
            'EBITDA 1,7 (1,0 %) −3,0 (−1,9 %)',
            'Unternehmensergebnis −5,9 −9,8',
        ], $this->describe($result));
    }

    public function testAShortenedTableDoesNotCutAWrappedLabel(): void
    {
        // The same page, the second line of the label set a little further down than there, so that it is no
        // continuation line (no page of the corpora holds such a gap). The table must not end between the two.
        $result = $this->detect([[
            LayoutBuilder::lineWithRuns([['In Mio. Franken', 136.0, 262.0, true], ['2025', 495.0, 536.0, true], ['2024', 691.0, 732.0, true]], 213.0, 17.0, 18.0),
            LayoutBuilder::lineWithRuns([['Gesamtbetrag', 136.0, 251.0, true], ['165,9', 493.0, 539.0], ['156,6', 689.0, 735.0]], 233.0, 17.0, 18.0),
            LayoutBuilder::lineWithRuns([['Personalaufwand', 136.0, 277.0, true], ['-112,8', 490.0, 541.0], ['-110,9', 686.0, 737.0]], 253.0, 17.0, 18.0),
            LayoutBuilder::lineWithRuns([['Sachaufwand inkl. Finanzaufwand', 136.0, 408.0, true], ['-59,9', 494.0, 536.0], ['-56,8', 691.0, 733.0]], 272.0, 17.0, 18.0),
            LayoutBuilder::lineWithRuns([['und Abschreibungen', 136.0, 306.0, true]], 301.0, 17.0, 18.0),
            LayoutBuilder::lineWithRuns([['EBITDA', 136.0, 202.0, true], ['1,7 (1,0 %)', 473.0, 558.0], ['−3,0 (−1,9 %)', 660.0, 760.0]], 311.0, 17.0, 18.0),
            LayoutBuilder::lineWithRuns([['Unternehmensergebnis', 136.0, 325.0, true], ['−5,9', 497.0, 530.0], ['−9,8', 694.0, 727.0]], 331.0, 17.0, 18.0),
        ]]);

        self::assertSame([
            'table: In Mio. Franken | 2025 | 2024 / Gesamtbetrag | 165,9 | 156,6 / Personalaufwand | -112,8 | -110,9',
            'Sachaufwand inkl. Finanzaufwand -59,9 -56,8',
            'und Abschreibungen',
            'EBITDA 1,7 (1,0 %) −3,0 (−1,9 %)',
            'Unternehmensergebnis −5,9 −9,8',
        ], $this->describe($result));
    }

    public function testAShortenedTableTakesNoRowOfFiguresAsItsHeader(): void
    {
        // The statutes of the Regio Basiliensis (26.0645.01, page 15): without the header line above it, the bold total
        // would head the figures of the rows below.
        $lines = [
            LayoutBuilder::lineWithRuns([['in CHF', 98.0, 150.0, true], ['BS', 342.0, 361.0, true], ['BL', 441.0, 459.0, true], ['AG', 536.0, 556.0, true], ['JU', 640.0, 656.0, true], ['SO', 733.0, 753.0, true], ['Gesamt', 791.0, 844.0, true]], 640.0, 14.0, 14.0),
            LayoutBuilder::lineWithRuns([['TOTAL ORK p.a.', 98.0, 220.0, true], ['39’060', 315.0, 361.0, true], ['39’060', 413.0, 459.0, true], ['10’427', 510.0, 556.0, true], ['1’953', 615.0, 650.0, true], ['1’953', 712.0, 749.0, true], ['92’453', 795.0, 845.0, true]], 670.0, 15.0, 14.0),
            LayoutBuilder::lineWithRuns([['davon', 98.0, 143.0]], 691.0, 15.0, 14.0),
            LayoutBuilder::lineWithRuns([['ORK-Sekretariat', 98.0, 212.0], ['25’060', 316.0, 361.0], ['25’060', 414.0, 459.0], ['6’427', 520.0, 557.0], ['1’286', 620.0, 656.0], ['1’286', 720.0, 755.0], ['59’119', 796.0, 845.0]], 713.0, 15.0, 14.0),
            LayoutBuilder::lineWithRuns([['ORK-Kooperationsfonds', 98.0, 265.0], ['14’000', 316.0, 361.0], ['14’000', 413.0, 458.0], ['4’000', 519.0, 556.0], ['667', 633.0, 656.0], ['667', 727.0, 752.0], ['33’334', 796.0, 845.0]], 734.0, 15.0, 14.0),
            LayoutBuilder::lineWithRuns([['TOTAL 2027-2030', 98.0, 228.0, true], ['156’240', 308.0, 361.0, true], ['156’240', 406.0, 459.0, true], ['41’708', 514.0, 557.0, true], ['7’812', 615.0, 650.0, true], ['7’812', 713.0, 748.0, true], ['369’812', 787.0, 845.0, true]], 764.0, 15.0, 14.0),
            LayoutBuilder::lineWithRuns([['(bisher6)', 98.0, 158.0], ['(155’152)', 299.0, 361.0], ['(155’152)', 397.0, 459.0], ['(41’508)', 503.0, 557.0], ['(7’744)', 606.0, 652.0], ['(7’744)', 704.0, 750.0], ['(367’300)', 782.0, 845.0]], 788.0, 15.0, 14.0),
        ];

        self::assertSame($this->textsOf($lines), $this->describe($this->detect([$lines])));
    }

    public function testAShortenedTableNeedsAmountsBesideItsFirstColumn(): void
    {
        // A climate report (26.1326.01, page 15): the measures are numbered and marked, the numbers on the left are the
        // only figures.
        $lines = [
            LayoutBuilder::lineWithRuns([['1', 114.0, 125.0], ['M', 162.0, 177.0], ['MVG2a: Einführung einer Beschaffungspflicht für klimafreundliche Industrie- und', 197.0, 683.0]], 631.0, 14.0, 15.0),
            LayoutBuilder::lineWithRuns([['Kälteanlagen mit mehr als 3kg Füllmenge Kältemittel', 197.0, 516.0]], 647.0, 14.0, 15.0),
            LayoutBuilder::lineWithRuns([['1', 114.0, 125.0], ['M', 162.0, 177.0], ['MVG2b: Prüfung und Umsetzung des Ersatzes bestehender Industrie- und Kälte-', 197.0, 680.0]], 663.0, 14.0, 15.0),
            LayoutBuilder::lineWithRuns([['anlagen', 197.0, 249.0]], 678.0, 14.0, 15.0),
            LayoutBuilder::lineWithRuns([['1', 114.0, 125.0], ['M', 162.0, 177.0], ['MVG2c: Installation von Leckageerkennungssystemen bei grossen Anlagen', 197.0, 642.0]], 695.0, 14.0, 15.0),
            LayoutBuilder::lineWithRuns([['1', 114.0, 125.0], ['Z', 163.0, 175.0], ['VG3: Der Unterhalt von Grünflächen und Sportanlagen erfolgt 2030 lokal emissi-', 197.0, 680.0]], 718.0, 14.0, 15.0),
            LayoutBuilder::lineWithRuns([['onsfrei.', 197.0, 245.0]], 734.0, 14.0, 15.0),
            LayoutBuilder::lineWithRuns([['1', 114.0, 125.0], ['M', 162.0, 177.0], ['MVG3: End-of-Life-Ersatz aller fossilen Geräte für den Unterhalt von Grünflächen', 197.0, 683.0]], 750.0, 14.0, 15.0),
            LayoutBuilder::lineWithRuns([['und Sportanlagen durch lokal emissionsfreie Alternativen', 197.0, 542.0]], 765.0, 14.0, 15.0),
            LayoutBuilder::lineWithRuns([['2', 114.0, 125.0], ['Z', 163.0, 175.0], ['VG4: Der Wärme- und Stromverbrauch der Verwaltung sinkt weiter.', 197.0, 604.0], ['k.A.', 734.0, 761.0]], 782.0, 14.0, 15.0),
        ];

        self::assertSame($this->textsOf($lines), $this->describe($this->detect([$lines])));
    }

    public function testTheAxisOfAChartBesideRunningTextMakesNoShortenedTable(): void
    {
        // The finance plan of Basel-Landschaft, page 34: the numbers are the axis of a bar chart, beside them a list of
        // strengths in running text.
        $lines = [
            LayoutBuilder::lineWithRuns([['Strassenverkehrsunfälle mit Personenschaden 2024,', 85.0, 348.0, true], ['unter dem schweizerischen Mittelwert).', 480.0, 719.0]], 497.0, 11.0, 17.0),
            LayoutBuilder::lineWithRuns([['pro 1\'000 Einwohner/innen', 85.0, 213.0], ['– Die Prävention in den Bereichen der Jugendgewalt', 468.0, 791.0]], 514.0, 14.0, 17.0),
            LayoutBuilder::lineWithRuns([['3,5', 96.0, 109.0], ['und -kriminalität, Cyberkriminalität und auch im Bereich', 480.0, 813.0]], 538.0, 14.0, 17.0),
            LayoutBuilder::lineWithRuns([['der Bedrohungen soll ausgebaut und weiterentwickelt', 480.0, 808.0]], 555.0, 14.0, 17.0),
            LayoutBuilder::lineWithRuns([['3,0', 96.0, 109.0], ['werden.', 480.0, 533.0]], 570.0, 14.0, 17.0),
            LayoutBuilder::lineWithRuns([['2,5', 96.0, 109.0], ['– Die Bekämpfung der Kriminalität in sämtlichen', 468.0, 762.0]], 596.0, 14.0, 17.0),
            LayoutBuilder::lineWithRuns([['Bereichen soll ausgebaut und verbessert werden.', 480.0, 785.0]], 613.0, 14.0, 17.0),
            LayoutBuilder::lineWithRuns([['2,0', 96.0, 109.0], ['Dies auch in Bereichen, die bisher kaum aktiv bearbei-', 480.0, 804.0]], 630.0, 14.0, 17.0),
            LayoutBuilder::lineWithRuns([['tet werden konnten wie Ausbeutung der Arbeitskraft,', 480.0, 803.0]], 648.0, 14.0, 17.0),
            LayoutBuilder::lineWithRuns([['1,5', 96.0, 109.0], ['niederschwellige Wirtschaftskriminalität oder auch', 480.0, 783.0]], 661.0, 14.0, 17.0),
            LayoutBuilder::lineWithRuns([['1,0', 96.0, 109.0], ['Tier- und Umweltschutz.', 480.0, 625.0]], 682.0, 14.0, 17.0),
            LayoutBuilder::lineWithRuns([['– Die sicherheitspolitische Lage wird zunehmend', 468.0, 768.0]], 706.0, 14.0, 17.0),
            LayoutBuilder::lineWithRuns([['0,5', 96.0, 109.0], ['komplexer und dynamischer. Globale Machtkonflikte,', 480.0, 800.0]], 721.0, 14.0, 17.0),
            LayoutBuilder::lineWithRuns([['hybride Bedrohungen (Cyberangriffe, Desinformation,', 480.0, 803.0]], 740.0, 14.0, 17.0),
            LayoutBuilder::lineWithRuns([['0,0', 96.0, 109.0]], 752.0, 9.0, 11.0),
            LayoutBuilder::lineWithRuns([['Spionage, Sabotage) sowie Störungen kritischer Versor-', 480.0, 809.0]], 758.0, 14.0, 17.0),
        ];

        // The rows further down were read as a table before shortened tables (not covered here).
        self::assertSame(array_slice($this->textsOf($lines), 0, 7), array_slice($this->describe($this->detect([$lines])), 0, 7));
    }

    public function testAShortenedTableHoldsNoSentences(): void
    {
        // The budget of Basel-Stadt for 2027, page 99: the explanations below a table, each with its amount. The whole
        // list is no table yet; a part of it would be one cut out of its list.
        $lines = [
            LayoutBuilder::lineWithRuns([['1', 85, 93, true], ['-4.0', 106, 130], ['Die Abfallrechnung wird gemäss Bericht Totalrevision der Abfallverordnung und RR-Beschluss Nr. 25/33/6', 157, 816]], 193.0, 14.0, 13.0),
            LayoutBuilder::lineWithRuns([['vom 4. November 2025 künftig anstatt beim WSU/AUE beim Tiefbauamt geführt und die Entsorgungskos-', 157, 816]], 211.0, 14.0, 13.0),
            LayoutBuilder::lineWithRuns([['ten werden dementsprechend zum Tiefbauamt transferiert.', 157, 526]], 229.0, 14.0, 13.0),
            LayoutBuilder::lineWithRuns([['-0.3', 106, 130], ['Für die Betriebskosten der WC-Anlagen (Energiekosten, externe Reinigungskosten, Reparaturen und Besei-', 157, 816]], 247.0, 14.0, 13.0),
            LayoutBuilder::lineWithRuns([['tigung von Vandalismus), für die Erweiterung des Konzeptes «Nette Toilette» sowie für die Komposttoiletten', 157, 816]], 265.0, 14.0, 13.0),
            LayoutBuilder::lineWithRuns([['benötigt das Tiefbauamt zusätzliche Budgetmittel.', 157, 469]], 282.0, 14.0, 13.0),
            LayoutBuilder::lineWithRuns([['-0.3', 106, 130], ['Das Tiefbauamt verzeichnet einen höheren Materialaufwand im Bereich der Markierungen und Signale.', 157, 816]], 300.0, 14.0, 13.0),
            LayoutBuilder::lineWithRuns([['Dieser wird auf die Projekte weiterverrechnet.', 157, 440]], 318.0, 14.0, 13.0),
            LayoutBuilder::lineWithRuns([['-0.2', 106, 130], ['Im Bereich des Grünflächenunterhalts führen für neu gebaute oder sanierte Grünflächen, auch im Bereich', 157, 816]], 336.0, 14.0, 13.0),
            LayoutBuilder::lineWithRuns([['der Schul- und Sportanlagen des Kantons Basel-Stadt, zusätzliche Leistungen zu einem höheren Mittelbe-', 157, 816]], 354.0, 14.0, 13.0),
            LayoutBuilder::lineWithRuns([['darf. Die Folgekosten beinhalten die Pflege, Erhalt und Reinigung neuer oder sanierter Flächen.', 157, 747]], 372.0, 14.0, 13.0),
            LayoutBuilder::lineWithRuns([['-0.1', 106, 130], ['Die nicht aktivierbaren Projektkosten sowie Folgekosten, welche im Ratschlag für das Projekt Digitale Un-', 157, 816]], 390.0, 14.0, 13.0),
            LayoutBuilder::lineWithRuns([['terstützung der Instandhaltung beim Tiefbauamt (ERP-I) anfallen, werden im Budget 2027 eingestellt.', 157, 786]], 408.0, 14.0, 13.0),
            LayoutBuilder::lineWithRuns([['+0.5', 106, 132], ['Die Position Kostenerlass bei der Allmendverwaltung des Tiefbauamtes wird gemäss Empfehlung der Fi-', 157, 816]], 426.0, 14.0, 13.0),
            LayoutBuilder::lineWithRuns([['nanzkontrolle von Kontengruppe 36 zu Kontengruppe 31 transferiert.', 157, 587]], 444.0, 14.0, 13.0),
            LayoutBuilder::lineWithRuns([['-0.3', 106, 130], ['Beim Amt für Mobilität entsteht ein befristeter höherer Aufwand für die aktive Projektentwicklung von', 157, 816]], 462.0, 14.0, 13.0),
            LayoutBuilder::lineWithRuns([['Quartierparkings.', 157, 267]], 480.0, 14.0, 13.0),
            LayoutBuilder::lineWithRuns([['2', 85, 93, true], ['-0.1', 106, 130], ['Beim Generalsekretariat fallen höhere Abschreibungen bei den Kleininvestitionen für Projekte an, welche', 157, 816]], 498.0, 14.0, 13.0),
            LayoutBuilder::lineWithRuns([['über den Mehrwertabgabefonds finanziert werden.', 157, 474]], 516.0, 14.0, 13.0),
            LayoutBuilder::lineWithRuns([['3', 85, 93, true], ['-0.5', 106, 130], ['Die Position Kostenerlass bei der Allmendverwaltung des Tiefbauamtes wird gemäss Empfehlung der Fi-', 157, 816]], 534.0, 14.0, 13.0),
            LayoutBuilder::lineWithRuns([['nanzkontrolle von Kontengruppe 36 zu Kontengruppe 31 transferiert.', 157, 587]], 551.0, 14.0, 13.0),
            LayoutBuilder::lineWithRuns([['-3.3', 106, 130], ['Die detaillierten Abweichungsbegründungen des Globalbudget ÖV sind im Kapitel 3.3.8 ersichtlich.', 157, 771]], 569.0, 14.0, 13.0),
            LayoutBuilder::lineWithRuns([['4', 85, 93, true], ['+0.5', 106, 132], ['Der Umsatz aus Plakatkonzessionen beim Tiefbauamt fällt bedingt durch die Mehrwertsteuerpflicht höher', 157, 816]], 587.0, 14.0, 13.0),
            LayoutBuilder::lineWithRuns([['aus, als in den Vorjahren budgetiert.', 157, 381]], 605.0, 14.0, 13.0),
            LayoutBuilder::lineWithRuns([['5', 85.0, 93.0, true], ['+14.6', 106.0, 139.0], ['Die Abfallrechnung wird gemäss Bericht Totalrevision der Abfallverordnung und RR-Beschluss Nr. 25/33/6', 157.0, 816.0]], 623.0, 14.0, 13.0),
            LayoutBuilder::lineWithRuns([['vom 4. November 2025 künftig anstatt beim WSU/AUE beim Tiefbauamt geführt. Aus diesem Grund werden', 157.0, 816.0]], 641.0, 14.0, 13.0),
            LayoutBuilder::lineWithRuns([['die Abfallgebühren zum Tiefbauamt transferiert.', 157.0, 457.0]], 659.0, 14.0, 13.0),
            LayoutBuilder::lineWithRuns([['-5.4', 106.0, 130.0], ['Durch die Totalrevision der Abfallverordnung und die Verschiebung der Abfallrechnung zum Tiefbaumt', 157.0, 816.0]], 677.0, 14.0, 13.0),
            LayoutBuilder::lineWithRuns([['entfällt die Weiterverrechnung der Kosten an das WSU/AUE nach ursprünglicher Verrechnungsart.', 157.0, 767.0]], 695.0, 14.0, 13.0),
        ];

        self::assertSame($this->textsOf($lines), $this->describe($this->detect([$lines])));
    }

    public function testADraftWithoutTabularLinesStaysAsItIs(): void
    {
        $draft = new StructureDraft([FlowItem::ofBlock(TextBlock::paragraph('Fertig.'), 0)], []);

        self::assertSame($draft, $this->detector()->apply($draft));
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
    private function budgetRow(string $label, array $amounts, float $top): LayoutLine
    {
        $runs = [[$label, 85.0, 85.0 + 6.0 * mb_strlen($label)]];

        foreach ($amounts as $column => $amount) {
            $right = 367.0 + 64.0 * $column;
            $runs[] = [$amount, $right - 6.0 * mb_strlen($amount), $right];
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
