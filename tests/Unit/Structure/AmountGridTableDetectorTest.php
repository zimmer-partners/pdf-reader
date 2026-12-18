<?php

declare(strict_types=1);

namespace PdfReader\Tests\Unit\Structure;

use PdfReader\Document\BlockKind;
use PdfReader\Document\CellAlignment;
use PdfReader\Document\ColumnKind;
use PdfReader\Document\InlineSpanKind;
use PdfReader\Document\TableCell;
use PdfReader\Document\TableRow;
use PdfReader\Document\TextBlock;
use PdfReader\Layout\AmountGrid;
use PdfReader\Layout\EmphasisPart;
use PdfReader\Layout\LayoutLine;
use PdfReader\Layout\Region;
use PdfReader\Layout\RegionKind;
use PdfReader\Structure\AmountGridRows;
use PdfReader\Structure\AmountGridTableDetector;
use PdfReader\Structure\AmountText;
use PdfReader\Structure\FlowItem;
use PdfReader\Structure\HeadingDetector;
use PdfReader\Structure\LineJoiner;
use PdfReader\Structure\StructureDraft;
use PdfReader\Structure\TableSemantics;
use PdfReader\Tests\Support\LayoutBuilder;
use PHPUnit\Framework\TestCase;

/**
 * Made up grids of 13 columns in the shape of the appendices of bl-afp 2027-2030: column i spans 100·i to 100·i + 100
 * pixels, the rules of the rows lie where each test puts them.
 */
final class AmountGridTableDetectorTest extends TestCase
{
    private const int COLUMNS = 13;

    public function testTheLinesOfAGridBecomeOneTableThatKeepsItsEmptyColumns(): void
    {
        $table = $this->detectOne(
            [
                LayoutBuilder::lineWithRuns([$this->in(0, 'Direktion', true), $this->in(1, 'B 2027', true)], 100.0),
                LayoutBuilder::lineWithRuns([$this->in(0, 'FKD'), $this->in(1, '0.194')], 130.0),
                LayoutBuilder::lineWithRuns([$this->in(0, 'KSA'), $this->in(1, '1.079')], 150.0),
            ],
            [[120.0, 0], [145.0, 0]],
        );

        self::assertSame(BlockKind::Table, $table->kind);
        self::assertCount(3, $table->rows);
        self::assertCount(self::COLUMNS, $table->rows[0]->cells);
        self::assertSame(['Direktion', 'B 2027'], array_slice($this->textsOf($table->rows[0]), 0, 2));
        self::assertTrue($table->rows[0]->header);
        self::assertFalse($table->rows[1]->header);
        self::assertSame(CellAlignment::Left, $table->rows[1]->cells[0]->alignment);
        self::assertSame(CellAlignment::Right, $table->rows[0]->cells[1]->alignment, 'header cells of a column of values are right aligned');
        self::assertSame(CellAlignment::Right, $table->rows[2]->cells[1]->alignment);
        self::assertSame(CellAlignment::Left, $table->rows[1]->cells[12]->alignment, 'an empty column has no values');
    }

    public function testTheAccountNumbersInFrontOfTheLabelsAreAColumnOfTheirOwn(): void
    {
        $table = $this->detectOne(
            [
                LayoutBuilder::lineWithRuns([$this->in(0, 'Kt. Bezeichnung', true), $this->in(1, 'R 2025', true)], 100.0),
                LayoutBuilder::lineWithRuns([$this->in(0, '36 Transferaufwand'), $this->in(1, '8.133')], 130.0),
                LayoutBuilder::lineWithRuns([$this->in(0, '46 Transferertrag'), $this->in(1, '-1.624')], 160.0),
                LayoutBuilder::lineWithRuns([$this->in(0, '35 Einlagen in Fonds'), $this->in(1, '4.034')], 190.0),
                LayoutBuilder::lineWithRuns([$this->in(0, 'Total Aufwand', true), $this->in(1, '8.133', true)], 220.0),
            ],
            [[115.0, 0], [145.0, 0], [175.0, 0], [205.0, 0]],
        );

        self::assertCount(self::COLUMNS + 1, $table->rows[1]->cells);
        self::assertSame(['Kt.', 'Bezeichnung', 'R 2025'], array_slice($this->textsOf($table->rows[0]), 0, 3));
        self::assertSame(['36', 'Transferaufwand', '8.133'], array_slice($this->textsOf($table->rows[1]), 0, 3));
        self::assertSame(['', 'Total Aufwand', '8.133'], array_slice($this->textsOf($table->rows[4]), 0, 3));
    }

    public function testAWrappedTextStaysInItsCell(): void
    {
        $table = $this->detectOne(
            [
                LayoutBuilder::lineWithRuns([$this->in(0, 'Investi-', true)], 100.0),
                LayoutBuilder::lineWithRuns([$this->in(0, 'tionen', true)], 114.0),
                LayoutBuilder::lineWithRuns([$this->in(0, 'Besondere'), $this->in(1, '1')], 140.0),
                LayoutBuilder::lineWithRuns([$this->in(0, 'Behörde')], 154.0),
            ],
            [[132.0, 0]],
        );

        self::assertCount(2, $table->rows);
        self::assertSame('Investitionen', $table->rows[0]->cells[0]->text);
        self::assertSame('Besondere Behörde', $table->rows[1]->cells[0]->text);
    }

    public function testAPartialRuleSplitsOnlyTheColumnsFromItsFirstOneOn(): void
    {
        $table = $this->detectOne(
            [
                LayoutBuilder::lineWithRuns([$this->in(0, 'Kraftwerk'), $this->in(5, 'Konzession'), $this->in(6, '0.005')], 100.0),
                LayoutBuilder::lineWithRuns([$this->in(0, 'Augst AG'), $this->in(5, 'Dividende'), $this->in(6, '0.075')], 130.0),
                LayoutBuilder::lineWithRuns([$this->in(0, 'NSNW'), $this->in(5, 'Aufwand'), $this->in(6, '0.300')], 170.0),
            ],
            [[122.0, 5], [155.0, 0]],
        );

        self::assertCount(3, $table->rows);
        self::assertSame(['Kraftwerk Augst AG', '', '', '', '', 'Konzession', '0.005'], array_slice($this->textsOf($table->rows[0]), 0, 7));
        self::assertSame(['', '', '', '', '', 'Dividende', '0.075'], array_slice($this->textsOf($table->rows[1]), 0, 7));
    }

