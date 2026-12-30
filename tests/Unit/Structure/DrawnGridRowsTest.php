<?php

declare(strict_types=1);

namespace PdfReader\Tests\Unit\Structure;

use PdfReader\Document\TableCell;
use PdfReader\Document\TableRow;
use PdfReader\Layout\DrawnGrid;
use PdfReader\Layout\DrawnGridCell;
use PdfReader\Layout\LayoutLine;
use PdfReader\Layout\LayoutRun;
use PdfReader\Structure\DrawnGridRows;
use PdfReader\Structure\DrawnGridText;
use PdfReader\Structure\NumbersInTheirCells;
use PdfReader\Tests\Support\DrawnPageFixture;
use PdfReader\Tests\Support\LayoutBuilder;
use PdfReader\Tests\Support\MadeUpGrid;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The rows of real pages (tests/fixtures/SOURCES.md), compared with the pages by eye.
 */
final class DrawnGridRowsTest extends TestCase
{
    public function testAFullGridGivesItsRowsAndCells(): void
    {
        $rows = $this->rowsOf('ag-zofingen-er', 15);

        self::assertCount(28, $rows);
        self::assertSame([6], array_values(array_unique(array_map(static fn(TableRow $row): int => count($row->cells), $rows))));
        self::assertSame(['Name', 'Vorname', 'Partei', 'Ja', 'Nein', 'Enthaltung'], $this->textsOf($rows[0]));
        self::assertSame(['Koechlin', 'Ronni', 'Zofige macht\'s', 'X', '', ''], $this->textsOf($rows[9]));
        self::assertSame(['Szedlák', 'Stéphanie', 'Die Mitte', '', 'X', ''], $this->textsOf($rows[27]));
    }

    public function testATextOverALineDownIsCutThere(): void
    {
        $line = array_find($this->linesOf('ag-zofingen-er', 15), static fn(LayoutLine $line): bool => str_contains($line->text, 'Hans Rudolf'));

        self::assertContains('Hans Rudolf SP', array_map(static fn(LayoutRun $run): string => $run->text, $line->runs ?? []));
        self::assertSame(['Sommer', 'Hans Rudolf', 'SP', '', 'X', ''], $this->textsOf($this->rowsOf('ag-zofingen-er', 15)[26]));
    }

    public function testALabelBesideThreeRowsIsOneCell(): void
    {
        $rows = $this->rowsOf('jorf-20230930-p000', 121);

        self::assertSame([10, 4], [count($rows), count($rows[0]->cells)]);
        self::assertSame(['20 ≤ DN ≤ 65', 'H1', '11 700', '12 900'], $this->textsOf($rows[1]));
        self::assertSame([3, 1], $this->spansOf($rows[1]->cells[0]));
        self::assertSame(['', 'H2', '10 500', '11 600'], $this->textsOf($rows[2]));
        self::assertSame(['', 'H3', '8 800', '9 700'], $this->textsOf($rows[3]));
        self::assertSame([[1, 1], [1, 1]], [$this->spansOf($rows[2]->cells[0]), $this->spansOf($rows[3]->cells[0])]);
        self::assertSame(['65 < DN ≤ 100', 'H1', '25 100', '27 800'], $this->textsOf($rows[4]));
    }

    public function testAHeaderCellOverAGroupOfColumnsAndTwoRowsOfHeaders(): void
    {
        $rows = $this->rowsOf('bt-drs-19-25160', 8);

        self::assertSame([6, 7], [count($rows), count($rows[0]->cells)]);
        self::assertSame(['Gebietskörperschaft', 'volle Jahreswirkung 1)', 'Kassenjahr', '', '', '', ''], $this->textsOf($rows[0]));
        self::assertSame(['', '', '2021', '2022', '2023', '2024', '2025'], $this->textsOf($rows[1]));
        self::assertSame([[2, 1], [2, 1], [1, 5]], array_map($this->spansOf(...), array_slice($rows[0]->cells, 0, 3)));
        self::assertSame([true, true, false, false, false, false], array_map(static fn(TableRow $row): bool => $row->header, $rows));
        self::assertSame(['Insgesamt', '- 1.850', '- 930', '- 1.785', '- 1.100', '- 775', '- 800'], $this->textsOf($rows[2]));
    }

