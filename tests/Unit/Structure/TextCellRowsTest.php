<?php

declare(strict_types=1);

namespace PdfReader\Tests\Unit\Structure;

use PdfReader\Document\TableCell;
use PdfReader\Layout\LayoutLine;
use PdfReader\Layout\LayoutRun;
use PdfReader\Layout\PopplerXmlLayoutReader;
use PdfReader\Layout\Region;
use PdfReader\Layout\RegionKind;
use PdfReader\Structure\LineJoiner;
use PdfReader\Structure\TextCellRows;
use PdfReader\Tests\Support\LayoutBuilder;
use PHPUnit\Framework\TestCase;

/**
 * The rows and cells of the text cell regions of the real pages of the synopsis 23.5237.03 (tests/fixtures/layout/columns)
 * and of small made up regions for the rules that no page shows.
 */
final class TextCellRowsTest extends TestCase
{
    private TextCellRows $rows;

    protected function setUp(): void
    {
        $this->rows = new TextCellRows(new LineJoiner());
    }

    public function testTheRowsOfTheTwoColumnsOfPage25StartWhereAParagraphStartsInAnyColumn(): void
    {
        $rows = $this->rows->cutLinesIntoRowsOfCells(...$this->textCellRegionOf('gr-23.5237.03-synopse-p25'));

        self::assertSame([
            'Geltendes Recht | Version Ratschlag =',
            '1 Der Reingewinn | -',
            '2 Der Reingewinn | -',
            '3 Wird der | 3 Wird der',
            '4 Wird der | 4 Wird der',
            '- | 4bis Wurde der',
            '5 Für die | -',
            '6 Der Regierungsrat | -',
        ], $this->describe($rows, 3, 'p25'));
    }

    public function testACellJoinsItsLinesAndTheLinesOfAHyphenatedWordGrowTogether(): void
    {
        $rows = $this->rows->cutLinesIntoRowsOfCells(...$this->textCellRegionOf('gr-23.5237.03-synopse-p25'));

        self::assertNotNull($rows);
        self::assertStringStartsWith('1 Der Reingewinn aus Patenten', $rows[1][0]->text);
        self::assertStringNotContainsString("\n", $rows[1][0]->text);
        self::assertStringContainsString('erpflichtigen Person im Verh', $rows[1][0]->text);
    }

    public function testTheLeftColumnOfPage36StaysEmptyAndTheTitleRowIsTheFirstRow(): void
    {
        $rows = $this->rows->cutLinesIntoRowsOfCells(...$this->textCellRegionOf('gr-23.5237.03-synopse-p36'));

        self::assertSame([
            'Geltendes Recht | Version Ratschlag | Antrag der WAK',
            '- | 1 Der Kanton | 1 Der Kanton',
            '- | 2 Handelt es | 2 Handelt es',
            '- | 3 Der Regierungsrat | unverändert',
            '- | § 5e Bereich | unverändert',
            '- | 1 Im Bereich | -',
            '- | a) an Personalaufwendungen | a) an Personalaufwendungen',
            '- | b) an Abschreibungen | b) an Abschreibungen',
        ], $this->describe($rows, 3, 'p36'));
    }

    public function testASubitemInOneColumnBelowAGapBelongsToTheCellAboveItAsAParagraphOfItsOwn(): void
    {
        $rows = $this->rows->cutLinesIntoRowsOfCells(...$this->textCellRegionOf('gr-23.5237.03-synopse-p37'));

        self::assertNotNull($rows);
        self::assertCount(7, $rows);
        $cell = $rows[5][2];
        $paragraphs = explode("\n", $cell->text);
        self::assertCount(3, $paragraphs);
        self::assertStringStartsWith('2 Bei der Förderung', $paragraphs[0]);
        self::assertStringStartsWith('a) Arbeitnehmenden', $paragraphs[1]);
        self::assertStringStartsWith('b) und die', $paragraphs[2]);
        self::assertSame(['-', '-', '3 Der Beitrag'], $this->describeRow($rows[6], 3));
        self::assertSame(['-', '-', 'c) an Aufwendungen'], $this->describeRow($rows[1], 3));
    }

    public function testALineThatACentredCellShiftsUpStaysInItsParagraph(): void
    {
        // Page 34: "unverändert" is set 9 pixels above the second line of the paragraph next to it, whose line then lies 26 pixels from the third.
        $rows = $this->rows->cutLinesIntoRowsOfCells(...$this->textCellRegionOf('gr-23.5237.03-synopse-p34'));

        self::assertNotNull($rows);
        self::assertCount(6, $rows);
        self::assertStringContainsString('regionalen und lokalen Gemeinwesen', $rows[2][1]->text);
        self::assertSame('unverändert', $rows[2][2]->text);
    }