    public function testATitleOverColumnsWithoutABorderGetsAColspanAndStandsInTheFirstOfThem(): void
    {
        $lines = [
            LayoutBuilder::lineWithRuns([$this->in(3, 'R2025', true)], 100.0),
            LayoutBuilder::lineWithRuns([$this->in(2, 'Kapital', true), $this->in(3, 'Quote', true), $this->in(4, 'Wert', true)], 120.0),
            LayoutBuilder::lineWithRuns([$this->in(2, '8.1'), $this->in(3, '41%'), $this->in(4, '0.0')], 160.0),
        ];
        // No border right of the columns 2 and 3 above the height 115.
        $table = $this->detectOne($lines, [[145.0, 0]], [2 => [[115.0, 200.0]], 3 => [[115.0, 200.0]]]);

        self::assertCount(3, $table->rows);
        self::assertTrue($table->rows[0]->header);
        self::assertTrue($table->rows[1]->header);
        self::assertSame('R2025', $table->rows[0]->cells[2]->text);
        self::assertSame(3, $table->rows[0]->cells[2]->colspan);
        self::assertTrue($table->rows[0]->cells[3]->isEmpty());
        self::assertSame(['Kapital', 'Quote', 'Wert'], array_slice($this->textsOf($table->rows[1]), 2, 3));
        self::assertSame(1, $table->rows[1]->cells[2]->colspan);
    }

    public function testTheLinesOfATitleInOneDrawnCellAreOneCellWhereARuleCutsTheHeader(): void
    {
        // bs-budget 2027 p337: "noch nicht | ausgeschöpft" is one title over three columns, a rule across the last
        // columns only runs below it; "Finanzrechtlicher | Status" is one cell, the rule does not reach its column.
        $small = LayoutBuilder::BODY_SIZE - 2.0;
        $table = $this->detectOne(
            [
                LayoutBuilder::lineWithRuns([$this->in(3, 'noch nicht')], 100.0, $small),
                LayoutBuilder::lineWithRuns([$this->in(0, 'in Franken'), $this->in(1, 'Finanzrechtlicher'), $this->in(3, 'ausgeschöpft')], 112.0, $small),
                LayoutBuilder::lineWithRuns([$this->in(1, 'Status'), $this->in(2, 'Total'), $this->in(3, 'bis 2026'), $this->in(4, 'B 2027'), $this->in(5, 'ab 2028')], 135.0, $small),
                LayoutBuilder::lineWithRuns([$this->in(0, 'Rathaus'), $this->in(1, 'geb'), $this->in(2, '1.0'), $this->in(3, '2.0'), $this->in(4, '3.0'), $this->in(5, '4.0')], 170.0),
                LayoutBuilder::lineWithRuns([$this->in(0, 'Schule'), $this->in(1, 'neu'), $this->in(2, '1.5'), $this->in(3, '2.5'), $this->in(4, '3.5'), $this->in(5, '4.5')], 200.0),
            ],
            [[125.0, 2], [150.0, 0], [185.0, 0]],
            [3 => [[125.0, 400.0]], 4 => [[125.0, 400.0]]],
        );

        self::assertCount(4, $table->rows);
        self::assertTrue($table->rows[0]->header);
        self::assertTrue($table->rows[1]->header);
        self::assertFalse($table->rows[2]->header);
        self::assertSame('in Franken', $table->rows[0]->cells[0]->text);
        self::assertSame('Finanzrechtlicher Status', $table->rows[0]->cells[1]->text);
        self::assertSame('noch nicht ausgeschöpft', $table->rows[0]->cells[3]->text);
        self::assertSame(3, $table->rows[0]->cells[3]->colspan);
        self::assertSame(['', 'Total', 'bis 2026', 'B 2027', 'ab 2028'], array_slice($this->textsOf($table->rows[1]), 1, 5));
    }

    public function testTwoHeaderLinesBetweenTwoRulesAreOneCellWhenNoRuleCutsThem(): void
    {
        // bs-budget 2027 p72: "Total Vorperiode" and "Globalkredit" stand in one drawn cell below the years.
        $table = $this->detectOne(
            [
                LayoutBuilder::lineWithRuns([$this->in(1, '2026'), $this->in(2, '2027'), $this->in(3, '2028')], 100.0),
                LayoutBuilder::lineWithRuns([$this->in(1, 'Total Vorperiode')], 130.0),
                LayoutBuilder::lineWithRuns([$this->in(0, 'in Franken'), $this->in(1, 'Globalkredit'), $this->in(2, 'Planung'), $this->in(3, 'Planung')], 144.0),
                LayoutBuilder::lineWithRuns([$this->in(0, 'Personal'), $this->in(1, '18.0'), $this->in(2, '19.0'), $this->in(3, '20.0')], 180.0),
                LayoutBuilder::lineWithRuns([$this->in(0, 'Sachaufwand'), $this->in(1, '24.0'), $this->in(2, '16.0'), $this->in(3, '17.0')], 210.0),
            ],
            [[115.0, 0], [160.0, 0], [195.0, 0]],
        );

        self::assertCount(4, $table->rows);
        self::assertTrue($table->rows[0]->header);
        self::assertTrue($table->rows[1]->header);
        self::assertFalse($table->rows[2]->header);
        self::assertSame(['in Franken', 'Total Vorperiode Globalkredit', 'Planung', 'Planung'], array_slice($this->textsOf($table->rows[1]), 0, 4));
    }

    public function testATitleThatReachesOverTheTwoPartsOfAColumnWithAGutterSpansBoth(): void
    {
        // bs-budget 2027 p337: "Finanzrechtlicher Status" stands over the status and the date of one drawn column.
        $table = $this->detectOne(
            [
                LayoutBuilder::lineWithRuns([['Finanzrechtlicher', 101.0, 190.0], $this->in(2, 'Total')], 100.0, LayoutBuilder::BODY_SIZE - 2.0),
                LayoutBuilder::lineWithRuns([['Status', 110.0, 140.0]], 115.0, LayoutBuilder::BODY_SIZE - 2.0),
                LayoutBuilder::lineWithRuns([$this->in(0, 'Rathaus'), ['geb', 110.0, 130.0], ['04.11.2025', 150.0, 190.0], $this->in(2, '1.0')], 150.0),
                LayoutBuilder::lineWithRuns([$this->in(0, 'Schule'), ['neu', 110.0, 130.0], ['11.05.2022', 150.0, 190.0], $this->in(2, '1.5')], 180.0),
            ],
            [[108.0, 2], [135.0, 0], [165.0, 0], [195.0, 0]],
        );

        self::assertTrue($table->rows[0]->header);
        self::assertSame(1, count(array_filter($table->rows, static fn(TableRow $row): bool => $row->header)));
        self::assertSame('Finanzrechtlicher Status', $table->rows[0]->cells[1]->text);
        self::assertSame(2, $table->rows[0]->cells[1]->colspan);
        self::assertSame('geb', $table->rows[1]->cells[1]->text);
        self::assertSame('04.11.2025', $table->rows[1]->cells[2]->text);
    }

