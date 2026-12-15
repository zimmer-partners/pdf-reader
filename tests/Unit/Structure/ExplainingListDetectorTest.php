<?php

declare(strict_types=1);

namespace PdfReader\Tests\Unit\Structure;

use PdfReader\Document\CellAlignment;
use PdfReader\Document\TableCell;
use PdfReader\Document\TableRow;
use PdfReader\Document\TextBlock;
use PdfReader\Layout\LayoutLine;
use PdfReader\Structure\AmountText;
use PdfReader\Structure\ExplainingListDetector;
use PdfReader\Structure\ExplainingListFinder;
use PdfReader\Structure\FlowItem;
use PdfReader\Structure\MarginNumbers;
use PdfReader\Structure\StructureDraft;
use PdfReader\Tests\Support\LayoutBuilder;
use PHPUnit\Framework\TestCase;

/**
 * Small made up pages with the positions of the lists "Wichtigste Abweichungen" of the Basel budget (PDF page 49) and
 * of the notes of the AFP of Basel-Landschaft.
 */
final class ExplainingListDetectorTest extends TestCase
{
    public function testReadsAListThatExplainsTheMarginNumbersAsATable(): void
    {
        $result = $this->detect([
            $this->margin(['1', '2'], 0),
            $this->text('Wichtigste Abweichungen (in 1’000 Franken):', 85.0, 549.0),
            $this->entry('1', '-190.4 Die Erhöhung betrifft im Wesentlichen die departementale Bera-', 106.0, 567.0),
            $this->text('tung für den Datenschutz.', 157.0, 585.0),
            $this->entry('2', '+177.3 Für die räumliche Zusammenführung.', 106.0, 603.0),
            $this->text('Investitionsrechnung', 91.0, 660.0),
        ]);

        self::assertSame([
            'table',
            'Wichtigste Abweichungen (in 1’000 Franken):',
            'table: 1 | -190.4 | Die Erhöhung betrifft im Wesentlichen die departementale Beratung für den Datenschutz.'
            . ' / 2 | +177.3 | Für die räumliche Zusammenführung.',
            'Investitionsrechnung',
        ], $this->describe($result));
    }

    public function testTheCellsAreNeitherBoldNorAHeaderAndTheAmountIsRightAligned(): void
    {
        $result = $this->detect([$this->margin(['1'], 0), $this->entry('1', '-2.5 Die Abweichung.', 106.0, 567.0)]);
        $table = $result->items[1];

        self::assertEquals(
            [new TableRow([new TableCell('1'), new TableCell('-2.5', CellAlignment::Right), new TableCell('Die Abweichung.')])],
            $table->block->rows ?? [],
        );
        self::assertNotNull($table->bounds());
    }

    public function testAListWithoutAmountsGivesTwoColumns(): void
    {
        $result = $this->detect([
            $this->margin(['1', '2'], 0),
            $this->entry('1', 'Das ZBE stellt den Zielpfad dar. Das Wachstum ist', 157.0, 567.0),
            $this->text('auf die Teuerung zurückzuführen.', 157.0, 585.0),
            $this->entry('2', 'Der Kanton muss mehr leisten.', 157.0, 603.0),
        ]);

        self::assertSame(
            'table: 1 | Das ZBE stellt den Zielpfad dar. Das Wachstum ist auf die Teuerung zurückzuführen. / 2 | Der Kanton muss mehr leisten.',
            $this->describe($result)[1],
        );
    }

    public function testAnAmountAndItsTextCanBeTwoRuns(): void
    {
        $result = $this->detect([
            $this->margin(['1'], 0),
            LayoutBuilder::lineWithRuns([['1', 85.0, 93.0], ['-2.5', 106.0, 130.0], ['Die Abweichung resultiert.', 157.0, 816.0]], 875.0),
            $this->text('Details im Kapitel 5.1.', 157.0, 893.0),
        ]);

        self::assertSame('table: 1 | -2.5 | Die Abweichung resultiert. Details im Kapitel 5.1.', $this->describe($result)[1]);
    }