    public function testTheBoldTitleLineIsARowOfItsOwnWhenTheGapBelowItIsSmaller(): void
    {
        // Page 11: the titles stand 29 pixels above the first row, where the line pitch is 19 and the gap of the rows 38.
        $rows = $this->rows->cutLinesIntoRowsOfCells(...$this->textCellRegionOf('gr-23.5237.03-synopse-p11'));

        self::assertNotNull($rows);
        self::assertSame(['Vorschlag Ratschlag', 'Vorschlag WAK'], $this->describeRow($rows[0], 2));
        self::assertStringStartsWith('Ein Fonds für Innovation', $rows[1][0]->text);
    }

    public function testTheSubitemsOfAListThatThePageStartsWithGoOnOneCell(): void
    {
        // Page 26: a) to e) in the left column, the right column is empty; the list goes on the sentence "insbesondere:" of the page before.
        $rows = $this->rows->cutLinesIntoRowsOfCells(...$this->textCellRegionOf('gr-23.5237.03-synopse-p26'));

        self::assertNotNull($rows);
        self::assertSame(['a) zur Berechnung', 'b) zur Anwendung', 'c) zu den', 'd) zum Beginn', 'e) zur Behandlung'], array_map(static fn(string $paragraph): string => implode(' ', array_slice(explode(' ', $paragraph), 0, 3)), explode("\n", $rows[1][0]->text)));
    }

    public function testATitleLineAboveTheBandNamesTheColumnThatTheBandLacks(): void
    {
        [$lines, $lefts] = $this->textCellRegionOf('gr-23.5237.03-synopse-p39');
        $title = $this->lineAt('gr-23.5237.03-synopse-p39', 133.0);

        self::assertCount(2, $lefts);
        $withTitle = $this->rows->columnsNamedByTitle($title, $lefts);
        self::assertSame([94.0, 465.0, 836.0], $withTitle);

        $rows = $this->rows->cutLinesIntoRowsOfCells([$title, ...$lines], $withTitle);

        self::assertSame(
            ['Geltendes Recht', 'Version Ratschlag', 'Antrag der WAK'],
            $this->describeRow($rows[0] ?? [], 3),
        );
        self::assertCount(3, $rows[1] ?? []);
        self::assertSame(['-', '-', '-', '-', '-', '-'], array_map(static fn(array $row): string => $row[0]->text === '' ? '-' : $row[0]->text, array_slice($rows, 1)));
    }

    public function testATitleLineThatDoesNotStartAtTheEdgesOfTheColumnsNamesNoColumn(): void
    {
        $title = LayoutBuilder::lineWithRuns([['Ein Absatz', 100.0, 300.0]], 80.0);

        self::assertNull($this->rows->columnsNamedByTitle($title, [100.0, 400.0]));
    }

    public function testATitleLineWithoutARunAtAnEdgeOfTheRegionNamesNoColumn(): void
    {
        $title = LayoutBuilder::lineWithRuns([['Links', 40.0, 90.0], ['Mitte', 101.0, 190.0]], 80.0);

        self::assertNull($this->rows->columnsNamedByTitle($title, [100.0, 400.0]));
    }

    public function testALabelAndValueFormWithABulletListInACellIsRefused(): void
    {
        // 26.0645.01, page 28: the value of "Umschreibung des Produkts:" is a list of bullets, which no cell can hold.
        self::assertNull($this->rows->cutLinesIntoRowsOfCells(...$this->textCellRegionOf('gr-26.0645.01-p28')));
    }

    public function testARunLeftOfTheFirstColumnRefusesTheRegion(): void
    {
        $lines = [
            $this->twoColumnLine(['A', 100.0], ['B', 400.0], 100.0),
            $this->twoColumnLine(['C', 60.0], ['D', 400.0], 150.0),
        ];

        self::assertNull($this->rows->cutLinesIntoRowsOfCells($lines, [100.0, 400.0]));
    }

    public function testARunThatSpansTheGutterRefusesTheRegion(): void
    {
        $spanning = LayoutBuilder::lineWithRuns([['Ein Titel über beide Spalten', 100.0, 600.0]], 150.0);
        $lines = [$this->twoColumnLine(['A', 100.0], ['B', 400.0], 100.0), $spanning];

        self::assertNull($this->rows->cutLinesIntoRowsOfCells($lines, [100.0, 400.0]));
    }