    public function testALabelThatDoesNotStartAtTheLeftEdgeOfAPartIsNoTitleOverTheParts(): void
    {
        // Set in the middle of the first part and across the gutter: no title, it goes to the column of its middle.
        $table = $this->detectOne(
            [
                LayoutBuilder::lineWithRuns([['Finanzrechtlicher', 125.0, 185.0], $this->in(2, 'Total')], 100.0, LayoutBuilder::BODY_SIZE - 2.0),
                LayoutBuilder::lineWithRuns([$this->in(0, 'Rathaus'), ['geb', 110.0, 130.0], ['04.11.2025', 150.0, 190.0], $this->in(2, '1.0')], 150.0),
                LayoutBuilder::lineWithRuns([$this->in(0, 'Schule'), ['neu', 110.0, 130.0], ['11.05.2022', 150.0, 190.0], $this->in(2, '1.5')], 180.0),
            ],
            [[125.0, 0], [165.0, 0], [195.0, 0]],
        );

        self::assertSame(1, $table->rows[0]->cells[1]->colspan);
        self::assertSame(1, $table->rows[0]->cells[2]->colspan);
        self::assertSame('Finanzrechtlicher', $table->rows[0]->cells[2]->text);
    }

    public function testATextOfARowAboveTheFirstRuleThatIsNoHeaderStaysInTheColumnOfItsMiddle(): void
    {
        // Above the first full rule the gutters are not measured, but a row with values there is no header: no title over the parts.
        $table = $this->detectOne(
            [
                LayoutBuilder::lineWithRuns([['ohne Angabe zum Stand', 101.0, 190.0], $this->in(2, '9.0')], 100.0),
                LayoutBuilder::lineWithRuns([$this->in(0, 'Rathaus'), ['geb', 110.0, 130.0], ['04.11.2025', 150.0, 190.0], $this->in(2, '1.0')], 150.0),
                LayoutBuilder::lineWithRuns([$this->in(0, 'Schule'), ['neu', 110.0, 130.0], ['11.05.2022', 150.0, 190.0], $this->in(2, '1.5')], 180.0),
            ],
            [[125.0, 0], [165.0, 0], [195.0, 0]],
        );

        self::assertFalse($table->rows[0]->header);
        self::assertSame('', $table->rows[0]->cells[1]->text);
        self::assertSame('ohne Angabe zum Stand', $table->rows[0]->cells[2]->text, 'the column of its middle');
    }

    public function testATitleDoesNotSpanOverAPartThatAnotherTextOfTheRowFills(): void
    {
        // Sub-labels under a title that stand in one drawn cell: "Datum" joins the header row of the title and fills the second part.
        $table = $this->detectOne(
            [
                LayoutBuilder::lineWithRuns([['Finanzrechtlicher', 101.0, 190.0], $this->in(2, 'Total')], 100.0, LayoutBuilder::BODY_SIZE - 2.0),
                LayoutBuilder::lineWithRuns([['Status', 110.0, 140.0], ['Datum', 150.0, 175.0]], 115.0, LayoutBuilder::BODY_SIZE - 2.0),
                LayoutBuilder::lineWithRuns([$this->in(0, 'Rathaus'), ['geb', 110.0, 130.0], ['04.11.2025', 150.0, 190.0], $this->in(2, '1.0')], 150.0),
                LayoutBuilder::lineWithRuns([$this->in(0, 'Schule'), ['neu', 110.0, 130.0], ['11.05.2022', 150.0, 190.0], $this->in(2, '1.5')], 180.0),
            ],
            [[108.0, 2], [135.0, 0], [165.0, 0], [195.0, 0]],
        );

        $this->assertColspansStayInsideEmptyCells($table);
        $texts = array_merge(...array_map($this->textsOf(...), array_filter($table->rows, static fn(TableRow $row): bool => $row->header)));
        self::assertContains('Datum', $texts);
        self::assertContains('Finanzrechtlicher Status', $texts, 'the sub-label is part of the one drawn label');
    }

    public function testATitleAloneOverTheStatusAndDateOfADrawnColumnNeverTakesTheCellOfAnotherText(): void
    {
        // A single header line with the title and "Datum" in the second part: the title ends before it.
        $table = $this->detectOne(
            [
                LayoutBuilder::lineWithRuns([['Finanzrechtlicher', 101.0, 160.0], ['Datum', 165.0, 185.0], $this->in(2, 'Total')], 100.0, LayoutBuilder::BODY_SIZE - 2.0),
                LayoutBuilder::lineWithRuns([$this->in(0, 'Rathaus'), ['geb', 110.0, 130.0], ['04.11.2025', 150.0, 190.0], $this->in(2, '1.0')], 150.0),
                LayoutBuilder::lineWithRuns([$this->in(0, 'Schule'), ['neu', 110.0, 130.0], ['11.05.2022', 150.0, 190.0], $this->in(2, '1.5')], 180.0),
            ],
            [[125.0, 0], [165.0, 0], [195.0, 0]],
        );

        $this->assertColspansStayInsideEmptyCells($table);
        self::assertContains('Datum', $this->textsOf($table->rows[0]));
    }

    public function testARowOfTotalsInABoxOfItsOwnBelowTheTableIsItsLastRow(): void
    {
        // bl-afp 2027-2030 p404: "Total" stands in a second box of one row with other columns below the Beteiligungsspiegel.
        $result = $this->detectWithBox([$this->totalLine(160.0)]);

        self::assertCount(1, $result->items);
        $table = $result->items[0]->block;
        self::assertNotNull($table);
        self::assertCount(3, $table->rows);
        self::assertSame(['Total', '', '', '8.0', '', '10.0'], array_slice($this->textsOf($table->rows[2]), 0, 6));
    }

    public function testABoxOfTotalsFarBelowTheTableIsNoRowOfIt(): void
    {
        $result = $this->detectWithBox([$this->totalLine(400.0)], boxTop: 390.0, boxBottom: 430.0);

        self::assertCount(2, $result->items, 'the table and the line of the box');
    }

    public function testABoxOfTotalsAfterAnotherItemIsNoRowOfTheTable(): void
    {
        $paragraph = FlowItem::ofBlock(TextBlock::paragraph('Hinweis'), 0);
        $result = $this->detectWithBox([$this->totalLine(160.0)], between: [$paragraph]);

        self::assertCount(3, $result->items);
    }

    public function testABoxOfSeveralLinesIsNoRowOfTotals(): void
    {
        $result = $this->detectWithBox([$this->totalLine(160.0), $this->totalLine(175.0)], boxBottom: 190.0);

        self::assertCount(2, $this->firstTable($result)->rows, 'the box is a table of its own');
    }

    public function testABoxOfALineOfTotalsAndAnotherLineIsNoRowOfTotals(): void
    {
        $result = $this->detectWithBox([$this->totalLine(160.0), LayoutBuilder::lineWithRuns([['Beteiligungen', 10.0, 90.0]], 175.0)], boxBottom: 190.0);

        self::assertCount(2, $this->firstTable($result)->rows);
        self::assertCount(3, $result->items);
    }

