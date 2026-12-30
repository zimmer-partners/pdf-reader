<?php

declare(strict_types=1);

namespace PdfReader\Tests\Unit\Structure;

use PdfReader\Document\BlockKind;
use PdfReader\Document\Document;
use PdfReader\Document\TableCell;
use PdfReader\Document\TableRow;
use PdfReader\Document\TextBlock;
use PdfReader\Layout\DrawnGrid;
use PdfReader\Layout\DrawnGridCell;
use PdfReader\Layout\LayoutRun;
use PdfReader\Layout\PdfLayout;
use PdfReader\Layout\VectorRegion;
use PdfReader\Profile\Conventions;
use PdfReader\Profile\Profile;
use PdfReader\Render\JsonRenderer;
use PdfReader\Structure\AmountText;
use PdfReader\Structure\DocumentStructurer;
use PdfReader\Structure\DrawnGridTableDetector;
use PdfReader\Structure\FlowItem;
use PdfReader\Structure\StructureDraft;
use PdfReader\Structure\VectorFigureStage;
use PdfReader\Tests\Support\DrawnPageFixture;
use PdfReader\Tests\Support\LayoutBuilder;
use PdfReader\Tests\Support\MadeUpGrid;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Real pages (tests/fixtures/SOURCES.md) through the stage alone and through the standard profile.
 */
final class DrawnGridTableDetectorTest extends TestCase
{
    public function testTheVoteTableIsOneTableInTheStandardProfile(): void
    {
        // The layout finds the table on page 14, but takes the one of page 15 for a part of it that does not fit.
        $layout = DrawnPageFixture::layout('ag-zofingen-er', 14, 15);
        $tables = $this->tablesOf($this->structure($layout), 2);

        self::assertCount(1, $tables);
        self::assertCount(28, $tables[0]->rows);
        self::assertSame(['Hottiger', 'Tobias', 'FDP', 'X', '', ''], array_map(static fn(TableCell $cell): string => $cell->text, $tables[0]->rows[5]->cells));
        self::assertSame([], $this->tablesOf($this->structure($layout->withDrawnGrids([])), 2));
    }

    public function testATableInAQuoteIsAPartOfIt(): void
    {
        $blocks = array_filter($this->structure(DrawnPageFixture::layout('gr-26.5305.02', 1))->blocks, static fn(TextBlock $block): bool => $block->quoted);

        self::assertSame([BlockKind::Paragraph, BlockKind::Table, BlockKind::Paragraph], array_column($blocks, 'kind'));
        self::assertSame([7, 8, 9], array_keys($blocks), 'nothing stands between them');
    }

    public function testATableInAQuoteStaysAPartOfItInTheRawData(): void
    {
        $document = $this->structure(DrawnPageFixture::layout('gr-26.5305.02', 1));
        $restored = Document::fromArray(json_decode(new JsonRenderer()->renderDocument($document), true, 512, JSON_THROW_ON_ERROR));

        self::assertTrue($this->tablesOf($document, 1)[0]->quoted);
        self::assertEquals($document, $restored);
    }

    public function testATableWithOneQuotedLineIsNoPartOfAQuote(): void
    {
        $draft = DrawnPageFixture::draft('ag-zofingen-er', 15);
        $rows = array_keys(array_filter($draft->items, static fn(FlowItem $item): bool => str_starts_with($item->line->text ?? '', 'Hottiger')));
        $items = array_map(static fn(FlowItem $item, int $position): FlowItem => in_array($position, $rows, true) ? $item->asQuoted() : $item, $draft->items, array_keys($draft->items));

        self::assertNotSame([], $rows);
        self::assertFalse($this->tablesOfDraft($this->detect($draft->withItems($items)))[0]->quoted);
    }

    public function testCellsDrawnApartAreOneTable(): void
    {
        $draft = DrawnPageFixture::draft('gr-26.1326.01', 29);
        $result = $this->detect($draft);
        $table = $this->tablesOfDraft($result)[0];

        self::assertSame([10, 8], [count($table->rows), count($table->rows[0]->cells)]);
        self::assertSame(['VB3', '15', '12-14', '14.1', '14.1'], array_map(static fn(int $column): string => $table->rows[3]->cells[$column]->text, [0, 4, 5, 6, 7]));
        self::assertSame($this->lettersOf($draft), $this->lettersOf($result), 'nothing is lost and nothing stands twice');
    }