    public function testANumberThatSharesItsRunWithTheTextStartsAnEntry(): void
    {
        $result = $this->detect([
            $this->margin(['9', '10'], 0),
            $this->entry('9', 'Die Veränderungsraten.', 111.0, 617.0),
            $this->text('10 Auf den Steuern juristischer Personen wird ein Zuschlag', 85.0, 635.0),
            $this->text('erhoben.', 111.0, 653.0),
        ]);

        self::assertSame(
            'table: 9 | Die Veränderungsraten. / 10 | Auf den Steuern juristischer Personen wird ein Zuschlag erhoben.',
            $this->describe($result)[1],
        );
    }

    public function testAFurtherAmountOfAnEntryIsARowOfItsOwnWithItsContinuationLines(): void
    {
        $result = $this->detect([
            $this->margin(['2', '3'], 0),
            $this->entry('2', '+33.0 Vergleiche Fussnote 1.', 106.0, 567.0),
            $this->furtherAmount('-3.4', 'Beim Beitrag an die Koordina-', 585.0),
            $this->text('tionsstelle.', 157.0, 603.0),
            $this->furtherAmount('+1.0', 'Der Betriebsbeitrag fällt weg.', 621.0),
            $this->entry('3', '-15.4 Der Beitrag steigt.', 106.0, 639.0),
        ]);

        self::assertSame([
            'table',
            'table: 2 | +33.0 | Vergleiche Fussnote 1. /  | -3.4 | Beim Beitrag an die Koordinationsstelle.'
            . ' /  | +1.0 | Der Betriebsbeitrag fällt weg. / 3 | -15.4 | Der Beitrag steigt.',
        ], $this->describe($result));
    }

    public function testAFurtherAmountCanShareItsRunWithItsText(): void
    {
        $result = $this->detect([
            $this->margin(['1'], 0),
            $this->entry('1', '-2.5 Erstens.', 106.0, 567.0),
            $this->text('+0.9 Zweitens.', 106.0, 585.0),
        ]);

        self::assertSame('table: 1 | -2.5 | Erstens. /  | +0.9 | Zweitens.', $this->describe($result)[1]);
    }

    public function testASignedAmountAwayFromTheAmountPositionIsNoRowOfTheList(): void
    {
        $result = $this->detect([
            $this->margin(['1'], 0),
            $this->entry('1', '-2.5 Erstens.', 106.0, 567.0),
            $this->text('+0.9 Zweitens.', 300.0, 585.0),
        ]);

        self::assertSame('+0.9 Zweitens.', $this->describe($result)[2]);
    }

    public function testFurtherAmountsOnTopOfTheNextPageGoOnWithTheListThatEndsThePageBefore(): void
    {
        $result = $this->detectOnPages([
            [$this->margin(['2', '3'], 0), $this->entry('2', '+33.0 Erstens.', 106.0, 1100.0)],
            [
                $this->furtherAmount('-3.8', 'Zweitens.', 175.0),
                $this->entry('3', '-15.4 Drittens.', 106.0, 193.0),
            ],
        ]);

        self::assertSame(
            ['table', 'table: 2 | +33.0 | Erstens.', 'table:  | -3.8 | Zweitens. / 3 | -15.4 | Drittens.'],
            $this->describe($result),
        );
    }

    public function testFurtherAmountsGoOnWithAListThatTheTableReadingTook(): void
    {
        $list = TextBlock::table([
            new TableRow([new TableCell('2'), new TableCell('+33.0', CellAlignment::Right), new TableCell('Erstens.')]),
            new TableRow([new TableCell(''), new TableCell('-3.4', CellAlignment::Right), new TableCell('Zweitens.')]),
        ]);

        $result = $this->detectOnPages([
            [FlowItem::ofBlock($list, 0, LayoutBuilder::PAGE_HEIGHT)],
            [$this->furtherAmount('-3.8', 'Drittens.', 175.0)],
        ]);

        self::assertSame('table:  | -3.8 | Drittens.', $this->describe($result)[1]);
    }