    public function testABoxThatStartsAboveTheEndOfTheTableIsNoRowOfIt(): void
    {
        $result = $this->detectWithBox([$this->totalLine(140.0)], boxTop: 139.0, boxBottom: 160.0, tableBottom: 138.0);

        self::assertCount(2, $result->items);
    }

    public function testABoxWithOneValueIsNoRowOfTotals(): void
    {
        $line = LayoutBuilder::lineWithRuns([['Total', 10.0, 90.0, true], ['8.0', 310.0, 390.0, true]], 160.0);
        $result = $this->detectWithBox([$line]);

        self::assertCount(2, $result->items);
    }

    public function testABoxBehindAnotherKindOfRegionIsNoRowOfTheTable(): void
    {
        $text = new Region(150.0, 155.0, [['left' => 0.0, 'right' => 1300.0]], RegionKind::Single, 0, 1);
        $result = $this->detectWithBox([$this->totalLine(160.0)], between: [], regionBetween: $text);

        self::assertCount(2, $result->items);
    }

    public function testTheKindOfColumnOverItsYearInOneDrawnCellAreTwoHeaderRows(): void
    {
        // bl-afp 2027-2030 p71: "Rechnung | Budget | Finanzplan" over "2023 | 2026 | 2028" in every column, rules above and below.
        $table = $this->detectOne(
            [
                LayoutBuilder::lineWithRuns([$this->in(1, 'Rechnung'), $this->in(2, 'Budget'), $this->in(3, 'Finanzplan')], 120.0),
                LayoutBuilder::lineWithRuns([$this->in(0, 'in Franken'), $this->in(1, '2023'), $this->in(2, '2026'), $this->in(3, '2028')], 134.0),
                LayoutBuilder::lineWithRuns([$this->in(0, 'Saldo'), $this->in(1, '3.0'), $this->in(2, '4.0'), $this->in(3, '5.0')], 175.0),
                LayoutBuilder::lineWithRuns([$this->in(0, 'Summe'), $this->in(1, '6.0'), $this->in(2, '7.0'), $this->in(3, '8.0')], 205.0),
            ],
            [[105.0, 0], [155.0, 0], [190.0, 0], [220.0, 0]],
        );

        self::assertTrue($table->rows[0]->header);
        self::assertTrue($table->rows[1]->header);
        self::assertFalse($table->rows[2]->header);
        self::assertSame(['', 'Rechnung', 'Budget', 'Finanzplan'], array_slice($this->textsOf($table->rows[0]), 0, 4));
        self::assertSame(['in Franken', '2023', '2026', '2028'], array_slice($this->textsOf($table->rows[1]), 0, 4));
    }

    public function testTwoHeaderLinesOfLabelsOverEveryColumnWithoutYearsInTheLastAreOneCellPerColumn(): void
    {
        $table = $this->detectOne(
            [
                LayoutBuilder::lineWithRuns([$this->in(1, 'Rechnung'), $this->in(2, 'Budget'), $this->in(3, 'Finanzplan')], 120.0),
                LayoutBuilder::lineWithRuns([$this->in(0, 'in Franken'), $this->in(1, 'effektiv'), $this->in(2, 'geplant'), $this->in(3, 'geplant')], 134.0),
                LayoutBuilder::lineWithRuns([$this->in(0, 'Saldo'), $this->in(1, '3.0'), $this->in(2, '4.0'), $this->in(3, '5.0')], 175.0),
                LayoutBuilder::lineWithRuns([$this->in(0, 'Summe'), $this->in(1, '6.0'), $this->in(2, '7.0'), $this->in(3, '8.0')], 205.0),
            ],
            [[105.0, 0], [155.0, 0], [190.0, 0], [220.0, 0]],
        );

        self::assertSame(['in Franken', 'Rechnung effektiv', 'Budget geplant', 'Finanzplan geplant'], array_slice($this->textsOf($table->rows[0]), 0, 4));
        self::assertFalse($table->rows[1]->header);
    }

    public function testAYearUnderOneOfManyLabelsDoesNotStackTheHeader(): void
    {
        $table = $this->detectOne(
            [
                LayoutBuilder::lineWithRuns([$this->in(1, 'Rechnung'), $this->in(2, 'Budget'), $this->in(3, 'Finanzplan'), $this->in(4, 'Plan'), $this->in(5, 'Ausblick')], 120.0, LayoutBuilder::BODY_SIZE - 2.0),
                LayoutBuilder::lineWithRuns([$this->in(0, 'in Franken'), $this->in(3, '2028')], 134.0, LayoutBuilder::BODY_SIZE - 2.0),
                LayoutBuilder::lineWithRuns([$this->in(0, 'Saldo'), $this->in(1, '3.0'), $this->in(2, '4.0'), $this->in(3, '5.0'), $this->in(4, '5.5')], 175.0),
                LayoutBuilder::lineWithRuns([$this->in(0, 'Summe'), $this->in(1, '6.0'), $this->in(2, '7.0'), $this->in(3, '8.0'), $this->in(4, '8.5')], 205.0),
            ],
            [[105.0, 0], [155.0, 0], [190.0, 0], [220.0, 0]],
        );

        self::assertSame('Finanzplan 2028', $table->rows[0]->cells[3]->text);
    }

    public function testAYearUnderASingleLabelDoesNotStackTheHeader(): void
    {
        $table = $this->detectOne(
            [
                LayoutBuilder::lineWithRuns([$this->in(1, 'Budget')], 120.0, LayoutBuilder::BODY_SIZE - 2.0),
                LayoutBuilder::lineWithRuns([$this->in(0, 'in Franken'), $this->in(1, '2026')], 134.0, LayoutBuilder::BODY_SIZE - 2.0),
                LayoutBuilder::lineWithRuns([$this->in(0, 'Saldo'), $this->in(1, '3.0')], 175.0),
                LayoutBuilder::lineWithRuns([$this->in(0, 'Summe'), $this->in(1, '6.0')], 205.0),
            ],
            [[105.0, 0], [155.0, 0], [190.0, 0], [220.0, 0]],
        );

        self::assertSame('Budget 2026', $table->rows[0]->cells[1]->text);
    }

