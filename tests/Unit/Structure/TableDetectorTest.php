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

        self::assertSame([BlockKind::Table, BlockKind::Table], array_map(static fn (FlowItem $item): ?BlockKind => $item->block?->kind, $result->items));
        self::assertSame([0, 1], array_map(static fn (FlowItem $item): int => $item->pageIndex, $result->items));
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
        $layout = LayoutBuilder::layout(array_map(static fn (array $lines) => LayoutBuilder::page($lines), $pages));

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
                static fn (TableRow $row): string => implode(' | ', array_map(static fn (TableCell $cell): string => $cell->text, $row->cells)),
                $rows,
            ));
        }, $draft->items);
    }
}