    public function testFurtherAmountsWithoutAListThatEndsThePageBeforeAreLeftAlone(): void
    {
        $this->assertLeftAlone([$this->margin(['1'], 0), $this->furtherAmount('-3.8', 'Ein Satz.', 175.0)]);

        $draft = $this->draftOfPages([
            [$this->margin(['2'], 0), $this->text('Ein Satz.', 85.0, 1100.0)],
            [$this->furtherAmount('-3.8', 'Ein Satz.', 175.0)],
        ]);

        self::assertSame($draft, $this->detector()->apply($draft));
    }

    public function testTheMarginNumbersOfAllTablesOfTheTwoPagesCount(): void
    {
        $result = $this->detectOnPages([
            [$this->margin(['1', '2'], 0)],
            [
                $this->margin(['3'], 1),
                $this->entry('1', 'Erstens.', 157.0, 567.0),
                $this->entry('2', 'Zweitens.', 157.0, 585.0),
                $this->entry('3', 'Drittens.', 157.0, 603.0),
            ],
        ]);

        self::assertSame('table: 1 | Erstens. / 2 | Zweitens. / 3 | Drittens.', $this->describe($result)[2]);
    }

    public function testFootnotesBelowATableOfValuesWithoutMarginNumbersAreLeftAlone(): void
    {
        $this->assertLeftAlone([
            $this->margin(['1'], 0),
            $this->table([['Vergaben', '2’235', '3183', '-3'], ['Lernende', '51', '44', '45']], 0),
            $this->entry('1', 'Eine Prognose ist nicht möglich.', 157.0, 748.0),
        ]);
    }

    public function testAListDirectlyBelowATableThatNamesItsNumbersBehindTheLastValuesIsRead(): void
    {
        $result = $this->detect([
            $this->margin(['1'], 0),
            $this->table([['Stellen', '29.8', '31.6', '31.6 1'], ['Total', '33.2', '35.0', '35.0']], 0),
            $this->entry('1', 'Der Anstieg.', 157.0, 748.0),
        ]);

        self::assertSame('table: 1 | Der Anstieg.', $this->describe($result)[2]);
    }

    public function testAListDirectlyBelowTheRestOfATableWhoseFirstRowIsALineThatNamesItsNumberIsRead(): void
    {
        $result = $this->detect([
            $this->margin(['1'], 0),
            LayoutBuilder::lineWithRuns([['Unbefristete Stellen', 86.0, 186.0], ['31.6', 700.0, 730.0], ['31.6 1', 762.0, 800.0]], 665.0),
            $this->table([['Total', '33.2', '35.0', '35.0']], 0),
            $this->entry('1', 'Der Anstieg.', 157.0, 768.0),
        ]);

        self::assertSame('table: 1 | Der Anstieg.', $this->describe($result)[3]);
    }

    public function testALineBetweenATableWithoutMarginNumbersAndAListKeepsTheList(): void
    {
        $result = $this->detect([
            $this->margin(['1'], 0),
            $this->table([['Vergaben', '2’235', '3183', '-']], 0),
            LayoutBuilder::lineWithRuns([['Vollzeitstellen', 77.0, 204.0], ['72.4', 503.0, 522.0], ['73.1', 574.0, 593.0]], 896.0),
            $this->entry('1', 'Für den Betrieb.', 157.0, 937.0),
        ]);

        self::assertSame('table: 1 | Für den Betrieb.', $this->describe($result)[3]);
    }

    public function testAListAlreadyReadAsATableIsPassedOver(): void
    {
        $list = TextBlock::table([new TableRow([new TableCell('1'), new TableCell('+2.7', CellAlignment::Right), new TableCell('Erstens.')])]);

        $result = $this->detect([
            $this->margin(['2'], 0),
            FlowItem::ofBlock($list, 0, LayoutBuilder::PAGE_HEIGHT),
            $this->entry('2', 'Zweitens.', 157.0, 748.0),
        ]);

        self::assertSame('table: 1 | +2.7 | Erstens. / 2 |  | Zweitens.', $this->describe($result)[1]);
    }