    public function testATextThatFillsTheColumnToItsRightEdgeIsNoTitleOverTheParts(): void
    {
        // bl-afp 2027-2030 p71: "Budget" fills the column of 2027 up to its right edge; a gap in one row splits that column.
        $table = $this->detectOne(
            [
                LayoutBuilder::lineWithRuns([['Budget', 101.0, 200.0]], 100.0, LayoutBuilder::BODY_SIZE - 2.0),
                LayoutBuilder::lineWithRuns([$this->in(0, 'Saldo'), ['geb', 110.0, 130.0], ['04.11.2025', 150.0, 200.0]], 150.0),
                LayoutBuilder::lineWithRuns([$this->in(0, 'Summe'), ['neu', 110.0, 130.0], ['11.05.2022', 150.0, 200.0]], 180.0),
            ],
            [[115.0, 0], [135.0, 0], [165.0, 0], [195.0, 0]],
        );

        self::assertTrue($table->rows[0]->header);
        self::assertSame('Budget', $table->rows[0]->cells[2]->text, 'over the second part, where the dates stand');
        self::assertSame(1, $table->rows[0]->cells[2]->colspan);
    }

    public function testTextsSideBySideWhereBordersAreNotDrawnKeepTheirColumns(): void
    {
        // A row of totals: no borders are drawn left of its first amount.
        $table = $this->detectOne(
            [
                LayoutBuilder::lineWithRuns([$this->in(0, 'ARA'), $this->in(2, '0.1')], 100.0),
                LayoutBuilder::lineWithRuns([$this->in(0, 'Total', true), $this->in(2, '384.8', true)], 140.0),
            ],
            [[125.0, 0]],
            [0 => [[0.0, 130.0]], 1 => [[0.0, 130.0]]],
        );

        self::assertSame(['Total', '', '384.8'], array_slice($this->textsOf($table->rows[1]), 0, 3));
    }

    public function testABoldHeaderWithoutARuleBelowItIsARowOfItsOwn(): void
    {
        $table = $this->detectOne(
            [
                LayoutBuilder::lineWithRuns([$this->in(0, 'Verantwortlich', true), $this->in(1, 'B27', true)], 100.0),
                LayoutBuilder::lineWithRuns([$this->in(0, 'Hochbauamt'), $this->in(1, '1.00')], 122.0),
                LayoutBuilder::lineWithRuns([$this->in(0, 'Tiefbauamt'), $this->in(1, '2.00')], 160.0),
            ],
            [[145.0, 0]],
        );

        self::assertCount(3, $table->rows);
        self::assertTrue($table->rows[0]->header);
        self::assertSame('Hochbauamt', $table->rows[1]->cells[0]->text);
    }

    public function testTwoBoldHeaderLinesAboveTheFirstRuleAreRowsOfTheirOwn(): void
    {
        $table = $this->detectOne(
            [
                LayoutBuilder::lineWithRuns([$this->in(1, 'Rechnung', true), $this->in(2, 'Budget', true)], 100.0),
                LayoutBuilder::lineWithRuns([$this->in(1, '2025', true), $this->in(2, '2026', true)], 114.0),
                LayoutBuilder::lineWithRuns([$this->in(0, 'Aufwand'), $this->in(1, '3.0'), $this->in(2, '4.0')], 140.0),
                LayoutBuilder::lineWithRuns([$this->in(0, 'Ertrag'), $this->in(1, '5.0'), $this->in(2, '6.0')], 170.0),
            ],
            [[125.0, 0], [155.0, 0]],
        );

        self::assertCount(4, $table->rows);
        self::assertTrue($table->rows[0]->header);
        self::assertTrue($table->rows[1]->header);
        self::assertSame(['Rechnung', 'Budget'], array_slice($this->textsOf($table->rows[0]), 1, 2));
        self::assertSame(['2025', '2026'], array_slice($this->textsOf($table->rows[1]), 1, 2));
        self::assertFalse($table->rows[2]->header);
    }

    public function testABoldTitleOfAGroupBelowTheHeaderIsNoHeaderRow(): void
    {
        $table = $this->detectOne(
            [
                LayoutBuilder::lineWithRuns([$this->in(0, 'Name', true), $this->in(1, 'B27', true)], 100.0),
                LayoutBuilder::lineWithRuns([$this->in(0, 'Abwasser', true)], 130.0),
                LayoutBuilder::lineWithRuns([$this->in(0, 'ARA'), $this->in(1, '1.00')], 160.0),
            ],
            [[120.0, 0], [150.0, 0]],
        );

        self::assertTrue($table->rows[0]->header);
        self::assertFalse($table->rows[1]->header);
        self::assertTrue($table->rows[1]->cells[0]->bold);
    }

    public function testABoldHeaderOfPeriodsAndYearsIsTwoHeaderRows(): void
    {
        // bs-fkom 2027 p50: "Bu | 01-09" over the years 2027 and 2026, both lines bold, a year alone is a label.
        $table = $this->detectOne(
            [
                LayoutBuilder::lineWithRuns([$this->in(1, 'Bu', true), $this->in(2, '01-09', true)], 100.0),
                LayoutBuilder::lineWithRuns([$this->in(1, '2027', true), $this->in(2, '2026', true)], 116.0),
                LayoutBuilder::lineWithRuns([$this->in(0, 'Stawa'), $this->in(1, '25.4'), $this->in(2, '23.6')], 150.0),
                LayoutBuilder::lineWithRuns([$this->in(0, 'Kriminalpolizei'), $this->in(1, '168.8'), $this->in(2, '161.4')], 181.0),
                LayoutBuilder::lineWithRuns([$this->in(0, 'Allgemeine'), $this->in(1, '45.7'), $this->in(2, '40.8')], 212.0),
            ],
            [[133.0, 0]],
        );

        self::assertTrue($table->rows[0]->header);
        self::assertTrue($table->rows[1]->header);
        self::assertFalse($table->rows[2]->header);
        self::assertSame(['2027', '2026'], array_slice($this->textsOf($table->rows[1]), 1, 2));
    }

    public function testTheFirstLineOfAWrappedLabelIsNoHeaderRowEvenWhenBold(): void
    {
        // bl-afp 2027-2030 p106: "Hochbau | Muttenz, ... Etappe 1," stands 15 px above its values, the rows 19 px apart.
        $table = $this->detectOne(
            [
                LayoutBuilder::lineWithRuns([$this->in(0, 'Bereich', true), $this->in(1, '2025', true), $this->in(2, '2026', true)], 100.0),
                LayoutBuilder::lineWithRuns([$this->in(0, 'Hochbau', true), $this->in(1, 'Muttenz, Etappe 1,')], 119.0),
                LayoutBuilder::lineWithRuns([$this->in(1, 'Berufsbildungszentrum'), $this->in(2, '29,1'), $this->in(2, '55,1')], 134.0),
                LayoutBuilder::lineWithRuns([$this->in(1, 'Allschwil'), $this->in(2, '2,5'), $this->in(2, '13,4')], 153.0),
                LayoutBuilder::lineWithRuns([$this->in(1, 'Pratteln'), $this->in(2, '2,9'), $this->in(2, '10,6')], 172.0),
            ],
            [[140.0, 0]],
        );

        self::assertTrue($table->rows[0]->header);
        self::assertFalse($table->rows[1]->header);
        self::assertSame('Hochbau', $table->rows[1]->cells[0]->text);
    }

