<?php

declare(strict_types=1);

namespace PdfReader\Tests\Unit\Structure;

use PdfReader\Document\CellAlignment;
use PdfReader\Document\TableCell;
use PdfReader\Document\TableRow;
use PdfReader\Layout\LayoutLine;
use PdfReader\Layout\OutlineEntry;
use PdfReader\Structure\AmountText;
use PdfReader\Structure\FlowItem;
use PdfReader\Structure\GroupedAmountListDetector;
use PdfReader\Structure\GroupedAmountListFinder;
use PdfReader\Structure\StructureDraft;
use PdfReader\Tests\Support\LayoutBuilder;
use PHPUnit\Framework\TestCase;

/**
 * Small made up pages with the positions of the lists of credits of the Zurich budget (page 3).
 */
final class GroupedAmountListDetectorTest extends TestCase
{
    public function testReadsAGroupedListOfAmountsAsOneTableWithItsHeader(): void
    {
        $result = $this->detect([
            $this->header('Budgetkredite in Franken', 'Budgetentwurf', 104.0),
            $this->headerLine('Regierungsrat', 122.0),
            $this->headerLine('(26.8.2026)', 140.0),
            ...$this->list(),
            $this->heading('1Legende:', 420.0),
        ]);

        self::assertSame([
            'table: Budgetkredite in Franken | Budgetentwurf Regierungsrat (26.8.2026)'
            . ' / Direktion der Justiz und des Innern | '
            . ' / 2201 Generalsekretariat Direktion der Justiz und des Innern | '
            . ' / Budgetkredit Erfolgsrechnung | –34 190 364'
            . ' / Budgetkredit Investitionsrechnung | –8 187 780'
            . ' / 2204 Staatsanwaltschaft | '
            . ' / Budgetkredit Erfolgsrechnung | –115 952 917'
            . ' / Budgetkredit Investitionsrechnung | 0'
            . ' / Leistungsindikatoren L6, L7 und L8 | '
            . ' / 2205 Jugendstrafrechtspflege | '
            . ' / Budgetkredit Erfolgsrechnung | –42 292 033',
            '1Legende:',
        ], $this->describe($result));
    }

    public function testAListWithoutLinesAboveItHasNoHeaderRow(): void
    {
        $rows = $this->rowsOfTheTable($this->detect($this->list()));

        self::assertCount(10, $rows);
        self::assertSame([], array_filter($rows, static fn(TableRow $row): bool => $row->header));
    }

    public function testKeepsTheEmphasisAndTheAlignmentOfTheCells(): void
    {
        $rows = $this->rowsOfTheTable($this->detect($this->list()));

        self::assertEquals(
            [new TableCell('2204 Staatsanwaltschaft', bold: true), new TableCell('', CellAlignment::Right)],
            $rows[4]->cells,
        );
    }

    public function testALineOfTextAcrossTheWholeWidthAboveTheListIsNoHeader(): void
    {
        $result = $this->detect([
            LayoutBuilder::lineWithRuns([['Der Kantonsrat beschliesst die folgenden Budgetkredite', 85.0, 844.0]], 158.0),
            ...$this->list(),
        ]);

        self::assertSame('Der Kantonsrat beschliesst die folgenden Budgetkredite', $this->describe($result)[0]);
    }

    public function testAHeadingInLargerTypeAboveTheListIsNotOneOfItsRows(): void
    {
        $result = $this->detect([
            LayoutBuilder::lineWithRuns([['Budgetkredite', 85.0, 400.0, true]], 158.0, size: 15.0),
            ...$this->list(),
        ]);

        self::assertSame('Budgetkredite', $this->describe($result)[0]);
    }