    public function testColumnsThatLieCloserThanAParagraphNeedsAreNoTextCells(): void
    {
        // 26.0939.01, page 28: the 11 columns of a table of stops are 70 pixels apart.
        $lines = [];
        foreach ([100.0, 117.0, 170.0, 187.0, 240.0, 257.0] as $top) {
            $lines[] = LayoutBuilder::lineWithRuns([['Hoch', 100.0, 140.0], ['Mittel', 170.0, 210.0], ['Tram', 240.0, 280.0]], $top);
        }

        self::assertNull($this->rows->cutLinesIntoRowsOfCells($lines, [100.0, 170.0, 240.0]));
    }

    public function testFewerThanTwoRowsAreRefused(): void
    {
        $lines = [$this->twoColumnLine(['A', 100.0], ['B', 400.0], 100.0), $this->twoColumnLine(['C', 100.0], ['D', 400.0], 117.0)];

        self::assertNull($this->rows->cutLinesIntoRowsOfCells($lines, [100.0, 400.0]));
    }

    public function testARegionWhoseRowsMostlyHaveTextInTheSameSingleColumnIsRefused(): void
    {
        $lines = [$this->twoColumnLine(['A1', 100.0], ['B1', 400.0], 100.0), $this->twoColumnLine(['A2', 100.0], ['B2', 400.0], 150.0)];
        foreach (range(1, 9) as $number) {
            $lines[] = LayoutBuilder::lineWithRuns([['Absatz ' . $number, 100.0, 180.0]], 150.0 + 50.0 * $number);
        }

        self::assertNull($this->rows->cutLinesIntoRowsOfCells($lines, [100.0, 400.0]));
    }

    public function testADrawnRuleEndsARowWithoutAGap(): void
    {
        $lines = [$this->twoColumnLine(['A', 100.0], ['B', 400.0], 100.0), $this->twoColumnLine(['C', 100.0], ['D', 400.0], 117.0)];

        $rows = $this->rows->cutLinesIntoRowsOfCells($lines, [100.0, 400.0], [115.0]);

        self::assertNotNull($rows);
        self::assertSame(['A', 'C'], [$rows[0][0]->text, $rows[1][0]->text]);
    }

    public function testADrawnGridKeepsBulletListsAsParagraphsOfTheirCellAndRowsInOneColumn(): void
    {
        $lines = [
            $this->twoColumnLine(['Herausforderungen', 100.0], ['Handlungsbedarf', 400.0], 100.0),
            $this->twoColumnLine(["\u{F0B7} Die Flotte", 100.0], ['• Die Prozesse', 400.0], 130.0),
            LayoutBuilder::lineWithRuns([['• Teilweise', 100.0, 180.0]], 147.0),
        ];
        $boundaries = [115.0];

        $rows = $this->rows->cutLinesIntoRowsOfCells($lines, [100.0, 400.0], $boundaries, isRuledGrid: true);

        self::assertNotNull($rows);
        self::assertCount(2, $rows);
        self::assertSame("• Die Flotte\n• Teilweise", $rows[1][0]->text);
        self::assertNull($this->rows->cutLinesIntoRowsOfCells($lines, [100.0, 400.0], $boundaries), 'without a grid a bullet list is refused');
        self::assertSame('• Die Prozesse', $rows[1][1]->text);
    }

    /**
     * bs-fkom-budget-2027, page 9, sets "– 5.5" with a space after the sign.
     */
    public function testADashBeforeANumberInACellIsItsSignAndStartsNoParagraph(): void
    {
        $lines = [
            $this->twoColumnLine(['– 5.5', 100.0], ['Veränderung zum Vorjahr', 400.0], 100.0),
            LayoutBuilder::lineWithRuns([['– 1.7 %', 400.0, 480.0]], 117.0),
        ];

        $rows = $this->rows->cutLinesIntoRowsOfCells($lines, [100.0, 400.0], isRuledGrid: true);

        self::assertSame(['– 5.5', 'Veränderung zum Vorjahr – 1.7 %'], array_column($rows[0] ?? [], 'text'));
    }

    public function testADashBeforeWordsAndADotBeforeANumberAreBulletsInACell(): void
    {
        $lines = [
            $this->twoColumnLine(['– Die Flotte', 100.0], ['• 2030', 400.0], 100.0),
            $this->twoColumnLine(['– Die Ladestationen', 100.0], ['• 2035', 400.0], 117.0),
        ];

        $rows = $this->rows->cutLinesIntoRowsOfCells($lines, [100.0, 400.0], isRuledGrid: true);

        self::assertSame(["• Die Flotte\n• Die Ladestationen", "• 2030\n• 2035"], array_column($rows[0] ?? [], 'text'));
    }