    public function testASpanOfAHeaderCellEndsWithTheHeaderRow(): void
    {
        $page = DrawnPageFixture::draft('bt-drs-19-25160', 8);

        // The years in plain type: the second row is no header row any more.
        $lines = array_map(self::withYearsInPlainType(...), $this->linesOf('bt-drs-19-25160', 8));
        $rows = DrawnGridRows::of($page->drawnGrids[0], $lines) ?? [];

        self::assertSame([true, false], [$rows[0]->header, $rows[1]->header]);
        self::assertSame([[1, 1], [1, 1], [1, 5]], array_map($this->spansOf(...), array_slice($rows[0]->cells, 0, 3)));
    }

    public function testRowsAndColumnsThatOnlyBarsDrawAreLeftOut(): void
    {
        $plan = DrawnPageFixture::grid('bl-afp-2027-2030', 211, 2);
        $rows = $this->rowsOf('bl-afp-2027-2030', 211, 2);

        self::assertSame([7, 26], [count($plan->rowEdges) - 1, count($plan->columnEdges) - 1]);
        self::assertSame([3, 11], [count($rows), count($rows[0]->cells)]);
        self::assertSame(['Bezeichnung', 'Typ', "2026\nQ1 Q2 Q3 Q4", "2027\nQ1 Q2 Q3 Q4"], array_slice($this->textsOf($rows[0]), 0, 4));
        self::assertSame('Totalrevision', $rows[1]->cells[1]->text);
        self::assertSame('Teilrevision', $rows[2]->cells[1]->text);

        foreach ($rows as $row) {
            self::assertSame([[1, 1]], array_values(array_unique(array_map($this->spansOf(...), $row->cells), SORT_REGULAR)), 'the cells over the rows and columns of the bars have no span left');
        }
    }

    public function testTheLinesOfAnUnruledBodyAreRowsAndTheHeaderStaysWhole(): void
    {
        $rows = $this->rowsOf('thinkpython', 225);

        self::assertSame([8, 2], [count($rows), count($rows[0]->cells)]);
        self::assertSame(['Order of growth', 'Name'], $this->textsOf($rows[0]));
        self::assertSame(['O(1)', 'constant'], $this->textsOf($rows[1]));
        self::assertSame(['O(cn)', 'exponential (for any c)'], $this->textsOf($rows[7]));
    }

    /**
     * "output map size" in the header is the longest line of its column: only it shows the room beside "# layers".
     */
    public function testTheHeaderShowsTheRoomBesideTheLinesBelowIt(): void
    {
        $rows = $this->rowsOf('arxiv-resnet', 7, 1);

        self::assertSame([3, 4], [count($rows), count($rows[0]->cells)]);
        self::assertSame(['# filters', '16', '32', '64'], $this->textsOf($rows[2]));
    }

    public function testALineBetweenGroupsOfRowsPartsNoRowOfTheGroups(): void
    {
        $rows = $this->rowsOf('arxiv-resnet', 12, 1);

        self::assertSame([7, 6], [count($rows), count($rows[0]->cells)]);
        self::assertSame(['LOC method', 'LOC network', 'testing', 'LOC error on GT CLS', 'classification network', 'top-5 LOC error on predicted CLS'], $this->textsOf($rows[0]));
        self::assertSame(['RPN', 'ResNet-101', 'dense', '11.7', '', ''], $this->textsOf($rows[3]));
        self::assertSame(['RPN', 'ResNet-101', 'dense', '', 'ResNet-101', '14.4'], $this->textsOf($rows[4]));
        self::assertSame(['RPN+RCNN', 'ensemble', 'dense', '', 'ensemble', '8.9'], $this->textsOf($rows[6]));
    }