    public function testGridsSideBySideAreTablesOfTheirOwnFromLeftToRightAndTheTextBetweenThemStays(): void
    {
        $draft = DrawnPageFixture::draft('jorf-20230930-p000', 121);
        $result = $this->detect($draft);

        self::assertSame([[10, 4], [6, 2], [2, 3], [2, 2]], array_map(
            static fn(TextBlock $table): array => [count($table->rows), count($table->rows[0]->cells)],
            array_values(array_filter(array_column($result->items, 'block'))),
        ));
        self::assertContains('X N X', $this->textsOfLines($result));
        self::assertSame($this->lettersOf($draft), $this->lettersOf($result), 'nothing is lost and nothing stands twice');
    }

    /**
     * @return iterable<string, array{string, int, list<string>}> a page and a row of one of its tables
     */
    public static function provideCellsWithABoxInThem(): iterable
    {
        yield 'a field in the corner of a column' => ['de-kindergeld-form', 2, [
            "Antrag angenommen\n(Datum/ Namenszeichen des Antragsannehmers)",
            "Ich bestätige die Richtigkeit der Änderung/Ergänzung zu den\nFragen\n(Unterschrift des Antragstellers / der Antragstellerin)",
            "Statistik\nDatum / NZ\nAntrag\n• erfasst\n• erledigt",
            "Vorgang in coLei KG\nDatum / NZ\nZu 1: nein\nKG-Nr.\nZu 2: nein\nKG-Nr.\nZu 4: nein\nKG-Nr.\nStammdaten erfasst",
        ]];
    }

    public function testTheRaisedNumberOfAClauseThatTouchesTheCellBeforeIsInItsOwnCell(): void
    {
        $table = $this->tablesOf($this->structure(DrawnPageFixture::layout('gr-23.5237.03', 13)), 1)[1];
        $clause = "§ 5e (neu)\nBereich Innovation\n1 Im Bereich Innovation können Beiträge gemäss § 5d geleistet werden:";

        self::assertSame([$clause, $clause], array_map(static fn(TableCell $cell): string => $cell->text, $table->rows[1]->cells));
    }


    /**
     * @param list<string> $expected
     */
    #[DataProvider('provideCellsWithABoxInThem')]
    public function testTheTextOfACellWithABoxInItIsInTheTable(string $document, int $page, array $expected): void
    {
        $draft = DrawnPageFixture::draft($document, $page);
        $result = $this->detect($draft);
        $rows = array_map(static fn(TableRow $row): array => array_map(static fn(TableCell $cell): string => $cell->text, $row->cells), array_merge(...array_column($this->tablesOfDraft($result), 'rows')));

        self::assertContains($expected, $rows);
        self::assertSame($this->lettersOf($draft), $this->lettersOf($result));
    }

    public function testTheOrderOfTheGridsInTheDrawingDoesNotMatter(): void
    {
        $draft = DrawnPageFixture::draft('jorf-20230930-p000', 121);
        $inReverse = $this->detect($this->withGrids($draft, array_reverse($draft->drawnGrids)));

        self::assertEquals($this->detect($draft)->items, $inReverse->items);
    }