    public function testARowOfTextRightBelowABoldHeaderIsNoHeaderRow(): void
    {
        // bl-afp 2027-2030 p440: "Grundstücke | keine Abschreibung" is the first row, set like the rows below it.
        $table = $this->detectOne(
            [
                LayoutBuilder::lineWithRuns([$this->in(0, 'Anlageklasse', true), $this->in(1, 'Nutzungsdauer', true)], 100.0),
                LayoutBuilder::lineWithRuns([$this->in(0, 'Grundstücke'), $this->in(1, 'keine Abschreibung')], 120.0),
                LayoutBuilder::lineWithRuns([$this->in(0, 'Gebäude'), $this->in(1, '40')], 140.0),
                LayoutBuilder::lineWithRuns([$this->in(0, 'Strassen'), $this->in(1, '25')], 160.0),
                LayoutBuilder::lineWithRuns([$this->in(0, 'Tunnel'), $this->in(1, '30')], 180.0),
            ],
            [[200.0, 0]],
        );

        self::assertTrue($table->rows[0]->header);
        self::assertFalse($table->rows[1]->header);
    }

    public function testTwoLinesOfLabelsWithYearsOverColumnsOfValuesAreHeaderRowsWithoutBold(): void
    {
        $table = $this->detectOne(
            [
                LayoutBuilder::lineWithRuns([$this->in(0, 'in Mio. Franken'), $this->in(1, '2025'), $this->in(2, '2026')], 100.0),
                LayoutBuilder::lineWithRuns([$this->in(1, 'Rechnung'), $this->in(2, 'Budget')], 114.0),
                LayoutBuilder::lineWithRuns([$this->in(0, 'Aufwand'), $this->in(1, '3.0'), $this->in(2, '4.0')], 140.0),
                LayoutBuilder::lineWithRuns([$this->in(0, 'Ertrag'), $this->in(1, '5.0'), $this->in(2, '6.0')], 170.0),
            ],
            [[125.0, 0], [155.0, 0]],
        );

        self::assertCount(4, $table->rows);
        self::assertTrue($table->rows[0]->header);
        self::assertTrue($table->rows[1]->header);
        self::assertFalse($table->rows[2]->header);
    }

    public function testTwoLinesOfLabelsSetInSmallerTypeThanTheBodyAreHeaderRows(): void
    {
        $table = $this->detectOne(
            [
                LayoutBuilder::lineWithRuns([$this->in(1, 'noch nicht'), $this->in(2, 'Bruttoausgaben')], 100.0, 10.0),
                LayoutBuilder::lineWithRuns([$this->in(1, 'ausgeschöpft'), $this->in(2, 'bis')], 114.0, 10.0),
                LayoutBuilder::lineWithRuns([$this->in(0, 'Aufwand'), $this->in(1, '3.0'), $this->in(2, '4.0')], 140.0),
                LayoutBuilder::lineWithRuns([$this->in(0, 'Ertrag'), $this->in(1, '5.0'), $this->in(2, '6.0')], 170.0),
            ],
            [[125.0, 0], [155.0, 0]],
        );

        self::assertCount(4, $table->rows);
        self::assertTrue($table->rows[0]->header);
        self::assertTrue($table->rows[1]->header);
        self::assertSame(['ausgeschöpft', 'bis'], array_slice($this->textsOf($table->rows[1]), 1, 2));
    }

    public function testATitleAboveTheHeaderInsideTheBoxIsNoRowOfTheTable(): void
    {
        $result = $this->detect(
            [
                LayoutBuilder::lineWithRuns([$this->in(0, 'Investitionsrechnung')], 90.0),
                LayoutBuilder::lineWithRuns([$this->in(0, 'in Mio. Franken'), $this->in(1, '2025'), $this->in(2, '2026')], 105.0),
                LayoutBuilder::lineWithRuns([$this->in(0, 'Aufwand'), $this->in(1, '3.0'), $this->in(2, '4.0')], 140.0),
                LayoutBuilder::lineWithRuns([$this->in(0, 'Ertrag'), $this->in(1, '5.0'), $this->in(2, '6.0')], 170.0),
            ],
            [[125.0, 0], [155.0, 0]],
        );

        self::assertCount(2, $result->items);
        self::assertNotNull($result->items[0]->line);
        self::assertSame('Investitionsrechnung', $result->items[0]->line->text);
        self::assertNotNull($result->items[1]->block);
        self::assertCount(3, $result->items[1]->block->rows);
        self::assertTrue($result->items[1]->block->rows[0]->header);
    }

    public function testTwoLinesOfValuesWithoutARuleBetweenThemAreTwoRows(): void
    {
        $result = $this->detect(
            [
                LayoutBuilder::lineWithRuns([$this->in(0, 'in Mio.'), $this->in(1, '2025'), $this->in(2, '2026')], 105.0),
                LayoutBuilder::lineWithRuns([$this->in(0, 'Total'), $this->in(1, '907'), $this->in(2, '879')], 140.0),
                LayoutBuilder::lineWithRuns([$this->in(0, 'davon Kasse'), $this->in(1, '850'), $this->in(2, '823')], 155.0),
                LayoutBuilder::lineWithRuns([$this->in(0, 'davon Rest'), $this->in(1, '58'), $this->in(2, '56')], 170.0),
            ],
            [[125.0, 0]],
        );

        self::assertNotNull($result->items[0]->block);
        self::assertCount(4, $result->items[0]->block->rows);
    }

    public function testALineWithoutValuesBetweenTwoLinesOfValuesDoesNotJoinTheTwo(): void
    {
        $result = $this->detect(
            [
                LayoutBuilder::lineWithRuns([$this->in(0, 'in CHF'), $this->in(1, 'BS'), $this->in(2, 'BL')], 105.0),
                LayoutBuilder::lineWithRuns([$this->in(0, 'Total'), $this->in(1, '426'), $this->in(2, '125')], 140.0),
                LayoutBuilder::lineWithRuns([$this->in(0, 'davon')], 155.0),
                LayoutBuilder::lineWithRuns([$this->in(0, 'Koordination'), $this->in(1, '300'), $this->in(2, '100')], 170.0),
            ],
            [[125.0, 0]],
        );

        self::assertNotNull($result->items[0]->block);
        self::assertCount(3, $result->items[0]->block->rows);
        self::assertSame('426', $result->items[0]->block->rows[1]->cells[1]->text);
    }