    public function testAListOnTopOfAPageIsNoFootnoteOfTheTableThatEndsThePageBefore(): void
    {
        $result = $this->detectOnPages([
            [$this->margin(['1'], 0), $this->table([['Vergaben', '2’235', '3183', '-']], 0)],
            [$this->entry('1', 'Die Erklärung.', 157.0, 193.0)],
        ]);

        self::assertSame('table: 1 | Die Erklärung.', $this->describe($result)[2]);
    }

    public function testFootnotesThatALabelOfTheTableAboveNamesAreLeftAlone(): void
    {
        $this->assertLeftAlone([
            $this->margin(['1'], 0),
            $this->table([['Laufbahnberatungen1', '330', '364', '1']], 0),
            $this->entry('1', 'Die Zählweise wurde geändert.', 157.0, 748.0),
        ]);
    }

    public function testALabelThatNamesAnotherNumberKeepsTheList(): void
    {
        $result = $this->detect([
            $this->margin(['1'], 0),
            $this->table([['Laufbahnberatungen2', '330', '364', '1']], 0),
            $this->entry('1', 'Die Erklärung.', 157.0, 748.0),
        ]);

        self::assertSame('table: 1 | Die Erklärung.', $this->describe($result)[2]);
    }

    public function testAMarginCellThatWrappedContinuesTheCellAbove(): void
    {
        $rows = [['Angebote', '150', '150', '1,1'], ['Weiterbildung', '', '', '0'], ['Davon', '18', '27', '1,9'], ['für Führungskräfte', '', '', ',11']];

        self::assertSame([1, 10, 1, 9, 11], MarginNumbers::of($this->tableBlock($rows), new AmountText()));
    }

    public function testAMarginCellThatWrappedContinuesTheCellAboveInATableWithACodeColumn(): void
    {
        // bl-afp page 172: the code stands in front of the label, so the label of the wrapped row is in the second cell.
        $rows = [
            ['A1', 'Angebote', '150', '150', '1,1'],
            ['', 'Weiterbildung', '', '', '0'],
            ['A2', 'Davon', '18', '27', '1,9'],
            ['', 'für Führungskräfte', '', '', ',11'],
        ];

        self::assertSame([1, 10, 1, 9, 11], MarginNumbers::of($this->tableBlock($rows), new AmountText()));
    }

    public function testARowOfAYearAndAValueIsNoWrappedMarginCellInATableOfYears(): void
    {
        $rows = [['2025', '150', '150', '1,1'], ['2026', '20', '', '0'], ['2027', '18', '27', '1,9']];

        self::assertSame([], MarginNumbers::of($this->tableBlock($rows), new AmountText()));
    }

    public function testOnlyARowWithoutValuesHoldsTheRestOfAMarginCell(): void
    {
        self::assertSame([], $this->marginNumbersOfColumn(['1,9', ',11']));
        self::assertSame([], $this->marginNumbersOfColumn(['1', '0']));
    }

    public function testFurtherAmountsThatTheTableReadingTookBelowTheListBelongToIt(): void
    {
        $result = $this->detect([
            $this->margin(['1'], 0),
            $this->entry('1', '-2.5 Erstens.', 106.0, 567.0),
            $this->listTable([['', '-0.9', 'Zweitens.']]),
            $this->listTable([['-0.4', 'Drittens.']]),
            $this->text('Investitionsrechnung', 91.0, 700.0),
        ]);

        self::assertSame(
            ['table', 'table: 1 | -2.5 | Erstens. /  | -0.9 | Zweitens. /  | -0.4 | Drittens.', 'Investitionsrechnung'],
            $this->describe($result),
        );
    }

    public function testEntriesBelowAListThatTheTableReadingTookBelongToIt(): void
    {
        $result = $this->detect([
            $this->margin(['1', '2'], 0),
            $this->listTable([['1', '-2.5', 'Erstens.']]),
            $this->entry('2', '+1.0 Zweitens.', 106.0, 748.0),
            $this->listTable([['3', '-1.0', 'Drittens.']]),
        ]);

        self::assertSame(['table', 'table: 1 | -2.5 | Erstens. / 2 | +1.0 | Zweitens. / 3 | -1.0 | Drittens.'], $this->describe($result));
    }