    /**
     * The balance sheet draws a line above and below its totals only, and writes an amount and its share in one cell.
     */
    public function testEachLineOfABalanceSheetIsARow(): void
    {
        $rows = $this->rowsOf('gr-410694', 75, 1);

        self::assertSame(11, count($rows));
        self::assertSame(["11'992'568", '50.6', "14'291'518", '52.2'], array_slice($this->textsOf($rows[1]), -4));
        self::assertStringStartsWith('Übrige kurzfristige Forderungen', $this->textsOf($rows[3])[0]);
        self::assertSame(["16'609", '0.1', "10'873", '0.0'], array_slice($this->textsOf($rows[3]), -4));
        self::assertSame(["11'735", '0.0', "246'956", '0.9'], array_slice($this->textsOf($rows[8]), -4));
    }

    /**
     * pdftohtml wrote "35'883 19'150" as one piece with blanks behind it, so the place of the second amount is too far right.
     */
    public function testAnAmountStandsInItsOwnColumn(): void
    {
        $grid = DrawnPageFixture::grid('gr-405350', 9);
        $rows = DrawnGridRows::of($grid, NumbersInTheirCells::place($grid, $this->linesOf('gr-405350', 9))) ?? [];

        self::assertSame(['Beitrag Kirchen', "35'883", "19'150", '17’020', "12'500", "12'500"], $this->textsOf($rows[6]));
        self::assertSame(['Eigene Erträge', "26'369", "19'910", '13’009', "10'000", "10'000"], $this->textsOf($rows[11]));
    }

    public function testALineOfDashesInACellIsNoListItem(): void
    {
        // 390615, page 8, in the column "Bisheriger Betriebsbeitrag".
        $lines = [LayoutBuilder::lineWithRuns([['Camerata Variabile', 110.0, 190.0], ['- - -', 210.0, 240.0]], 105.0), LayoutBuilder::lineWithRuns([['Total', 110.0, 150.0], ['100', 210.0, 240.0]], 135.0)];
        $rows = DrawnGridRows::of(MadeUpGrid::of([100.0, 200.0, 300.0], [100.0, 130.0, 160.0]), $lines) ?? [];

        self::assertSame(['Camerata Variabile', '- - -'], $this->textsOf($rows[0]));
    }

    public function testWrappedCellsWithAsManyLinesStayWholeInARuledTable(): void
    {
        $rows = $this->rowsOf('bt-drs-19-25160', 131);

        self::assertSame([13, 2], [count($rows), count($rows[0]->cells)]);
        self::assertSame(['(4) Die Artikel 10 und 15 treten am 1. April 2021 in Kraft.', '(5) Die Artikel 13 und 19 treten am 1. April 2021 in Kraft.'], $this->textsOf($rows[7]));
    }

    public function testCellsDrawnApartKeepTheirRowsAndTheirWrappedText(): void
    {
        $rows = $this->rowsOf('gr-26.1326.01', 28);

        self::assertSame([11, 8], [count($rows), count($rows[0]->cells)]);
        self::assertSame(['ID', 'Handlungsfeld', 'Ziel', 'Indikator', 'Ausgangswert 2022', 'Zielwert 2030', 'Soll-Wert 2025', 'Ist-Wert 2025'], $this->textsOf($rows[0]));
        // Three of its cells hold two lines at the same heights.
        self::assertSame(['VG4', 'Gebäude und Anlagen', 'Der Wärme- und Stromverbrauch der Verwaltung sinkt weiter.', 'Energiekennzahl Elektrizität (durchschnittl. kWh/m2*a)', '47', '< 47', 'n.v.', 'n.v.'], $this->textsOf($rows[10]));
    }

    public function testTheTextBesideFramedCellsInAFrameIsInTheTable(): void
    {
        // The frames of the row "Darlehen" begin below its first line, so its amounts stand in the area around the cells.
        $rows = $this->rowsOf('gr-26.1574.01', 26);

        self::assertSame([9, 7], [count($rows), count($rows[0]->cells)]);
        self::assertSame(['Reserve für operative und strategische Flexibilität', '90', '', '', '', '', '90'], $this->textsOf($rows[3]));
        self::assertSame(['Darlehen', '-3', '-42', '', '', '', '-45'], $this->textsOf($rows[7]));
    }