    public function testOneGroupHeadingThatFollowsAGroupRowIsEnough(): void
    {
        $rows = $this->rowsOfTheTable($this->detect([
            $this->heading('2251 Bezirksräte', 176.0),
            $this->value('Budgetkredit Erfolgsrechnung', '–9 885 934', 194.0),
            $this->value('Budgetkredit Investitionsrechnung', '0', 212.0),
            $this->heading('Sicherheitsdirektion', 248.0),
            $this->heading('3000 Generalsekretariat Sicherheitsdirektion', 266.0),
            $this->value('Budgetkredit Erfolgsrechnung', '–5 448 202', 284.0),
            $this->value('Budgetkredit Investitionsrechnung', '–100 000', 302.0),
            $this->heading('3100 Kantonspolizei', 320.0),
            $this->value('Budgetkredit Erfolgsrechnung', '–507 790 362', 338.0),
        ]));

        self::assertCount(9, $rows);
    }

    public function testLeavesACostTableWithOneHeadingPerGroupAlone(): void
    {
        $this->assertLeftAlone([
            $this->heading('Investitionen', 100.0),
            $this->value('Gebäude', '1 200 000', 118.0),
            $this->value('Umgebung', '200 000', 136.0),
            $this->value('Ausstattung', '100 000', 154.0),
            $this->heading('Betrieb', 172.0),
            $this->value('Personal', '300 000', 190.0),
            $this->value('Unterhalt', '40 000', 208.0),
            $this->value('Energie', '20 000', 226.0),
        ]);
    }

    public function testLeavesATableOfContentsWithPageNumbersAlone(): void
    {
        $this->assertLeftAlone([
            $this->heading('Teil A', 100.0),
            $this->heading('Grundlagen', 118.0),
            $this->value('Auftrag', '3', 136.0),
            $this->value('Vorgehen', '5', 154.0),
            $this->heading('Teil B', 172.0),
            $this->heading('Ergebnisse', 190.0),
            $this->value('Befunde', '8', 208.0),
            $this->value('Beurteilung', '12', 226.0),
            $this->heading('Teil C', 244.0),
            $this->heading('Folgerungen', 262.0),
            $this->value('Antrag', '15', 280.0),
        ]);
    }

    public function testLeavesAListWithFewerThanFiveValuesAlone(): void
    {
        $lines = $this->list();
        array_pop($lines);

        $this->assertLeftAlone($lines);
    }

    public function testASentenceBetweenTheRowsEndsTheList(): void
    {
        $lines = $this->list();
        array_splice($lines, 7, 0, [LayoutBuilder::lineWithRuns([['Der Kredit wird nicht beansprucht.', 85.0, 400.0]], 290.0)]);

        $this->assertLeftAlone($lines);
    }

    public function testANumberedHeadingAboveTheListIsNotOneOfItsRows(): void
    {
        $result = $this->detect([$this->heading('3.2 Investitionen nach Direktionen', 158.0), ...$this->list()]);

        self::assertSame('3.2 Investitionen nach Direktionen', $this->describe($result)[0]);
        self::assertStringStartsWith('table: Direktion der Justiz', $this->describe($result)[1]);
    }

    public function testTheRestOfAWrappedNumberedHeadingStaysOutOfTheList(): void
    {
        $result = $this->detect([
            $this->heading('3 Investitionen der Direktionen und', 144.0),
            $this->heading('Ämter', 158.0),
            ...$this->list(),
        ]);

        self::assertSame(['3 Investitionen der Direktionen und', 'Ämter'], array_slice($this->describe($result), 0, 2));
    }

    public function testANumberedHeadingBetweenTheRowsEndsTheList(): void
    {
        $lines = $this->list();
        array_splice($lines, 7, 0, [$this->heading('3.3 Kredite', 290.0)]);

        $this->assertLeftAlone($lines);
    }

    public function testABookmarkedHeadingAboveTheFirstAmountIsNotOneOfTheRows(): void
    {
        $result = $this->detect(
            [$this->heading('Investitionen nach Direktionen', 158.0), ...$this->list()],
            [new OutlineEntry('Investitionen nach Direktionen', 1, 1)],
        );

        self::assertSame('Investitionen nach Direktionen', $this->describe($result)[0]);
    }