    /**
     * @return iterable<string, array{list<array{string, float, float}>, list<string>}> the grids and lines of a page in flow
     *         order (a grid by the sign it starts with, left and top), and the order after the stage
     */
    public static function provideGridsAndTheTextAroundThem(): iterable
    {
        yield 'the grid of the right text column stands higher' => [
            [['left text', 100.0, 100.0], ['#L', 100.0, 500.0], ['#R', 500.0, 100.0], ['right text', 500.0, 200.0]],
            ['left text', '#L', '#R', 'right text'],
        ];
        yield 'three grids in two text columns' => [
            [['#L1', 100.0, 100.0], ['left text', 100.0, 300.0], ['#L2', 100.0, 500.0], ['right text', 500.0, 100.0], ['#R1', 500.0, 300.0], ['more right text', 500.0, 400.0]],
            ['#L1', 'left text', '#L2', 'right text', '#R1', 'more right text'],
        ];
        yield 'grids at the same height in two text columns' => [
            [['left text', 100.0, 100.0], ['#L', 100.0, 300.0], ['more left text', 100.0, 400.0], ['right text', 500.0, 100.0], ['#R', 500.0, 300.0]],
            ['left text', '#L', 'more left text', 'right text', '#R'],
        ];
        yield 'frames with a few pixels of height in common, the left one lower' => [
            [['#R', 500.0, 100.0], ['text', 100.0, 130.0], ['#L', 100.0, 155.0]],
            ['#R', 'text', '#L'],
        ];
        yield 'three beside each other, the first line of the middle one is the lowest' => [
            [['#R', 700.0, 99.0], ['#L', 100.0, 100.0], ['#M', 400.0, 101.0], ['text', 100.0, 200.0]],
            ['#L', '#M', '#R', 'text'],
        ];
        yield 'one beside two others that stand one under the other' => [
            [['#L1', 100.0, 100.0], ['#R', 500.0, 130.0], ['#L2', 100.0, 160.0]],
            ['#L1', '#R', '#L2'],
        ];
        yield 'the first line of the right one is higher by a pixel' => [
            [['#R', 500.0, 99.0], ['#L', 100.0, 100.0], ['text', 100.0, 200.0]],
            ['#L', '#R', 'text'],
        ];
    }

    /**
     * @param list<array{string, float, float}> $page
     * @param list<string>                      $expected
     */
    #[DataProvider('provideGridsAndTheTextAroundThem')]
    public function testATableStaysWhereItsGridStandsInTheFlowOfTheText(array $page, array $expected): void
    {
        $items = [];
        $grids = [];

        foreach ($page as [$name, $left, $top]) {
            if (!str_starts_with($name, '#')) {
                $items[] = $this->lineOf([[$name, $left, $left + 180.0]], $top);

                continue;
            }

            $grids[] = MadeUpGrid::of([$left, $left + 100.0, $left + 200.0], [$top, $top + 30.0, $top + 60.0]);
            $items[] = $this->lineOf([[$name, $left + 5.0, $left + 60.0], ['b', $left + 105.0, $left + 160.0]], $top + 8.0);
            $items[] = $this->lineOf([['c', $left + 5.0, $left + 60.0], ['d', $left + 105.0, $left + 160.0]], $top + 38.0);
        }

        $result = $this->detect(new StructureDraft($items, [], regionsJudgedAsGraphics: [], drawnGrids: $grids));

        self::assertSame($expected, array_map(static fn(FlowItem $item): string => $item->line->text ?? $item->block->rows[0]->cells[0]->text ?? '', $result->items));
    }

    public function testTheTableStandsAtThePlaceOfItsFirstLineWithTheBoxOfTheGrid(): void
    {
        $draft = DrawnPageFixture::draft('bt-drs-19-25160', 8);
        $items = $this->detect($draft)->items;
        $position = array_find_key($items, static fn(FlowItem $item): bool => $item->block !== null);
        $grid = $draft->drawnGrids[0];

        self::assertIsInt($position);
        self::assertStringStartsWith('(Steuermehr-/-mindereinnahmen', $items[$position - 1]->line->text ?? '');
        self::assertStringStartsWith('1) Wirkung für einen vollen', $items[$position + 1]->line->text ?? '');
        self::assertSame([$grid->top(), $grid->left(), $grid->bottom(), $grid->right()], [$items[$position]->bounds()?->top, $items[$position]->bounds()?->left, $items[$position]->bounds()?->bottom, $items[$position]->bounds()?->right]);
    }

    public function testALineOnTheFrameStaysALine(): void
    {
        $draft = DrawnPageFixture::draft('ag-zofingen-er', 15);
        $grid = $draft->drawnGrids[0];
        $titleWithItsMiddleAt = static fn(float $middle): FlowItem => FlowItem::ofLine(LayoutBuilder::lineWithRuns([['Schlussabstimmung', $grid->left() + 20.0, $grid->left() + 150.0]], $middle - 9.0, height: 18.0), 0, $draft->items[0]->pageHeight);
        $title = $titleWithItsMiddleAt($grid->top() - 1.0);

        $result = $this->detect($draft->withItems([$title, ...$draft->items]));

        self::assertSame($title, $result->items[0]);
        self::assertCount(28, $this->tablesOfDraft($result)[0]->rows);

        $resultWithTheTitleInTheFrame = $this->detect($draft->withItems([$titleWithItsMiddleAt($grid->top() + 1.0), ...$draft->items]));
        self::assertNotContains('Schlussabstimmung', $this->textsOfLines($resultWithTheTitleInTheFrame));
    }