    public function testDashesAloneAreNoBulletInACellOfADrawnGrid(): void
    {
        // 390615, page 8: no amount in the column "Bisheriger Betriebsbeitrag".
        foreach (['- - -' => '- - -', '– –' => '– –', '- - Total' => '• - Total'] as $line => $text) {
            $cellLine = ['top' => 100.0, 'height' => 12.0, 'runs' => [new LayoutRun($line, 400.0, 460.0)]];

            self::assertSame($text, $this->rows->buildCell([$cellLine], 17.0, isInADrawnGrid: true)->text);
        }
    }

    public function testTheOtherReadersOfCellsReadDashesAsBefore(): void
    {
        $lines = [
            $this->twoColumnLine(['Sozialhilfe', 100.0], ['12.5', 400.0], 100.0),
            $this->twoColumnLine(['Tagesstrukturen', 100.0], ['- -', 400.0], 150.0),
            $this->twoColumnLine(['Betreuung', 100.0], ['7.1', 400.0], 200.0),
        ];

        self::assertNull($this->rows->cutLinesIntoRowsOfCells($lines, [100.0, 400.0], [130.0, 180.0]), 'a region without a grid may hold a list');
        self::assertSame('• -', $this->rows->cutLinesIntoRowsOfCells($lines, [100.0, 400.0], [130.0, 180.0], isRuledGrid: true)[1][1]->text ?? null);
    }

    public function testSignedNumbersAreNoBulletListThatRefusesARegionWithoutAGrid(): void
    {
        $linesWithCellsOnTheLeft = fn(string $first, string $second): array => [
            $this->twoColumnLine([$first, 100.0], ['Sozialhilfe', 400.0], 100.0),
            $this->twoColumnLine([$second, 100.0], ['Tagesstrukturen', 400.0], 150.0),
        ];

        self::assertCount(2, $this->rows->cutLinesIntoRowsOfCells($linesWithCellsOnTheLeft('– 5.5', '– 5.1'), [100.0, 400.0], [130.0]) ?? []);
        self::assertNull($this->rows->cutLinesIntoRowsOfCells($linesWithCellsOnTheLeft('– Leistungen', '– Betreuung'), [100.0, 400.0], [130.0]));
    }

    public function testADrawnGridOfAmountsWithNarrowColumnsIsStillRefused(): void
    {
        $lines = [];
        foreach ([100.0, 130.0, 160.0] as $top) {
            $lines[] = LayoutBuilder::lineWithRuns([['Total', 100.0, 140.0], ["1'234", 170.0, 210.0]], $top);
        }

        self::assertNull($this->rows->cutLinesIntoRowsOfCells($lines, [100.0, 170.0], [115.0, 145.0], isRuledGrid: true));
    }

    public function testADrawnGridOfTextWithNarrowColumnsIsReadUnlessItIsOneRowOfColumnTitles(): void
    {
        $lines = [];
        foreach ([100.0, 130.0, 160.0] as $top) {
            $lines[] = LayoutBuilder::lineWithRuns([['Hoch', 100.0, 140.0], ['Mittel', 170.0, 210.0]], $top);
        }

        self::assertCount(3, $this->rows->cutLinesIntoRowsOfCells($lines, [100.0, 170.0], [115.0, 145.0], isRuledGrid: true) ?? []);
        self::assertNull($this->rows->cutLinesIntoRowsOfCells([$lines[0]], [100.0, 170.0], [90.0, 115.0], isRuledGrid: true));
    }

    public function testALineThatEndsInAHyphenIsJoinedWithTheNextLineOfItsCell(): void
    {
        $lines = [
            $this->twoColumnLine(['Die Verwal-', 100.0], ['Rechts', 400.0], 100.0),
            LayoutBuilder::lineWithRuns([['tung ist da.', 100.0, 180.0]], 117.5),
            $this->twoColumnLine(['Zweiter Absatz', 100.0], ['Zweiter Absatz rechts', 400.0], 170.0),
            $this->twoColumnLine(['Dritter', 100.0], ['Dritter rechts', 400.0], 222.0),
        ];

        $rows = $this->rows->cutLinesIntoRowsOfCells($lines, [100.0, 400.0]);

        self::assertNotNull($rows);
        self::assertSame('Die Verwaltung ist da.', $rows[0][0]->text);
    }