    public function testRowsOfLabelsOverValuesThatNothingSetsApartAreNoHeader(): void
    {
        $table = $this->detectOne(
            [
                LayoutBuilder::lineWithRuns([$this->in(0, 'Bewertung'), $this->in(1, 'gut'), $this->in(2, 'schlecht')], 100.0),
                LayoutBuilder::lineWithRuns([$this->in(0, 'Aufwand'), $this->in(1, '3.0'), $this->in(2, '4.0')], 130.0),
                LayoutBuilder::lineWithRuns([$this->in(0, 'Ertrag'), $this->in(1, '5.0'), $this->in(2, '6.0')], 160.0),
            ],
            [[115.0, 0], [145.0, 0]],
        );

        self::assertFalse($table->rows[0]->header);
    }

    public function testAFirstRowThatIsNotBoldIsNoHeader(): void
    {
        $table = $this->detectOne(
            [
                LayoutBuilder::lineWithRuns([$this->in(0, 'PA'), $this->in(1, '0.673')], 100.0),
                LayoutBuilder::lineWithRuns([$this->in(0, 'ZI'), $this->in(1, '7.600')], 130.0),
            ],
            [[120.0, 0]],
        );

        self::assertFalse($table->rows[0]->header);
    }

    public function testEmphasisInsideACellBecomesASpan(): void
    {
        $parts = [new EmphasisPart('PN: ', true), new EmphasisPart('GEVER')];
        $table = $this->detectOne(
            [
                LayoutBuilder::lineWithRuns([[...$this->in(0, 'PN: GEVER'), false, false, $parts], $this->in(1, '1')], 100.0),
                LayoutBuilder::lineWithRuns([$this->in(0, 'ZI'), $this->in(1, '2')], 130.0),
            ],
            [[120.0, 0]],
        );

        self::assertSame(InlineSpanKind::Bold, $table->rows[0]->cells[0]->spans[0]->kind);
    }

    public function testAGridOfOneRowStaysAsItIs(): void
    {
        $result = $this->detect([LayoutBuilder::lineWithRuns([$this->in(0, 'PA'), $this->in(1, '0.673')], 100.0)], []);

        self::assertNotNull($result->items[0]->line);
    }

    public function testLinesWithABlockBetweenThemStayAsTheyAre(): void
    {
        $first = FlowItem::ofLine(LayoutBuilder::lineWithRuns([$this->in(0, 'PA')], 100.0), 0, LayoutBuilder::PAGE_HEIGHT);
        $block = FlowItem::ofBlock(TextBlock::paragraph('dazwischen'), 0);
        $second = FlowItem::ofLine(LayoutBuilder::lineWithRuns([$this->in(0, 'ZI')], 130.0), 0, LayoutBuilder::PAGE_HEIGHT);
        $draft = new StructureDraft([$first, $block, $second], [], columnRegions: [[$this->region([[120.0, 0]], [])]]);

        $result = $this->stage()->apply($draft);

        self::assertSame($draft->items, $result->items);
    }

    public function testTheHeadingDetectorLeavesABoldRowOfAGridAlone(): void
    {
        $lines = [
            LayoutBuilder::line('Ein Absatz mit laufendem Text, der den Stil des Körpers bestimmt, ganz ohne Frage.', 20.0),
            LayoutBuilder::lineWithRuns([$this->in(0, 'Weitere Beteiligungen', true)], 100.0),
            LayoutBuilder::lineWithRuns([$this->in(0, 'ARA'), $this->in(1, '1')], 130.0),
            // Outside the grid, in the style of the bold row: with the row it would be a recurring heading style.
            LayoutBuilder::lineWithRuns([['Beilagen', 10.0, 90.0, true]], 450.0),
        ];
        $items = array_map(static fn(LayoutLine $line): FlowItem => FlowItem::ofLine($line, 0, LayoutBuilder::PAGE_HEIGHT), $lines);
        $draft = new StructureDraft($items, [], columnRegions: [[$this->region([[120.0, 0]], [])]]);

        $result = new HeadingDetector()->apply($draft);

        self::assertNotNull($result->items[1]->line);
    }

    public function testTheColspanOfAHeaderCellSurvivesTheTableSemantics(): void
    {
        $header = new TableRow([new TableCell('Titel', colspan: 2), new TableCell('')], true);
        $row = new TableRow([new TableCell('a'), new TableCell('1')]);

        $block = new TableSemantics()->block(TextBlock::table([$header, $row]));

        self::assertSame(2, $block->rows[0]->cells[0]->colspan);
        self::assertSame(ColumnKind::Text, $block->columnKinds[1]);
    }

    /**
     * @return array{string, float, float, bool} a run inside the column
     */
    private function in(int $column, string $text, bool $bold = false): array
    {
        return [$text, 100.0 * $column + 10.0, 100.0 * $column + 90.0, $bold];
    }

    public function testANumberThatTheCellBreaksAtItsEdgeIsJoinedWithoutASpace(): void
    {
        // "2014-116/2016-246", as the appendix of bl-afp 2027-2030 prints two numbers of an approval in the cell of one.
        $table = $this->detectOne(
            [
                LayoutBuilder::lineWithRuns([['2014-116/2', 10.0, 98.0, false]], 100.0),
                LayoutBuilder::lineWithRuns([['016-246', 10.0, 60.0, false]], 114.0),
                LayoutBuilder::lineWithRuns([['2021-703/', 10.0, 91.0, false]], 140.0),
                LayoutBuilder::lineWithRuns([['2025-459', 10.0, 60.0, false]], 154.0),
            ],
            [[132.0, 0]],
        );

        self::assertSame('2014-116/2016-246', $table->rows[0]->cells[0]->text);
        self::assertSame('2021-703/2025-459', $table->rows[1]->cells[0]->text);
    }

    public function testAListOfNoteNumbersThatTheCellWrapsIsJoinedWithoutASpace(): void
    {
        // The margin column of bl-afp 2027-2030 p172 is narrow: "2,3,4" and "1,10" are broken after "2,3" and "1,1".
        $table = $this->detectOne(
            [
                LayoutBuilder::lineWithRuns([['2,3', 10.0, 40.0, false]], 100.0),
                LayoutBuilder::lineWithRuns([[',4', 10.0, 25.0, false]], 114.0),
                LayoutBuilder::lineWithRuns([['1,1', 10.0, 40.0, false]], 140.0),
                LayoutBuilder::lineWithRuns([['0', 10.0, 18.0, false]], 154.0),
                LayoutBuilder::lineWithRuns([['Besondere', 10.0, 60.0, false]], 180.0),
            ],
            [[132.0, 0], [165.0, 0]],
        );

        self::assertSame('2,3,4', $table->rows[0]->cells[0]->text);
        self::assertSame('1,10', $table->rows[1]->cells[0]->text);
    }