    public function testATextThatSticksOutOverTheFrameIsNotReadTwice(): void
    {
        // The label and the number of each row stand side by side in the second drawn column, so the text parts it in two.
        $grid = MadeUpGrid::of([100.0, 300.0, 500.0], [100.0, 130.0, 160.0, 190.0, 220.0]);
        $draft = new StructureDraft([
            $this->lineOf([['Miete', 110.0, 160.0], ['Büro', 310.0, 350.0], ['1 200', 430.0, 480.0]], 107.0),
            $this->lineOf([['Strom', 110.0, 160.0], ['Werk', 310.0, 350.0], ['300', 450.0, 480.0]], 137.0),
            $this->lineOf([['Wasser', 110.0, 170.0], ['Werk', 310.0, 350.0], ['120', 450.0, 480.0]], 167.0),
            $this->lineOf([['Total', 110.0, 160.0], ['Summe 1 620 siehe Beilage 3 der Rechnung', 310.0, 760.0]], 197.0),
        ], [], regionsJudgedAsGraphics: [], drawnGrids: [$grid]);

        $result = $this->detect($draft);
        $rows = $this->tablesOfDraft($result)[0]->rows;

        self::assertSame(['Wasser', 'Werk', '120'], array_column($rows[2]->cells, 'text'));
        self::assertSame(['Total', '', ''], array_column($rows[3]->cells, 'text'));
        self::assertSame(['', 'Summe 1 620 siehe Beilage 3 der Rechnung'], $this->textsOfLines($result), 'the text stands once, below the table');
    }

    public function testTheNoteNumbersBesideTheRowsAreTheLastColumn(): void
    {
        $draft = DrawnPageFixture::draft('bs-budget-2027', 313);
        $result = $this->detect($draft);
        [$upper, $lower] = $this->tablesOfDraft($result);

        self::assertSame(['', '', '', '1', '2', '3', ''], $this->textsOfLastColumn($upper));
        self::assertSame(['333 Sach-,immat. Anlagen Kleininvest.', '-14.6', '-15.6', '-16.5', '-0.9', '-5.6%', '-1.8', '-12.6%', '3'], array_map(static fn(TableCell $cell): string => $cell->text, $upper->rows[5]->cells));
        self::assertSame(['', '', '', '1', '', '', '', '', '', '2', '', '', ''], $this->textsOfLastColumn($lower));
        self::assertSame([8, true], [$upper->rows[0]->cells[0]->colspan, $upper->rows[0]->header], 'the title stays over the columns that it is drawn over');
        self::assertSame([], array_values(array_intersect(['1', '2', '3', '1 2 3'], $this->textsOfLines($result))));
        self::assertSame($this->lettersOf($draft), $this->lettersOf($result), 'nothing is lost and nothing stands twice');
    }

    /**
     * A grid of two rows and two columns, its first row closed by the line of the number.
     *
     * @return iterable<string, array{list<array{0: string, 1: float, 2: float, 3?: bool, 4?: bool, 5?: bool}>, list<DrawnGrid>, string}>
     */
    public static function provideNumbersBesideAGridThatStayText(): iterable
    {
        $grid = MadeUpGrid::of([100.0, 200.0, 300.0], [100.0, 130.0, 160.0]);
        $label = ['Label', 110.0, 150.0];
        $note = ['1', 306.0, 312.0, false, false, true];

        yield 'a number that the layout reader does not mark' => [[$label, ['1', 306.0, 312.0]], [$grid], '1'];
        yield 'text behind the number' => [[$label, $note, ['Text', 330.0, 380.0]], [$grid], '1 Text'];
        yield 'text before the number' => [[$label, ['Text', 310.0, 360.0], ['1', 366.0, 372.0, false, false, true]], [$grid], 'Text 1'];
        yield 'another grid between them' => [[$label, ['1', 506.0, 512.0, false, false, true]], [$grid, MadeUpGrid::of([320.0, 400.0, 500.0], [100.0, 130.0, 160.0])], '1'];
        yield 'a cell over two rows alone on the line' => [[$label, $note], [new DrawnGrid(
            0,
            [100.0, 200.0, 300.0],
            [100.0, 115.0, 130.0, 160.0],
            [new DrawnGridCell(0, 0, 2, 1, true), new DrawnGridCell(0, 1, 1, 1, true), new DrawnGridCell(1, 1, 1, 1, true), new DrawnGridCell(2, 0, 1, 1, true), new DrawnGridCell(2, 1, 1, 1, true)],
            false,
            false,
            892.0,
            LayoutBuilder::PAGE_HEIGHT,
        )], '1'];
    }