    public function testAFurtherAmountBelowAListThatTheTableReadingTookBelongsToIt(): void
    {
        $result = $this->detect([$this->margin(['1'], 0), $this->listTable([['1', '-2.5', 'Erstens.']]), $this->furtherAmount('-0.9', 'Zweitens.', 748.0)]);

        self::assertSame(['table', 'table: 1 | -2.5 | Erstens. /  | -0.9 | Zweitens.'], $this->describe($result));
    }

    public function testAListBelowATableOfTheListShapeStillNeedsItsMarginNumbers(): void
    {
        $this->assertLeftAlone([
            $this->margin(['1'], 0),
            $this->listTable([['1', '-2.5', 'Erstens.']]),
            $this->entry('2', '+1.0 Zweitens.', 106.0, 748.0),
        ]);
    }

    public function testATableThatStartsTheNumbersAnewIsAListOfItsOwn(): void
    {
        $result = $this->detect([
            $this->margin(['1'], 0),
            $this->entry('1', '-2.5 Erstens.', 106.0, 567.0),
            $this->listTable([['1', '-1.0', 'Ein anderes.']]),
        ]);

        self::assertSame(['table', 'table: 1 | -2.5 | Erstens.', 'table: 1 | -1.0 | Ein anderes.'], $this->describe($result));
    }

    public function testTheNextNumberOnTheNextPageGoesOnWithTheListWithoutMarginNumbers(): void
    {
        $result = $this->detectOnPages([
            [$this->margin(['1'], 0), $this->entry('1', 'Erstens.', 157.0, 1100.0)],
            [$this->entry('2', 'Zweitens.', 157.0, 175.0)],
            [$this->entry('3', 'Drittens.', 157.0, 175.0)],
        ]);

        self::assertSame(['table', 'table: 1 | Erstens.', 'table: 2 | Zweitens.', 'table: 3 | Drittens.'], $this->describe($result));
    }

    public function testTheNextNumberGoesOnWithAListThatTheTableReadingTook(): void
    {
        $result = $this->detectOnPages([
            [$this->listTable([['4', '-1.0', 'Erstens.'], ['', '-0.5', 'Weiter.']])],
            [$this->entry('5', '-0.6 Zweitens.', 106.0, 175.0)],
        ]);

        self::assertSame('table: 5 | -0.6 | Zweitens.', $this->describe($result)[1]);
    }

    public function testAnotherNumberOnTheNextPageNeedsItsMarginNumbers(): void
    {
        $draft = $this->draftOfPages([
            [$this->listTable([['4', '-1.0', 'Erstens.']])],
            [$this->entry('6', '-0.6 Zweitens.', 106.0, 175.0)],
        ]);

        self::assertSame($draft, $this->detector()->apply($draft));
    }

    public function testTheLinesOfAListAreKeptForMeasuringThePage(): void
    {
        $draft = $this->draftOfPages([[$this->margin(['1'], 0), $this->entry('1', 'Erste Zeile.', 157.0, 567.0), $this->text('zweite Zeile.', 157.0, 585.0)]]);

        $result = $this->detector()->apply($draft);

        self::assertSame(
            ['1 Erste Zeile.', 'zweite Zeile.'],
            array_map(static fn(FlowItem $item): string => $item->line->text ?? '', $result->linesOfExplainingLists),
        );
    }

    public function testAPrintedTableOfContentsHoldsNoMarginNumbers(): void
    {
        $this->assertLeftAlone([
            $this->table([['Editorial', '1'], ['Interview', '2']], 0),
            $this->entry('2', 'Interview Basler Verkehrs-Betriebe', 157.0, 1150.0),
        ]);
    }

    public function testALineFurtherBelowIsNoContinuation(): void
    {
        $result = $this->detect([
            $this->margin(['1'], 0),
            $this->entry('1', 'Erste Zeile.', 157.0, 567.0),
            $this->text('zweite Zeile.', 157.0, 585.0),
            $this->text('Ein Absatz weit darunter.', 157.0, 660.0),
        ]);

        self::assertSame('Ein Absatz weit darunter.', $this->describe($result)[2]);
    }