    public function testLinesOfACellBesideEachOtherAreOneLine(): void
    {
        // The page has "5 ≤ h < 7"; the layout has the "≤" of the row on a line of its own, a little lower.
        $rows = $this->rowsOf('jorf-20230930-p000', 116, 0);

        self::assertSame(['', '5 ≤ h < 7', '7 ≤ h < 10', '10 ≤ h < 15', '15 ≤ h < 20', 'h ≥ 20'], $this->textsOf($rows[1]));
    }

    /**
     * @return iterable<string, array{non-empty-list<array{string, float, float}>, array{string, float, float}, float, string}>
     *         the pieces of a line at 110 px, the piece after them with its top, and the text of the cell
     */
    public static function providePiecesBesideALine(): iterable
    {
        yield 'a pixel lower at the left: the start of the line' => [[['c', 200.0, 290.0]], ['a', 105.0, 180.0], 111.0, 'a c'];
        yield 'with a pixel of height in common at the left: the next line' => [[['c', 200.0, 290.0]], ['a', 105.0, 180.0], 124.0, 'c a'];
        yield 'with a pixel of height in common at the right: the next line, which ends the cut word' => [[['Haus-', 105.0, 180.0]], ['halt', 220.0, 290.0], 124.0, 'Haushalt'];
        yield 'with a pixel of height in common in a gap: of the line' => [[['a', 105.0, 180.0], ['c', 220.0, 290.0]], ['b', 190.0, 210.0], 124.0, 'a b c'];
        yield 'below a gap: the next line' => [[['a', 105.0, 180.0], ['c', 220.0, 290.0]], ['b', 190.0, 210.0], 126.0, 'a c b'];
        yield 'with a pixel of height in common under the text: the next line' => [[['a', 105.0, 180.0], ['c', 220.0, 290.0]], ['b', 120.0, 150.0], 124.0, 'a c b'];
    }

    /**
     * @param non-empty-list<array{string, float, float}> $line
     * @param array{string, float, float}                 $piece
     */
    #[DataProvider('providePiecesBesideALine')]
    public function testAPieceIsOfTheLineThatItStandsBesideOrInAGapOf(array $line, array $piece, float $top, string $expected): void
    {
        $lines = [LayoutBuilder::lineWithRuns($line, 110.0), LayoutBuilder::lineWithRuns([$piece], $top)];

        self::assertSame($expected, DrawnGridRows::of(MadeUpGrid::of([100.0, 300.0], [100.0, 150.0]), $lines)[0]->cells[0]->text ?? null);
    }

    public function testWrappedCellsStayWholeWhereTheGridDrawsNoOtherRow(): void
    {
        $rows = $this->rowsOf('de-kindergeld-form', 1, $this->numberOfTheGridWith('de-kindergeld-form', 1, 'Familien-'));

        self::assertContains('Familienstand', $this->textsOf($rows[1]));
        self::assertContains('In Schul- oder Berufsausbildung von ... bis ...', $this->textsOf($rows[1]));
    }

    /**
     * The end of a paragraph leaves room in one of the two cells; the other breaks stand inside wrapped text.
     */
    public function testParagraphsOfAsManyLinesInBothCellsOfTheOnlyRowStayWhole(): void
    {
        $rows = $this->rowsOf('gr-24.1391.01', 12);

        self::assertSame([2, 2], [count($rows), count($rows[0]->cells)]);
    }

    /**
     * The reference counts four rows: a paragraph under another one in both cells of a drawn row is no row where the grid
     * draws its rows.
     */
    public function testParagraphsStayInTheirCellWhereTheGridDrawsItsRows(): void
    {
        $rows = $this->rowsOf('gr-23.5237.03-synopse', 38);

        self::assertSame([4, 3], [count($rows), count($rows[0]->cells)]);
    }

    public function testGapsInAllCellsPartTheOnlyRowUnderTheHeader(): void
    {
        $rows = $this->rowsOf('gr-23.5237.03', 13, 1);

        self::assertSame([4, 2], [count($rows), count($rows[0]->cells)]);
        self::assertStringStartsWith('a) an Personalaufwendungen', $rows[2]->cells[0]->text);
    }