    /**
     * @param non-empty-list<array{0: string, 1: float, 2: float, 3?: bool, 4?: bool, 5?: bool}> $runs
     * @param list<DrawnGrid>                                                                     $grids
     */
    #[DataProvider('provideNumbersBesideAGridThatStayText')]
    public function testANumberBesideAGridWithoutACertainRowStaysText(array $runs, array $grids, string $rest): void
    {
        $lineBelow = $this->lineOf([['Below', 110.0, 150.0], ['5', 210.0, 220.0], ...count($grids) > 1 ? [['Left', 330.0, 380.0], ['Right', 410.0, 460.0]] : []], 137.0);
        $line = FlowItem::ofLine(LayoutBuilder::lineWithRuns($runs, 107.0), 0, LayoutBuilder::PAGE_HEIGHT);
        $result = $this->detect($this->withGrids(new StructureDraft([$line, $lineBelow], []), $grids));

        self::assertContains($rest, $this->textsOfLines($result));
        self::assertSame(['Below', '5'], array_map(static fn(TableCell $cell): string => $cell->text, $this->tablesOfDraft($result)[0]->rows[1]->cells));
    }

    public function testANumberBesideTheRightOneOfTwoGridsBelongsToIt(): void
    {
        $items = [
            FlowItem::ofLine(LayoutBuilder::lineWithRuns([['before', 40.0, 80.0], ['a', 110.0, 120.0], ['b', 210.0, 220.0], ['c', 330.0, 340.0], ['d', 410.0, 420.0], ['1', 506.0, 512.0, false, false, true]], 107.0), 0, LayoutBuilder::PAGE_HEIGHT),
            $this->lineOf([['e', 110.0, 120.0], ['f', 210.0, 220.0], ['g', 330.0, 340.0], ['h', 410.0, 420.0]], 137.0),
        ];
        $grids = [MadeUpGrid::of([100.0, 200.0, 300.0], [100.0, 130.0, 160.0]), MadeUpGrid::of([320.0, 400.0, 500.0], [100.0, 130.0, 160.0])];
        $result = $this->detect($this->withGrids(new StructureDraft($items, []), $grids));
        [$left, $right] = $this->tablesOfDraft($result);

        self::assertSame(['b', 'f'], $this->textsOfLastColumn($left));
        self::assertSame(['1', ''], $this->textsOfLastColumn($right));
        self::assertSame(['before'], array_values(array_filter($this->textsOfLines($result))));
    }

    public function testWiderGridsAboveAndBelowTakeNoNumberFromAGrid(): void
    {
        $line = LayoutBuilder::lineWithRuns([['a', 110.0, 120.0], ['b', 210.0, 220.0], ['1', 306.0, 312.0, false, false, true]], 107.0);
        $grids = array_map(static fn(float $right, float $top): DrawnGrid => MadeUpGrid::of([100.0, 200.0, $right], [$top, $top + 30.0, $top + 60.0]), [400.0, 300.0, 400.0], [20.0, 100.0, 180.0]);
        $result = $this->detect($this->withGrids(new StructureDraft([FlowItem::ofLine($line, 0, LayoutBuilder::PAGE_HEIGHT)], []), $grids));

        self::assertSame(['1'], $this->textsOfLastColumn($this->tablesOfDraft($result)[0]));
    }