    public function testABookmarkedGroupRowWithAnAccountNumberStaysARow(): void
    {
        $lines = $this->list();
        $result = $this->detect($lines, [new OutlineEntry('2201 Generalsekretariat Direktion der Justiz und des Innern', 1, 1)]);

        self::assertCount(10, $this->rowsOfTheTable($result));
    }

    public function testABookmarkedGroupRowBetweenTheAmountsStaysARow(): void
    {
        $lines = $this->list();
        $lines[5] = $this->heading('Staatsanwaltschaft', 262.0);
        $result = $this->detect($lines, [new OutlineEntry('Staatsanwaltschaft', 1, 1)]);

        self::assertCount(10, $this->rowsOfTheTable($result));
    }

    public function testAWrappedLabelOfAnAmountIsOneRow(): void
    {
        $lines = $this->list();
        $lines[6] = $this->note('Beiträge an die Gemeinden für den', 280.0);
        $lines[7] = $this->value('öffentlichen Verkehr', '–115 952 917', 298.0);
        $lines[8] = $this->value('Unterhalt', '300 000', 316.0);

        $rows = $this->rowsOfTheTable($this->detect($lines));

        self::assertCount(9, $rows);
        self::assertSame('Beiträge an die Gemeinden für den öffentlichen Verkehr', $rows[5]->cells[0]->text);
        self::assertSame('–115 952 917', $rows[5]->cells[1]->text);
    }

    public function testAWrappedLabelOfTheFirstAmountStartsTheList(): void
    {
        $lines = [
            $this->note('Beiträge an die Gemeinden für den', 100.0),
            $this->value('öffentlichen Verkehr', '4 500 000', 114.0),
            $this->value('Unterhalt', '300 000', 132.0),
            $this->heading('Direktion', 150.0),
            $this->heading('2201 Generalsekretariat', 168.0),
            $this->value('Erfolgsrechnung', '–34 190 364', 186.0),
            $this->value('Investitionsrechnung', '0', 204.0),
            $this->value('Einlagen', '0', 222.0),
        ];

        self::assertStringStartsWith(
            'table: Beiträge an die Gemeinden für den öffentlichen Verkehr | 4 500 000 / ',
            $this->describe($this->detect($lines))[0],
        );
    }

    public function testANoteOnIndicatorsAboveAnAmountStaysARowOfItsOwn(): void
    {
        $lines = $this->list();
        $lines[9] = $this->note('Leistungsindikatoren L1 und L2', 334.0);

        $rows = $this->rowsOfTheTable($this->detect($lines));

        self::assertSame('Leistungsindikatoren L1 und L2', $rows[8]->cells[0]->text);
        self::assertSame('Budgetkredit Erfolgsrechnung', $rows[9]->cells[0]->text);
    }

    public function testTheNotesRightBelowTheLastAmountBelongToTheList(): void
    {
        $result = $this->detect([
            ...$this->list(),
            $this->note('Leistungsindikatoren L3, L11 und L12', 370.0),
            $this->heading('1Legende:', 402.0),
        ]);

        self::assertStringEndsWith(' / Leistungsindikatoren L3, L11 und L12 | ', $this->describe($result)[0]);
        self::assertSame('1Legende:', $this->describe($result)[1]);
    }

    public function testRunningTextRightBelowTheLastAmountStaysText(): void
    {
        $result = $this->detect([
            ...$this->list(),
            $this->note('Die Kredite der Direktionen werden mit dem Budget', 370.0),
            $this->note('beschlossen und jährlich überprüft.', 388.0),
        ]);

        self::assertSame(['Die Kredite der Direktionen werden mit dem Budget', 'beschlossen und jährlich überprüft.'], array_slice($this->describe($result), 1));
    }