    public function testTwoLinesInEveryCellAreNoRowsWhereEachIsASingleWord(): void
    {
        $rows = $this->rowsOf('gr-26.0645.01', 6, 2);

        self::assertCount(3, $rows);
        self::assertStringEndsWith('(bisher)', $rows[2]->cells[0]->text);
    }

    /**
     * The hour under the hour in the grey rows; the cells for the times from Bern stand over two drawn rows and say nothing
     * about the others.
     */
    public function testACellOverSeveralDrawnRowsIsNotCutAndHidesNoRowBesideIt(): void
    {
        $rows = $this->rowsOf('ch-sbb-timetable', 11, 0);

        self::assertCount(21, $rows);
        self::assertSame(['Zürich HB ab', '09 30', '09 30'], array_slice($this->textsOf($rows[3]), 0, 3));
        self::assertSame(['Olten an', '10 00', '10 00'], array_slice($this->textsOf($rows[4]), 0, 3));
    }

    public function testTwoValuesInACellAreTwoColumnsUnderTheirLabel(): void
    {
        $upper = $this->rowsOf('bs-budget-2027', 313, 0);
        $lower = $this->rowsOf('bs-budget-2027', 313, 1);

        self::assertSame([[7, 8], [13, 8]], [[count($upper), count($upper[0]->cells)], [count($lower), count($lower[0]->cells)]]);
        self::assertSame(['', 'Rechnung', 'Budget', 'Budget', 'B27/B26', '', 'B27/R25', ''], $this->textsOf($upper[2]));
        self::assertSame([[1, 2], [1, 2]], [$this->spansOf($upper[2]->cells[4]), $this->spansOf($upper[2]->cells[6])]);
        self::assertSame(['330 Sachanlagen Grossinvestitionen', '-215.2', '-211.5', '-215.3', '-3.8', '-1.8%', '-0.1', '0.0%'], $this->textsOf($upper[3]));
        self::assertSame(['33 Abschreibungen Verwaltungsvermögen', '-239.9', '-237.9', '-239.3', '-1.5', '-0.6%', '0.6', '0.2%'], $this->textsOf($upper[6]));
    }

    /**
     * The cells above the last two rows reach over both drawn columns; the label without a number stays over all of them.
     */
    public function testALabelAndItsNumberArePartedInACellOverSeveralColumnsToo(): void
    {
        $rows = $this->rowsOf('ag-zofingen-er', 7, 1);

        self::assertSame([10, 3], [count($rows), count($rows[0]->cells)]);
        self::assertSame(['Zahl der Mitglieder des Einwohnerrats:', '40', ''], $this->textsOf($rows[0]));
        self::assertSame(['Stimmen haben erhalten:', '', ''], $this->textsOf($rows[7]));
        self::assertSame([1, 3], $this->spansOf($rows[7]->cells[0]));
        self::assertSame(['Flavio Wyss (FDP/ZM), neu:', '39', 'Gewählt'], $this->textsOf($rows[8]));
    }

    public function testACellOfFourYearsIsPartedAtTheLinesOfTheHeader(): void
    {
        $rows = $this->rowsOf('gr-26.1574.01', 10);

        self::assertSame([22, 8], [count($rows), count($rows[0]->cells)]);
        self::assertSame(['Strom', '264.9', '69.9', '59.2', '68.1', '59.0', '256.2', '-8.7'], $this->textsOf($rows[1]));
        self::assertSame([[1, 1]], array_values(array_unique(array_map($this->spansOf(...), $rows[1]->cells), SORT_REGULAR)));
    }

    public function testTheLabelAndTheTimesOfATimetableStandInTheirColumns(): void
    {
        $rows = $this->rowsOf('ch-sbb-timetable', 11, 0);

        self::assertSame(['Zürich HB ab', '09 30', '09 30'], array_slice($this->textsOf($rows[3]), 0, 3));
        self::assertSame(['5’Basel SBB', '10 32', '10 45', '10 58', '10 56', '11 01', '11 13', '11 27', '11 32', '11 32', '11 45', '11 58'], $this->textsOf($rows[20]));
    }