    public function testAGridWhoseTextAStageBeforeTookInPartBecomesATableOfTheRest(): void
    {
        $draft = DrawnPageFixture::draft('ag-zofingen-er', 15);
        $isTaken = static fn(FlowItem $item): bool => str_starts_with($item->line->text ?? '', 'Grossenbacher');
        self::assertCount(1, array_filter($draft->items, $isTaken));

        $withoutOneRow = $draft->withItems(array_filter($draft->items, static fn(FlowItem $item): bool => !$isTaken($item)));
        $result = $this->detect($withoutOneRow);

        self::assertCount(27, $this->tablesOfDraft($result)[0]->rows);
        self::assertSame($this->lettersOf($withoutOneRow), $this->lettersOf($result));
    }

    public function testAGridInACellOfAnotherOneIsTheTextOfTheCell(): void
    {
        $draft = DrawnPageFixture::draft('gr-25.2044.01', 37);
        [$outer, $inner] = $draft->drawnGrids;
        self::assertSame([[3, 3], [6, 6]], [[count($outer->rowEdges), count($outer->columnEdges)], [count($inner->rowEdges), count($inner->columnEdges)]]);

        foreach ([[$outer, $inner], [$inner, $outer]] as $grids) {
            $tables = $this->tablesOfDraft($this->detect($this->withGrids($draft, $grids)));

            self::assertCount(1, $tables);
            self::assertCount(2, $tables[0]->rows[0]->cells);
        }

        self::assertCount(5, $this->tablesOfDraft($this->detect($this->withGrids($draft, [$inner])))[0]->rows, 'alone the inner grid is a table');
    }

    /**
     * @return iterable<string, array{string, int}>
     */
    public static function providePagesToMeasure(): iterable
    {
        yield 'one table' => ['ag-zofingen-er', 15];
        yield 'a table beside another one that is no grid' => ['arxiv-resnet', 12];
        yield 'tables side by side with text between them' => ['jorf-20230930-p000', 121];
    }

    #[DataProvider('providePagesToMeasure')]
    public function testEveryLineOfThePageStaysWholeForItsMeasures(string $document, int $page): void
    {
        $draft = DrawnPageFixture::draft($document, $page);
        $textsOf = static function (array $items): array {
            $texts = array_map(static fn(FlowItem $item): string => $item->line->text ?? '', $items);
            sort($texts);

            return $texts;
        };

        self::assertSame($textsOf($draft->items), $textsOf($this->detect($draft)->itemsBeforeTheDrawnTables()));
    }

    public function testTheRestOfALineComesAfterTheTableThatBeginsInIt(): void
    {
        $result = $this->detect(DrawnPageFixture::draft('arxiv-resnet', 12));

        self::assertContains('OverFeat [40] (ILSVRC’13) 30.0 29.9', $this->textsOfLines($result));
        self::assertNotNull($result->items[0]->block);
        self::assertSame('top-5 localization err', $result->items[1]->line?->text);
    }

    public function testTheCaptionsBelowATableStayWhole(): void
    {
        // The header cells of the table in the other column, which stays text, stand 8 and 9 px below each other.
        $texts = array_map(static fn(TextBlock $block): string => $block->text, $this->structure(DrawnPageFixture::layoutAfterALine('arxiv-resnet', 12))->blocks);

        self::assertNotEmpty(preg_grep('/^Table 13\. Localization error .* multi-scale testing\.$/u', $texts));
        self::assertNotEmpty(preg_grep('/^Table 14\. Comparisons of .* state-of-the-art methods\.$/u', $texts));
    }

    /**
     * @return iterable<string, array{string, int}>
     */
    public static function providePagesWithoutATableOfTheStage(): iterable
    {
        yield 'a chart' => ['gr-26.5190.01', 30];
        yield 'the legend of a chart' => ['gr-26.5190.01', 26];
        yield 'boxes joined by lines' => ['thinkpython', 131];
        yield 'a page with a map in a grid' => ['gr-25.0711.01', 17];
    }

    #[DataProvider('providePagesWithoutATableOfTheStage')]
    public function testAPageWithoutAGridOfTheRuleStaysAsItIs(string $document, int $page): void
    {
        $draft = DrawnPageFixture::draft($document, $page);

        self::assertSame($draft, $this->detect($draft));
    }

    public function testADraftWithoutDrawnGridsStaysAsItIs(): void
    {
        $draft = $this->withGrids(DrawnPageFixture::draft('ag-zofingen-er', 15), []);

        self::assertSame($draft, $this->detect($draft));
    }