    public function testAListOnTheNextPageExplainsTheTableOfThePageBefore(): void
    {
        $result = $this->detectOnPages([
            [$this->margin(['1'], 0)],
            [$this->entry('1', 'Die Erklärung.', 157.0, 193.0)],
        ]);

        self::assertSame(['table', 'table: 1 | Die Erklärung.'], $this->describe($result));
        self::assertSame(1, $result->items[1]->pageIndex);
    }

    public function testFootnotesBelowATableWithoutMarginNumbersAreLeftAlone(): void
    {
        $this->assertLeftAlone([
            $this->table([['Indikator', '7’700']], 0),
            $this->text('1 Kennzahlen werden seit 2024 neu erhoben.', 85.0, 748.0),
        ]);
    }

    public function testARunWithANumberThatIsNoMarginNumberIsLeftAlone(): void
    {
        $this->assertLeftAlone([
            $this->margin(['1'], 0),
            $this->entry('1', 'Erstens.', 157.0, 567.0),
            $this->entry('2', 'Zweitens.', 157.0, 585.0),
        ]);
    }

    public function testATableTwoPagesBeforeIsNotExplained(): void
    {
        $draft = $this->draftOfPages([
            [$this->margin(['1'], 0)],
            [$this->text('Ein Satz.', 85.0, 193.0)],
            [$this->entry('1', 'Die Erklärung.', 157.0, 193.0)],
        ]);

        self::assertSame($draft, $this->detector()->apply($draft));
    }

    public function testANumberedListWithoutATableBeforeItIsLeftAlone(): void
    {
        $this->assertLeftAlone([
            $this->entry('1', 'Erstens.', 157.0, 567.0),
            $this->entry('2', 'Zweitens.', 157.0, 585.0),
        ]);
    }

    public function testMarginNumbersMayBeFollowedByATabLetter(): void
    {
        self::assertSame([1, 2], $this->marginNumbersOfColumn(['1', '', '2 PD']));
    }

    public function testACellNamingSeveralNotesCountsEachOfThem(): void
    {
        self::assertSame([1, 2, 3, 4], $this->marginNumbersOfColumn(['1,2', '3, 4']));
    }

    public function testHeaderRowsHoldNoMarginNumbers(): void
    {
        $table = TextBlock::table([
            new TableRow([new TableCell('in Franken'), new TableCell('2026'), new TableCell('2027'), new TableCell('B27/R25')], true),
            new TableRow([new TableCell('Aufwand'), new TableCell('-1.0'), new TableCell('-2.0'), new TableCell('3')]),
        ]);

        self::assertSame([3], MarginNumbers::of($table, new AmountText()));
    }

    public function testAColumnOfAmountsHoldsNoMarginNumbers(): void
    {
        self::assertSame([], $this->marginNumbersOfColumn(['3.0%']));
        self::assertSame([], $this->marginNumbersOfColumn(['1', '23 456']));
        self::assertSame([], $this->marginNumbersOfColumn(['0', '1']));
    }

    public function testATableWithoutTwoAmountsInARowHoldsNoMarginNumbers(): void
    {
        self::assertSame([], MarginNumbers::of($this->tableBlock([['Editorial', '1'], ['Interview', '2']]), new AmountText()));
    }

    /**
     * @param non-empty-list<string> $lastCells
     *
     * @return list<int> the margin numbers of a table of values with these cells in its last column
     */
    private function marginNumbersOfColumn(array $lastCells): array
    {
        $rows = array_map(
            static fn(string $cell): TableRow => new TableRow([new TableCell('Aufwand'), new TableCell('-1.0'), new TableCell('-2.0'), new TableCell($cell)]),
            $lastCells,
        );

        return MarginNumbers::of(TextBlock::table($rows), new AmountText());
    }