    /**
     * A time in a cell over several columns stands in none of the label column, and the rows are found before the cells are
     * cut: "Bern an" shows its room beside the longer labels in cells over the same columns.
     */
    public function testTheTimesOfOtherColumnsPartNoLabelAndTheRowsComeFirst(): void
    {
        $rows = $this->rowsOf('ch-sbb-timetable', 1, 0);

        self::assertSame([21, 12], [count($rows), count($rows[0]->cells)]);
        self::assertSame(['Sissach ab', '', '', '', '', '', '', '06 01', '', '', '', ''], $this->textsOf($rows[8]));
        self::assertSame([1, 1], $this->spansOf($rows[8]->cells[0]));
        self::assertSame(['Bern an', '', '', '06 21', '06 21', '06 26', '', '', '06 56', '', '07 21', '07 24'], $this->textsOf($rows[14]));
    }

    /**
     * "Geburtsdatum und Geschlecht" reaches over the lines between "Tag", "Monat" and "Jahr".
     */
    public function testACellWithATitleOverItsColumnsStaysWhole(): void
    {
        self::assertContains("Geburtsdatum und Geschlecht\nTag Monat Jahr", $this->textsOf($this->rowsOf('de-kindergeld-form', 1, 1)[0]));
    }

    public function testAGroupTitleWithoutNumbersHidesNoColumn(): void
    {
        $rows = $this->rowsOf('bs-budget-2027', 13);

        self::assertSame([25, 5], [count($rows), count($rows[0]->cells)]);
        self::assertSame(['Finanzaufwand', '-212.9', '-130.2', '-132.7', '-1.9%'], $this->textsOf($rows[6]));
        self::assertSame(['Investitionsrechnung', '', '', '', ''], $this->textsOf($rows[10]));
        self::assertSame(['Erfolgsrechnung', '', '', '', ''], $this->textsOf($rows[1]));
        self::assertSame([[1, 1], [1, 1]], [$this->spansOf($rows[1]->cells[0]), $this->spansOf($rows[10]->cells[0])]);
    }

    /**
     * "neu" without a date, no status at all, a total without a code; only the labels of the header stand over both columns.
     */
    public function testACellOfTheBodyThatFillsOneOfItsColumnsOrNoneIsPartedToo(): void
    {
        $rows = $this->rowsOf('bs-budget-2027', 338, 0);

        self::assertSame([11, 8], [count($rows), count($rows[0]->cells)]);
        self::assertSame(['in 1’000 Franken', '', 'Finanzrechtlicher Status', ''], array_slice($this->textsOf($rows[1]), 0, 4));
        self::assertSame([[1, 2], [2, 2]], [$this->spansOf($rows[1]->cells[0]), $this->spansOf($rows[1]->cells[2])]);
        self::assertSame(['420', 'Liegenschaften VV', '', '', '', '510’452', '222’855', '249’047'], $this->textsOf($rows[7]));
        self::assertSame(['807421020030', 'Gebäudeoptimierung Grenzacherstr. 62', 'neu', '', '1’300', '0', '650', '650'], $this->textsOf($rows[8]));
        self::assertSame(['', 'Hochbauten im Verwaltungsvermögen', '', '', '', '510’452', '223’505', '249’697'], $this->textsOf($rows[10]));

        foreach (array_slice($rows, 3) as $row) {
            self::assertSame([[1, 1]], array_values(array_unique(array_map($this->spansOf(...), $row->cells), SORT_REGULAR)));
        }
    }