    public function testALineFurtherBelowTheLastAmountIsNoNoteOfTheList(): void
    {
        $result = $this->detect([...$this->list(), $this->note('Anhang zum Budget', 400.0)]);

        self::assertSame('Anhang zum Budget', $this->describe($result)[1]);
    }

    /**
     * @return list<LayoutLine> five value rows with their groups; the second group row is wrapped
     */
    private function list(): array
    {
        return [
            $this->heading('Direktion der Justiz und des Innern', 176.0),
            $this->heading('2201 Generalsekretariat Direktion der Justiz', 194.0),
            $this->heading('und des Innern', 208.0),
            $this->value('Budgetkredit Erfolgsrechnung', '–34 190 364', 226.0),
            $this->value('Budgetkredit Investitionsrechnung', '–8 187 780', 244.0),
            $this->heading('2204 Staatsanwaltschaft', 262.0),
            $this->value('Budgetkredit Erfolgsrechnung', '–115 952 917', 280.0),
            $this->value('Budgetkredit Investitionsrechnung', '0', 298.0),
            $this->note('Leistungsindikatoren L6, L7 und L8', 316.0),
            $this->heading('2205 Jugendstrafrechtspflege', 334.0),
            $this->value('Budgetkredit Erfolgsrechnung', '–42 292 033', 352.0),
        ];
    }

    private function header(string $label, string $value, float $top): LayoutLine
    {
        return LayoutBuilder::lineWithRuns([[$label, 85.0, 300.0], [$value, 740.0, 844.0]], $top);
    }

    private function headerLine(string $value, float $top): LayoutLine
    {
        return LayoutBuilder::lineWithRuns([[$value, 740.0, 844.0]], $top);
    }

    private function heading(string $text, float $top): LayoutLine
    {
        return LayoutBuilder::lineWithRuns([[$text, 85.0, 400.0, true]], $top);
    }

    private function note(string $text, float $top): LayoutLine
    {
        return LayoutBuilder::lineWithRuns([[$text, 85.0, 400.0]], $top);
    }

    private function value(string $label, string $amount, float $top): LayoutLine
    {
        return LayoutBuilder::lineWithRuns([[$label, 85.0, 300.0], [$amount, 780.0, 844.0]], $top);
    }

    /**
     * @param list<LayoutLine> $lines
     */
    private function assertLeftAlone(array $lines): void
    {
        $draft = $this->draftOf($lines);

        self::assertSame($draft, $this->detector()->apply($draft));
    }

    /**
     * @param list<LayoutLine>   $lines
     * @param list<OutlineEntry> $outline
     */
    private function detect(array $lines, array $outline = []): StructureDraft
    {
        return $this->detector()->apply($this->draftOf($lines, $outline));
    }

    /**
     * @param list<LayoutLine>   $lines
     * @param list<OutlineEntry> $outline
     */
    private function draftOf(array $lines, array $outline = []): StructureDraft
    {
        return StructureDraft::fromLayout(LayoutBuilder::layout([LayoutBuilder::page($lines)], $outline));
    }

    private function detector(): GroupedAmountListDetector
    {
        return new GroupedAmountListDetector(new GroupedAmountListFinder(new AmountText()));
    }

    /**
     * @return list<TableRow>
     */
    private function rowsOfTheTable(StructureDraft $draft): array
    {
        self::assertCount(1, $draft->items);

        return $draft->items[0]->block->rows ?? [];
    }

    /**
     * @return list<string> the text of each line, the rows of each table
     */
    private function describe(StructureDraft $draft): array
    {
        $describeRow = static fn(TableRow $row): string => implode(' | ', array_map(static fn(TableCell $cell): string => $cell->text, $row->cells));

        return array_map(
            static fn(FlowItem $item): string => $item->line->text ?? 'table: ' . implode(' / ', array_map($describeRow, $item->block->rows ?? [])),
            $draft->items,
        );
    }
}