    /**
     * @param list<string> $numbers
     */
    private function margin(array $numbers, int $pageIndex): FlowItem
    {
        $rows = array_map(
            static fn(string $number): TableRow => new TableRow([
                new TableCell('Aufwand'),
                new TableCell('-1.0', CellAlignment::Right),
                new TableCell('-2.0', CellAlignment::Right),
                new TableCell($number, CellAlignment::Right),
            ]),
            $numbers,
        );
        \assert($rows !== []);

        return FlowItem::ofBlock(TextBlock::table($rows), $pageIndex, LayoutBuilder::PAGE_HEIGHT);
    }

    /**
     * @param non-empty-list<non-empty-list<string>> $cells
     */
    private function tableBlock(array $cells): TextBlock
    {
        return TextBlock::table(array_map(
            static fn(array $row): TableRow => new TableRow(array_map(static fn(string $cell): TableCell => new TableCell($cell), $row)),
            $cells,
        ));
    }

    /**
     * @param non-empty-list<non-empty-list<string>> $cells
     */
    private function table(array $cells, int $pageIndex): FlowItem
    {
        return FlowItem::ofBlock($this->tableBlock($cells), $pageIndex, LayoutBuilder::PAGE_HEIGHT);
    }

    /**
     * A table as TableDetector reads a list, on the first page.
     *
     * @param non-empty-list<non-empty-list<string>> $cells
     */
    private function listTable(array $cells): FlowItem
    {
        return $this->table($cells, 0);
    }

    private function entry(string $number, string $rest, float $restLeft, float $top): LayoutLine
    {
        return LayoutBuilder::lineWithRuns([[$number, 85.0, 93.0], [$rest, $restLeft, 816.0]], $top);
    }

    private function furtherAmount(string $amount, string $text, float $top): LayoutLine
    {
        return LayoutBuilder::lineWithRuns([[$amount, 106.0, 130.0], [$text, 157.0, 816.0]], $top);
    }

    private function text(string $text, float $left, float $top): LayoutLine
    {
        return LayoutBuilder::lineWithRuns([[$text, $left, 816.0]], $top);
    }

    /**
     * @param list<FlowItem|LayoutLine> $elements tables and lines of the first page
     */
    private function assertLeftAlone(array $elements): void
    {
        $draft = $this->draftOfPages([$elements]);

        self::assertSame($draft, $this->detector()->apply($draft));
    }

    /**
     * @param list<FlowItem|LayoutLine> $elements
     */
    private function detect(array $elements): StructureDraft
    {
        return $this->detectOnPages([$elements]);
    }

    /**
     * @param list<list<FlowItem|LayoutLine>> $pages
     */
    private function detectOnPages(array $pages): StructureDraft
    {
        return $this->detector()->apply($this->draftOfPages($pages));
    }

    /**
     * @param list<list<FlowItem|LayoutLine>> $pages
     */
    private function draftOfPages(array $pages): StructureDraft
    {
        $items = [];

        foreach ($pages as $pageIndex => $elements) {
            foreach ($elements as $element) {
                $items[] = $element instanceof FlowItem ? $element : FlowItem::ofLine($element, $pageIndex, LayoutBuilder::PAGE_HEIGHT);
            }
        }

        return new StructureDraft($items, [], null, count($pages));
    }

    private function detector(): ExplainingListDetector
    {
        return new ExplainingListDetector(new ExplainingListFinder(new AmountText()));
    }

    /**
     * @return list<string> the text of each line, "table" for a table with margin numbers, the rows of the other tables
     */
    private function describe(StructureDraft $draft): array
    {
        $describeRow = static fn(TableRow $row): string => implode(' | ', array_map(static fn(TableCell $cell): string => $cell->text, $row->cells));

        return array_map(
            static function (FlowItem $item) use ($describeRow): string {
                if ($item->line !== null) {
                    return $item->line->text;
                }

                $rows = $item->block->rows ?? [];

                return ($rows[0]->cells[0]->text ?? '') === 'Aufwand' ? 'table' : 'table: ' . implode(' / ', array_map($describeRow, $rows));
            },
            $draft->items,
        );
    }
}