    /**
     * The last row as if no line were drawn between its name and its empty status: a title over both drawn columns.
     */
    public function testACellDrawnOverAPartedColumnAndTheNextOneStaysWhole(): void
    {
        $drawn = DrawnPageFixture::grid('bs-budget-2027', 338, 0);
        $isOverBoth = static fn(DrawnGridCell $cell): bool => $cell->firstRow === 10 && $cell->firstColumn < 2;
        $cells = [...array_filter($drawn->cells, static fn(DrawnGridCell $cell): bool => !$isOverBoth($cell)), new DrawnGridCell(10, 0, 1, 2, true)];
        $grid = new DrawnGrid($drawn->pageIndex, $drawn->columnEdges, $drawn->rowEdges, $cells, false, false, $drawn->sheetWidth, $drawn->sheetHeight);
        $rows = DrawnGridRows::of($grid, $this->linesOf('bs-budget-2027', 338));

        self::assertNotNull($rows);
        self::assertSame('Hochbauten im Verwaltungsvermögen', $rows[10]->cells[0]->text);
        self::assertSame([1, 4], $this->spansOf($rows[10]->cells[0]));
    }

    public function testAFactorBesideABracketIsNoColumn(): void
    {
        $rows = $this->rowsOf('arxiv-resnet', 5, 0);

        self::assertSame([9, 7], [count($rows), count($rows[0]->cells)]);
    }

    /**
     * @return iterable<string, array{string, int, int}>
     */
    public static function provideGrids(): iterable
    {
        yield 'ag-zofingen-er p15' => ['ag-zofingen-er', 15, 0];
        yield 'bl-afp-2027-2030 p173, upper plan' => ['bl-afp-2027-2030', 173, 0];
        yield 'bl-afp-2027-2030 p173, lower plan' => ['bl-afp-2027-2030', 173, 1];
        yield 'bl-afp-2027-2030 p211, indicators' => ['bl-afp-2027-2030', 211, 0];
        yield 'bl-afp-2027-2030 p211, upper plan' => ['bl-afp-2027-2030', 211, 1];
        yield 'bl-afp-2027-2030 p211, lower plan' => ['bl-afp-2027-2030', 211, 2];
        yield 'bs-budget-2027 p313, upper table' => ['bs-budget-2027', 313, 0];
        yield 'bs-budget-2027 p313, lower table' => ['bs-budget-2027', 313, 1];
        yield 'thinkpython p95' => ['thinkpython', 95, 0];
        yield 'thinkpython p225' => ['thinkpython', 225, 0];
        yield 'gr-26.1574.01 p10' => ['gr-26.1574.01', 10, 0];
        yield 'bt-drs-19-25160 p8, upper table' => ['bt-drs-19-25160', 8, 0];
        yield 'bt-drs-19-25160 p8, lower table' => ['bt-drs-19-25160', 8, 1];
        yield 'jorf-20230930-p000 p117' => ['jorf-20230930-p000', 117, 2];
        yield 'jorf-20230930-p000 p121' => ['jorf-20230930-p000', 121, 0];
        yield 'jorf-20230930-p000 p201' => ['jorf-20230930-p000', 201, 0];
        yield 'arxiv-resnet p12, left table' => ['arxiv-resnet', 12, 1];
        yield 'bt-drs-19-25160 p131' => ['bt-drs-19-25160', 131, 0];
        yield 'gr-23.5237.03 p13, lower table' => ['gr-23.5237.03', 13, 1];
        yield 'ag-zofingen-er p7, upper table' => ['ag-zofingen-er', 7, 1];
        yield 'ch-sbb-timetable p11, upper table' => ['ch-sbb-timetable', 11, 0];
        yield 'arxiv-resnet p5, upper table' => ['arxiv-resnet', 5, 0];
        yield 'gr-26.1326.01 p28' => ['gr-26.1326.01', 28, 0];
        yield 'gr-26.1326.01 p29' => ['gr-26.1326.01', 29, 0];
        yield 'gr-24.5111.02 p2' => ['gr-24.5111.02', 2, 0];
    }

    #[DataProvider('provideGrids')]
    public function testEveryLetterInACellOfTheGridStandsInTheTable(string $document, int $page, int $number): void
    {
        $text = new DrawnGridText(DrawnPageFixture::grid($document, $page, $number));
        $written = '';

        foreach ($this->linesOf($document, $page) as $line) {
            foreach (array_merge(...$text->partByCell($line)['cells']) as $run) {
                $written .= $run->text;
            }
        }

        $read = implode('', array_merge(...array_map($this->textsOf(...), $this->rowsOf($document, $page, $number))));

        self::assertNotSame('', $written);
        self::assertSame($this->lettersOf($written), $this->lettersOf($read));
    }