    public function testACellIsBoldOnlyWhenAllItsRunsAreBold(): void
    {
        [$lines, $lefts] = $this->textCellRegionOf('gr-23.5237.03-synopse-p36');
        $rows = $this->rows->cutLinesIntoRowsOfCells($lines, $lefts);

        self::assertNotNull($rows);
        self::assertTrue($rows[0][1]->bold);
        self::assertFalse($rows[1][1]->bold);
    }

    /**
     * @return array{0: list<LayoutLine>, 1: non-empty-list<float>} the lines of the first text cell region of the page and the left edges of its columns
     */
    private function textCellRegionOf(string $name): array
    {
        $layout = new PopplerXmlLayoutReader()->read($this->fixture($name));
        $region = $this->findTextCells($layout->columnRegions[0]);
        $lines = array_values(array_filter(
            $layout->pages[0]->lines,
            static fn(LayoutLine $line): bool => $line->top >= $region->top - 1.0 && $line->top <= $region->bottom,
        ));

        return [$lines, array_map(static fn(array $column): float => $column['left'], $region->columns)];
    }

    /**
     * @param list<Region> $regions
     */
    private function findTextCells(array $regions): Region
    {
        foreach ($regions as $region) {
            if ($region->kind === RegionKind::TextCells) {
                return $region;
            }
        }

        throw new \RuntimeException('The page has no text cell region.');
    }

    /**
     * 24.1692.01, page 21: a section sign of a symbol font makes a line of the box taller and its top higher.
     */
    public function testATallerLineMakesNoGapBelowIt(): void
    {
        $lines = [];

        foreach ([100.0, 119.0, 138.0, 157.0, 186.0] as $top) {
            $lines[] = LayoutBuilder::lineWithRuns([['Links', 100.0, 180.0], ['Rechts', 400.0, 480.0]], $top, height: $top === 157.0 ? 24.0 : 15.0);
        }

        $rows = $this->rows->cutLinesIntoRowsOfCells($lines, [100.0, 400.0], [], true);

        self::assertCount(1, $rows ?? []);
    }

    /**
     * 24.1692.01, page 21: the lines of the right column of a box stand 9 pixels above those of the left one.
     */
    public function testTheLinePitchIsTheOneOfTheLinesOfAColumn(): void
    {
        $lines = [];

        foreach ([['Rechts', 400.0, 91.0], ['Links', 100.0, 100.0], ['Rechts', 400.0, 110.0], ['Links', 100.0, 119.0], ['Links', 100.0, 138.0], ['Links', 100.0, 157.0]] as [$text, $left, $top]) {
            $lines[] = LayoutBuilder::lineWithRuns([[$text, $left, $left + 80.0]], $top);
        }

        $rows = $this->rows->cutLinesIntoRowsOfCells($lines, [100.0, 400.0], [], true);

        self::assertCount(1, $rows ?? []);
    }

    private function lineAt(string $name, float $top): LayoutLine
    {
        $layout = new PopplerXmlLayoutReader()->read($this->fixture($name));

        foreach ($layout->pages[0]->lines as $line) {
            if (abs($line->top - $top) < 1.0) {
                return $line;
            }
        }

        throw new \RuntimeException('No line at ' . $top);
    }

    private function fixture(string $name): string
    {
        return (string) file_get_contents(__DIR__ . '/../../fixtures/layout/columns/' . $name . '.xml');
    }

    /**
     * @param array{0: string, 1: float} $left
     * @param array{0: string, 1: float} $right
     */
    private function twoColumnLine(array $left, array $right, float $top): LayoutLine
    {
        return LayoutBuilder::lineWithRuns([
            [$left[0], $left[1], $left[1] + 80.0],
            [$right[0], $right[1], $right[1] + 80.0],
        ], $top);
    }

    /**
     * @param ?list<list<TableCell>> $rows
     *
     * @return list<string> one entry per row: the first words of the cells separated by " | ", "-" for an empty cell
     */
    private function describe(?array $rows, int $words, string $page): array
    {
        self::assertNotNull($rows, 'The region of ' . $page . ' is refused.');

        return array_map(fn(array $row): string => implode(' | ', $this->describeRow($row, $words)), $rows);
    }

    /**
     * @param list<TableCell> $row
     *
     * @return list<string>
     */
    private function describeRow(array $row, int $words): array
    {
        return array_map(
            static fn(TableCell $cell): string => $cell->text === '' ? '-' : implode(' ', array_slice(explode(' ', str_replace("\n", ' ', $cell->text)), 0, $words)),
            $row,
        );
    }
}