    public function testAWordThatTheCellBreaksAtItsEdgeKeepsASpaceBecauseNoLanguageIndependentEvidenceTellsItFromAWholeWord(): void
    {
        $table = $this->detectOne(
            [
                LayoutBuilder::lineWithRuns([['Volkswirtsc', 10.0, 98.0, false]], 100.0),
                LayoutBuilder::lineWithRuns([['hafts- und', 10.0, 70.0, false]], 114.0),
                LayoutBuilder::lineWithRuns([['Gesundheit', 10.0, 98.0, false]], 128.0),
                LayoutBuilder::lineWithRuns([['sdirektion', 10.0, 70.0, false]], 142.0),
                LayoutBuilder::lineWithRuns([['Besondere', 10.0, 60.0, false]], 170.0),
            ],
            [[160.0, 0]],
        );

        self::assertSame('Volkswirtsc hafts- und Gesundheit sdirektion', $table->rows[0]->cells[0]->text);
    }

    public function testWordsAndNumbersThatDoNotFillTheirCellOrFormNoWordStayApart(): void
    {
        $table = $this->detectOne(
            [
                LayoutBuilder::lineWithRuns([['Besondere Kantonale', 10.0, 98.0, false]], 100.0),
                LayoutBuilder::lineWithRuns([['Behörde', 10.0, 50.0, false]], 114.0),
                LayoutBuilder::lineWithRuns([['Dienststelle', 10.0, 98.0, false]], 140.0),
                LayoutBuilder::lineWithRuns([['für Bildung', 10.0, 70.0, false]], 154.0),
                LayoutBuilder::lineWithRuns([['2014-116/2', 10.0, 60.0, false]], 180.0),
                LayoutBuilder::lineWithRuns([['016-246', 10.0, 60.0, false]], 194.0),
            ],
            [[132.0, 0], [172.0, 0]],
        );

        self::assertSame('Besondere Kantonale Behörde', $table->rows[0]->cells[0]->text, 'two words');
        self::assertSame('Dienststelle für Bildung', $table->rows[1]->cells[0]->text, 'a function word is no rest of a word');
        self::assertSame('2014-116/2 016-246', $table->rows[2]->cells[0]->text, 'the first line has room left');
    }

    /**
     * @param list<LayoutLine>                                 $lines
     * @param list<array{float, int}>                          $rowRules height and first column of each rule
     * @param array<int, list<array{float, float}>>            $borders  where the border right of a column is not drawn
     *                                                                   from top to bottom, its stretches
     */
    private function detect(array $lines, array $rowRules, array $borders = []): StructureDraft
    {
        $items = array_map(static fn(LayoutLine $line): FlowItem => FlowItem::ofLine($line, 0, LayoutBuilder::PAGE_HEIGHT), $lines);

        return $this->stage()->apply(new StructureDraft($items, [], columnRegions: [[$this->region($rowRules, $borders)]]));
    }

    /**
     * @param list<LayoutLine>                      $lines
     * @param list<array{float, int}>               $rowRules
     * @param array<int, list<array{float, float}>> $borders
     */
    private function detectOne(array $lines, array $rowRules, array $borders = []): TextBlock
    {
        $result = $this->detect($lines, $rowRules, $borders);
        self::assertCount(1, $result->items);
        $block = $result->items[0]->block;
        self::assertNotNull($block);

        return $block;
    }

    private function firstTable(StructureDraft $draft): TextBlock
    {
        return $draft->items[0]->block ?? throw new \LogicException('The first item is a table.');
    }

    private function totalLine(float $top): LayoutLine
    {
        return LayoutBuilder::lineWithRuns([['Total', 10.0, 90.0, true], ['8.0', 310.0, 390.0, true], ['10.0', 510.0, 590.0, true]], $top);
    }

    /**
     * A table of two rows (lines at 100 and 130, region down to 140) and a box of its own below it with the given lines.
     *
     * @param list<LayoutLine> $boxLines
     * @param list<FlowItem>   $between  items in the flow between the table and the box
     */
    private function detectWithBox(array $boxLines, array $between = [], float $boxTop = 150.0, float $boxBottom = 175.0, ?Region $regionBetween = null, float $tableBottom = 145.0): StructureDraft
    {
        $lines = [
            LayoutBuilder::lineWithRuns([$this->in(0, 'Aufwand'), $this->in(3, '3.0'), $this->in(5, '4.0')], 100.0),
            LayoutBuilder::lineWithRuns([$this->in(0, 'Ertrag'), $this->in(3, '5.0'), $this->in(5, '6.0')], 130.0),
        ];
        $toItem = static fn(LayoutLine $line): FlowItem => FlowItem::ofLine($line, 0, LayoutBuilder::PAGE_HEIGHT);
        $items = [...array_map($toItem, $lines), ...$between, ...array_map($toItem, $boxLines)];
        $box = new Region($boxTop, $boxBottom, [['left' => 0.0, 'right' => 1300.0]], RegionKind::AmountGrid, 0, 1, isRuledGrid: true, amountGrid: new AmountGrid([['left' => 0.0, 'right' => 1300.0]], [['height' => $boxTop + 5.0, 'firstColumn' => 0], ['height' => $boxBottom - 5.0, 'firstColumn' => 0]], []));
        $regions = [$this->region([[115.0, 0], [145.0, 0]], [], bottom: $tableBottom), ...($regionBetween === null ? [] : [$regionBetween]), $box];

        return $this->stage()->apply(new StructureDraft($items, [], columnRegions: [$regions]));
    }

    /**
     * @param list<array{float, int}>               $rowRules
     * @param array<int, list<array{float, float}>> $borders
     */
    private function region(array $rowRules, array $borders, float $bottom = 400.0): Region
    {
        $columns = array_map(static fn(int $column): array => ['left' => 100.0 * $column, 'right' => 100.0 * $column + 100.0], range(0, self::COLUMNS - 1));
        $allBorders = array_map(static fn(int $column): array => $borders[$column] ?? [[0.0, 1000.0]], range(0, self::COLUMNS - 2));
        $rules = array_map(static fn(array $rule): array => ['height' => $rule[0], 'firstColumn' => $rule[1]], $rowRules);

        return new Region(90.0, $bottom, $columns, RegionKind::AmountGrid, 0, 1, isRuledGrid: true, amountGrid: new AmountGrid($columns, $rules, $allBorders));
    }

    private function stage(): AmountGridTableDetector
    {
        return new AmountGridTableDetector(new AmountGridRows(new AmountText(), new LineJoiner()));
    }

    /**
     * @return list<string>
     */
    private function textsOf(TableRow $row): array
    {
        return array_map(static fn(TableCell $cell): string => $cell->text, $row->cells);
    }

    private function assertColspansStayInsideEmptyCells(TextBlock $table): void
    {
        foreach ($table->rows as $row) {
            foreach ($row->cells as $column => $cell) {
                for ($next = $column + 1; $next < $column + $cell->colspan; ++$next) {
                    self::assertSame('', $row->cells[$next]->text, 'a colspan covers only empty cells');
                }
            }
        }
    }
}