    public function testTheDrawingOfTheGridIsTheDecorationOfItsTable(): void
    {
        $draft = DrawnPageFixture::draft('bs-budget-2027', 313);
        $grid = $draft->drawnGrids[0];
        $drawing = new VectorRegion(0, $grid->top(), $grid->left(), $grid->bottom(), $grid->right(), 40, $grid->sheetHeight);
        $detected = $this->detect($draft);

        $withTable = new VectorFigureStage()->apply($detected->withRegionsJudgedAsGraphics([$drawing]));
        $withoutTable = new VectorFigureStage()->apply($draft->withRegionsJudgedAsGraphics([$drawing]));

        self::assertSame($detected->items, $withTable->items, 'the table stays and there is no hint');
        self::assertSame([], $withTable->graphicsWithoutText);
        self::assertContains(BlockKind::GraphicHint, array_map(static fn(FlowItem $item): ?BlockKind => $item->block?->kind, $withoutTable->items));
    }

    /**
     * With a line before the text, which is taken out again: a grid with the first line of a document is no table.
     */
    private function detect(StructureDraft $draft): StructureDraft
    {
        $before = FlowItem::ofLine(LayoutBuilder::lineWithRuns([['Vorwort', 100.0, 160.0]], 1.0), 0, $draft->items[0]->pageHeight ?? LayoutBuilder::PAGE_HEIGHT);
        $draftAfterALine = $draft->withItems([$before, ...$draft->items]);
        $result = new DrawnGridTableDetector(new AmountText(new Conventions()))->apply($draftAfterALine);

        return $result === $draftAfterALine ? $draft : $result->withItems(array_slice($result->items, 1));
    }

    private function structure(PdfLayout $layout): Document
    {
        return DocumentStructurer::forProfile(Profile::standard())->structure($layout);
    }

    /**
     * @param non-empty-list<array{string, float, float}> $runs
     */
    private function lineOf(array $runs, float $top): FlowItem
    {
        return FlowItem::ofLine(LayoutBuilder::lineWithRuns($runs, $top), 0, LayoutBuilder::PAGE_HEIGHT);
    }

    /**
     * @param list<DrawnGrid> $grids
     */
    private function withGrids(StructureDraft $draft, array $grids): StructureDraft
    {
        return new StructureDraft($draft->items, [], regionsJudgedAsGraphics: [], drawnGrids: $grids);
    }

    /**
     * @return list<TextBlock>
     */
    private function tablesOf(Document $document, int $page): array
    {
        return array_values(array_filter($document->blocks, static fn(TextBlock $block): bool => $block->kind === BlockKind::Table && $block->pdfPage === $page));
    }

    /**
     * @return non-empty-list<TextBlock>
     */
    private function tablesOfDraft(StructureDraft $draft): array
    {
        $tables = array_values(array_filter(array_column($draft->items, 'block')));

        return $tables === [] ? throw new \LogicException('no table found') : $tables;
    }

    /**
     * @return list<string>
     */
    private function textsOfLastColumn(TextBlock $table): array
    {
        return array_map(static fn(TableRow $row): string => $row->cells[count($row->cells) - 1]->text, $table->rows);
    }

    /**
     * @return list<string>
     */
    private function textsOfLines(StructureDraft $draft): array
    {
        return array_values(array_map(static fn(FlowItem $item): string => $item->line->text ?? '', $draft->items));
    }

    /**
     * @return array<string, int> how often each letter, digit or sign stands in the lines and tables, without the hyphens
     */
    private function lettersOf(StructureDraft $draft): array
    {
        $textOfTable = static fn(TextBlock $table): string => implode('', array_merge(...array_map(static fn(TableRow $row): array => array_map(static fn(TableCell $cell): string => $cell->text, $row->cells), $table->rows)));
        $texts = array_map(static fn(FlowItem $item): string => $item->line->text ?? ($item->block === null ? '' : $textOfTable($item->block)), $draft->items);
        $letters = array_count_values(mb_str_split((string) preg_replace('/[\s\p{Co}•\x{00AD}-]+/u', '', implode('', $texts))));
        ksort($letters);

        return $letters;
    }
}