    public function testANumberBesideACellOverSeveralRowsIsNotLost(): void
    {
        $cells = [new DrawnGridCell(0, 0, 2, 1, true), new DrawnGridCell(0, 1, 1, 1, true), new DrawnGridCell(1, 1, 1, 1, true)];
        $grid = new DrawnGrid(0, [100.0, 200.0, 300.0], [100.0, 130.0, 160.0], $cells, false, false, 892.0, LayoutBuilder::PAGE_HEIGHT);
        $lines = [LayoutBuilder::lineWithRuns([['Eins', 210.0, 240.0]], 105.0), LayoutBuilder::lineWithRuns([['Label', 110.0, 150.0]], 124.0), LayoutBuilder::lineWithRuns([['Zwei', 210.0, 240.0]], 140.0)];
        $rows = DrawnGridRows::of($grid, $lines, [[], [new LayoutRun('1', 306.0, 312.0, false, isMarginReference: true)], []]) ?? [];

        self::assertSame([['Label', 'Eins', ''], ['', 'Zwei', '1']], array_map(static fn(TableRow $row): array => array_column($row->cells, 'text'), $rows));
    }

    public function testAGridWithoutTextHasNoRows(): void
    {
        self::assertNull(DrawnGridRows::of(DrawnPageFixture::grid('ag-zofingen-er', 15), []));
    }

    /**
     * @return non-empty-list<TableRow>
     */
    private function rowsOf(string $document, int $page, int $number = 0): array
    {
        $rows = DrawnGridRows::of(DrawnPageFixture::grid($document, $page, $number), $this->linesOf($document, $page));
        self::assertNotNull($rows);

        return $rows;
    }

    private function numberOfTheGridWith(string $document, int $page, string $text): int
    {
        $line = array_find($this->linesOf($document, $page), static fn(LayoutLine $line): bool => str_contains($line->text, $text));
        self::assertNotNull($line);

        foreach (DrawnPageFixture::layout($document, $page)->drawnGrids as $number => $grid) {
            if (new DrawnGridText($grid)->partByCell($line)['cells'] !== []) {
                return $number;
            }
        }

        self::fail('No grid holds "' . $text . '"');
    }

    /**
     * @return list<LayoutLine>
     */
    private function linesOf(string $document, int $page): array
    {
        return DrawnPageFixture::layout($document, $page)->pages[0]->lines;
    }

    /**
     * @return list<string>
     */
    private function textsOf(TableRow $row): array
    {
        return array_map(static fn(TableCell $cell): string => $cell->text, $row->cells);
    }

    /**
     * @return array{int, int} rowspan and colspan
     */
    private function spansOf(TableCell $cell): array
    {
        return [$cell->rowspan, $cell->colspan];
    }

    /**
     * @return array<string, int> how often each letter, digit or sign stands in the text; without the hyphens, which a
     *                            joined word loses, and the signs of symbol fonts, which a cell writes in Unicode
     */
    private function lettersOf(string $text): array
    {
        $letters = array_count_values(mb_str_split((string) preg_replace('/[\s\p{Co}•\x{00AD}-]+/u', '', $text)));
        ksort($letters);

        return $letters;
    }

    private static function withYearsInPlainType(LayoutLine $line): LayoutLine
    {
        $runs = array_map(
            static fn(LayoutRun $run): LayoutRun => preg_match('/^(?:20\d\d ?)+$/', $run->text) === 1
                ? new LayoutRun($run->text, $run->left, $run->right, false, $run->italic, $run->isMarginReference, [], $run->fontSize)
                : $run,
            $line->runs,
        );

        return new LayoutLine($line->text, $line->fontSize, $line->bold, $line->top, $line->left, $line->right, $line->height, $runs);
    }
}
