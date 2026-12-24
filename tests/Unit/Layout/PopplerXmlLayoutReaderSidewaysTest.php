<?php

declare(strict_types=1);

namespace PdfReader\Tests\Unit\Layout;

use PdfReader\Completeness\RemovalReason;
use PdfReader\Completeness\RemovedText;
use PdfReader\Document\BlockKind;
use PdfReader\Document\TableCell;
use PdfReader\Document\TableRow;
use PdfReader\Document\TextBlock;
use PdfReader\Layout\DrawnPage;
use PdfReader\Layout\LayoutLine;
use PdfReader\Layout\LayoutPage;
use PdfReader\Layout\LayoutRun;
use PdfReader\Layout\PageFragments;
use PdfReader\Layout\PageRules;
use PdfReader\Layout\PageTurn;
use PdfReader\Layout\PageWordBoxes;
use PdfReader\Layout\PdfLayout;
use PdfReader\Layout\PopplerXmlLayoutReader;
use PdfReader\Layout\Region;
use PdfReader\Layout\RegionKind;
use PdfReader\Layout\RotatedWord;
use PdfReader\Layout\RuledLine;
use PdfReader\Layout\RulesShortfall;
use PdfReader\Layout\SheetTurner;
use PdfReader\Layout\SidewaysPageTurner;
use PdfReader\Layout\TextDirection;
use PdfReader\Layout\TextFragment;
use PdfReader\Layout\TurnedPage;
use PdfReader\Layout\WordBoxScan;
use PdfReader\Layout\WordBoxShortfall;
use PdfReader\Profile\Profile;
use PdfReader\Structure\DocumentStructurer;
use PdfReader\Structure\DocumentWithRemovedTexts;
use PdfReader\Tests\Support\MadeUpSidewaysSheet;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * A page whose text is set sideways on its sheet is read as the upright page it shows. The page of these tests is made
 * up: a bold line, a drawn table of amounts, and on the sheet the page number upright in the corner of the header. The
 * bold line stands where the number would stand if it were turned with the text.
 */
final class PopplerXmlLayoutReaderSidewaysTest extends TestCase
{
    private const array ROWS_OF_THE_PAGE = [
        ['Alpha Beta'],
        ['Gamma', 'Group A', 'Group B', 'Group C'],
        ['Delta one', '4210.50', '4380.75', '4555.00'],
        ['Delta two', '4600.25', '4790.50', '4985.00'],
        ['Delta three', '5120.00', '5315.25', '5520.50'],
    ];

    #[DataProvider('directions')]
    public function testReadsASidewaysSheetAsTheUprightPageItShows(TextDirection $direction): void
    {
        $sheet = self::sidewaysSheet($direction);
        $layout = $this->read([$sheet->drawnPage()], [0 => $sheet->wordBoxes()], [0 => $sheet->rules()]);

        self::assertSame([MadeUpSidewaysSheet::SHEET_HEIGHT, MadeUpSidewaysSheet::SHEET_WIDTH], [$layout->pages[0]->width, $layout->pages[0]->height]);
        self::assertSame([['31'], ...self::ROWS_OF_THE_PAGE], self::textsOfRuns($layout));
        self::assertSame(1, self::countAmountGrids($layout));
        self::assertSame($direction, $layout->pageTurns[0]->direction);
        self::assertSame([], $layout->rotatedWords);
        self::assertSame([], $layout->removedTexts);
        self::assertSame([], $layout->pagesNotTurned);
    }

    #[DataProvider('directions')]
    public function testStructuresASidewaysSheetBetweenUprightPages(TextDirection $direction): void
    {
        $result = $this->structureBetweenUprightPages($direction);
        $blocks = array_values(array_filter($result->document->blocks, static fn(TextBlock $block): bool => $block->pdfPage === 2));

        self::assertSame([BlockKind::Heading, BlockKind::Table], array_map(static fn(TextBlock $block): BlockKind => $block->kind, $blocks));
        self::assertSame('Alpha Beta', $blocks[0]->text);
        self::assertSame(array_slice(self::ROWS_OF_THE_PAGE, 1), array_map(self::textsOfCells(...), $blocks[1]->rows));
        self::assertSame(['31', '31'], array_map(static fn(TextBlock $block): ?string => $block->printedPage, $blocks));
        self::assertEquals(
            [new RemovedText(1, '30', RemovalReason::PageNumber), new RemovedText(2, '31', RemovalReason::PageNumber), new RemovedText(3, '32', RemovalReason::PageNumber)],
            $result->removedTexts,
        );
    }

    /**
     * @return iterable<string, array{TextDirection}>
     */
    public static function directions(): iterable
    {
        yield 'read from the bottom up' => [TextDirection::QuarterTurnLeft];
        yield 'read from the top down' => [TextDirection::QuarterTurnRight];
    }

    public function testAPageWithMuchUprightTextStaysAsItIs(): void
    {
        $sheet = new MadeUpSidewaysSheet(
            TextDirection::QuarterTurnLeft,
            [self::cell('Alpha Beta', 100.0, 220.0, 42.0)],
            uprightTexts: [self::cell('Epsilon zeta eta theta iota', 300.0, 500.0, 200.0)],
        );
        $layout = $this->read([$sheet->drawnPage()], [0 => $sheet->wordBoxes()]);

        self::assertEquals($this->read([$sheet->drawnPage()])->pages, $layout->pages);
        self::assertSame([], $layout->removedTexts);
        self::assertSame(['Alpha', 'Beta'], array_map(static fn(RotatedWord $word): string => $word->text, $layout->rotatedWords[0]));
        self::assertSame([[], []], [$layout->pageTurns, $layout->pagesNotTurned]);
    }

    public function testAPageOfRotatedLabelsWithAnUprightCaptionIsReadAsWithoutATurner(): void
    {
        // 160 of 258 characters are rotated, all the same way: the shape of a page that is a figure with its caption.
        $labels = array_map(static fn(int $index): TextFragment => self::cell('gamma', 100.0 + 90.0 * ($index % 8), 135.0 + 90.0 * ($index % 8), 100.0 + 40.0 * intdiv($index, 8)), range(0, 31));
        $caption = 'Epsilon zeta eta theta iota kappa lambda mu nu xi omicron pi';
        $sheet = new MadeUpSidewaysSheet(TextDirection::QuarterTurnLeft, $labels, uprightTexts: [self::cell($caption, 100.0, 520.0, 900.0), self::cell($caption, 100.0, 520.0, 920.0)]);
        $layout = $this->read([$sheet->drawnPage()], [0 => $sheet->wordBoxes()]);

        self::assertCount(32, $layout->rotatedWords[0]);
        self::assertSame([[$caption], [$caption]], self::textsOfRuns($layout));
        self::assertEquals($this->read([$sheet->drawnPage()], [0 => $sheet->wordBoxes()], turner: self::turnerThatAnswers(null)), $layout);
    }

    public function testASidewaysSheetWithoutWordBoxesStaysAsItIs(): void
    {
        $sheet = self::sidewaysSheet(TextDirection::QuarterTurnLeft);
        $shortfall = WordBoxShortfall::ofThisReading('pdftotext timed out');
        $layout = new PopplerXmlLayoutReader(sheetTurner: self::turnerThatThrows())->read(MadeUpSidewaysSheet::xmlOf([$sheet->drawnPage()]), null, static fn(): WordBoxScan => new WordBoxScan([], [0 => $shortfall]));
        $withoutTheQuestion = $this->read([$sheet->drawnPage()]);

        self::assertSame([['31']], self::textsOfRuns($layout));
        self::assertEquals($withoutTheQuestion->pages, $layout->pages);
        self::assertEquals($withoutTheQuestion->removedTexts, $layout->removedTexts);
        self::assertSame([0 => $shortfall], $layout->wordBoxShortfalls);
        self::assertSame([[], []], [$layout->pageTurns, $layout->pagesNotTurned]);
    }

    public function testTextBeyondTheEdgeOfTheSheetStaysOutOfTheTurnedPage(): void
    {
        $sheet = self::sidewaysSheet(TextDirection::QuarterTurnLeft);
        $textsBeyondTheEdge = [self::rotatedFragment('Omega', 950.0, 600.0), self::rotatedFragment('7777.00', 965.0, 300.0)];
        $layout = $this->read([self::withFragments($sheet->drawnPage(), $textsBeyondTheEdge)], [0 => $sheet->wordBoxes()], [0 => $sheet->rules()]);

        self::assertSame([['31'], ...self::ROWS_OF_THE_PAGE], self::textsOfRuns($layout));
        self::assertEquals([new RemovedText(1, 'Omega', RemovalReason::OutsideThePage), new RemovedText(1, '7777.00', RemovalReason::OutsideThePage)], $layout->removedTexts);
    }

    public function testWordsBeyondTheEdgeOfTheSheetStayOutOfTheTurnedPageToo(): void
    {
        $sheet = new MadeUpSidewaysSheet(
            TextDirection::QuarterTurnLeft,
            [...self::cells(), self::cell('Omega', 600.0, 640.0, 950.0), self::cell('7777.00', 300.0, 350.0, 965.0)],
            self::ruledLines(),
            [self::numberInTheCorner(TextDirection::QuarterTurnLeft, '31')],
        );
        $layout = $this->read([$sheet->drawnPage()], [0 => $sheet->wordBoxes()], [0 => $sheet->rules()]);

        self::assertSame([['31'], ...self::ROWS_OF_THE_PAGE], self::textsOfRuns($layout));
        self::assertEquals([new RemovedText(1, 'Omega', RemovalReason::OutsideThePage), new RemovedText(1, '7777.00', RemovalReason::OutsideThePage)], $layout->removedTexts);
        self::assertSame([], $layout->rotatedWords);
    }

    public function testKeepsAWordOfTheHeaderInTwoFragmentsAsOneWord(): void
    {
        $header = [
            self::cell('O', 100.0, 108.0, 20.0),
            new TextFragment('MEGA', false, false, 22.0, 108.5, 140.0, 12.0, 9.0, false),
            self::cell('Sigma', 150.0, 185.0, 20.0),
        ];
        $sheet = new MadeUpSidewaysSheet(TextDirection::QuarterTurnLeft, self::cells(), self::ruledLines(), $header);
        $layout = $this->read([$sheet->drawnPage()], [0 => $sheet->wordBoxes()], [0 => $sheet->rules()]);

        self::assertSame([['OMEGA', 'Sigma'], ...self::ROWS_OF_THE_PAGE], self::textsOfRuns($layout));
    }

    /**
     * The line in the middle of the sheet belongs to the upper half with the number, which then has room nowhere.
     */
    public function testUprightTextAmongTheTurnedTextIsARunOfItsOwn(): void
    {
        $uprightTexts = [self::numberInTheCorner(TextDirection::QuarterTurnLeft, '31'), self::cell('Sigma tau', 300.0, 363.0, 600.0)];
        $turnedText = 'Epsilon zeta eta theta iota kappa lambda mu nu xi omicron pi rho';
        $sheet = new MadeUpSidewaysSheet(TextDirection::QuarterTurnLeft, [...self::cells(), self::cell($turnedText, 105.0, 600.0, 600.0)], self::ruledLines(), $uprightTexts);
        $layout = $this->read([$sheet->drawnPage()], [0 => $sheet->wordBoxes()], [0 => $sheet->rules()]);

        self::assertSame([['31'], ...self::ROWS_OF_THE_PAGE, [$turnedText, 'Sigma tau']], self::textsOfRuns($layout));
        self::assertSame([], $layout->removedTexts);
    }

    public function testListsWhatStaysOutOfATurnedPageOnce(): void
    {
        $sheet = new MadeUpSidewaysSheet(
            TextDirection::QuarterTurnLeft,
            [...self::cells(), self::cell('Theta iota', 100.0, 130.0, 400.0, 4.0)],
            uprightTexts: [self::numberInTheCorner(TextDirection::QuarterTurnLeft, '31'), self::numberInTheCorner(TextDirection::QuarterTurnLeft, '31'), self::cell('Kappa', 400.0, 412.0, 21.0, 4.0)],
        );
        $textWithoutAWord = self::rotatedFragment('Lambda', 700.0, 300.0);
        $layout = $this->read([self::withFragments($sheet->drawnPage(), [$textWithoutAWord])], [0 => $sheet->wordBoxes()]);

        self::assertSame([['31'], ...self::ROWS_OF_THE_PAGE], self::textsOfRuns($layout));
        self::assertEquals(
            [
                new RemovedText(1, '31', RemovalReason::DrawnTwice),
                new RemovedText(1, 'Kappa', RemovalReason::UnreadablySmall),
                new RemovedText(1, 'Lambda', RemovalReason::Rotated),
                new RemovedText(1, 'Theta iota', RemovalReason::UnreadablySmall),
            ],
            $layout->removedTexts,
        );
    }

    public function testKeepsAnUprightRowThatIsWiderThanTheTurnedPage(): void
    {
        $sheet = self::wideSheet([self::cell('Rho', 10.0, 450.0, 20.0), self::cell('Sigma', 470.0, 850.0, 20.0), self::cell('Tau', 870.0, 1250.0, 20.0)]);
        $layout = $this->read([$sheet->drawnPage()], [0 => $sheet->wordBoxes()], [0 => $sheet->rules()]);

        self::assertSame([0], array_keys($layout->pageTurns));
        self::assertSame([['Rho', 'Sigma', 'Tau'], ...self::ROWS_OF_THE_PAGE], self::textsOfRuns($layout));
        self::assertSame([], $layout->removedTexts);
    }

    public function testKeepsAnUprightTextThatStandsLowerThanTheTurnedPageEnds(): void
    {
        $uprightTexts = [self::cell('31', 43.0, 59.0, 20.0), self::cell('Sigma', 100.0, 135.0, 560.0)];
        $sheet = new MadeUpSidewaysSheet(TextDirection::QuarterTurnLeft, self::cells(), self::ruledLines(), $uprightTexts, sheetWidth: 500.0);
        $layout = $this->read([$sheet->drawnPage()], [0 => $sheet->wordBoxes()], [0 => $sheet->rules()]);

        self::assertSame(500.0, $layout->pages[0]->height);
        self::assertSame([['31'], ...self::ROWS_OF_THE_PAGE, ['Sigma']], self::textsOfRuns($layout));
        self::assertSame([], $layout->removedTexts);
    }

    public function testRemovesATabCutByTheEdgeOfTheSheetFromTheTurnedPage(): void
    {
        $sheet = self::wideSheet([self::cell('31', 43.0, 59.0, 20.0), self::cell('Sigma', 1200.0, 1290.0, 400.0)]);
        $layout = $this->read([$sheet->drawnPage()], [0 => $sheet->wordBoxes()], [0 => $sheet->rules()]);

        self::assertSame([['31'], ...self::ROWS_OF_THE_PAGE], self::textsOfRuns($layout));
        self::assertEquals([new RemovedText(1, 'Sigma', RemovalReason::TabCutByThePageEdge)], $layout->removedTexts);
    }

    public function testWordsOfTheOtherDirectionStayRotatedWordsOfTheTurnedPage(): void
    {
        $sheet = self::sidewaysSheet(TextDirection::QuarterTurnLeft);
        $sheetOfTheOtherWay = new MadeUpSidewaysSheet(TextDirection::QuarterTurnRight, [self::cell('Sigma tau', 600.0, 660.0, 100.0)]);
        $drawnPage = self::withFragments($sheet->drawnPage(), $sheetOfTheOtherWay->drawnPage()->page->fragments);
        $boxes = new PageWordBoxes([...$sheet->wordBoxes()->lines, ...$sheetOfTheOtherWay->wordBoxes()->lines]);
        $layout = $this->read([$drawnPage], [0 => $boxes]);

        self::assertSame([['31'], ...self::ROWS_OF_THE_PAGE], self::textsOfRuns($layout));
        self::assertEquals([new RemovedText(1, 'Sigma tau', RemovalReason::Rotated)], $layout->removedTexts);
        self::assertSame(['Sigma', 'tau'], array_map(static fn(RotatedWord $word): string => $word->text, $layout->rotatedWords[0]));
    }

    /**
     * @param array<int, PageRules>|RulesShortfall $rules
     */
    #[DataProvider('rulesThatGiveNoGrid')]
    public function testATurnedPageWithoutUsableRulesIsReadWithoutAGrid(array|RulesShortfall $rules): void
    {
        $sheet = self::sidewaysSheet(TextDirection::QuarterTurnLeft);
        $layout = $this->read([$sheet->drawnPage()], [0 => $sheet->wordBoxes()], $rules);

        self::assertSame([0], array_keys($layout->pageTurns));
        self::assertSame([['31'], ...self::ROWS_OF_THE_PAGE], self::textsOfRuns($layout));
        self::assertSame(0, self::countAmountGrids($layout));
        self::assertSame($rules instanceof RulesShortfall ? $rules : null, $layout->ruledLinesShortfall);
    }

    /**
     * @return iterable<string, array{array<int, PageRules>|RulesShortfall}>
     */
    public static function rulesThatGiveNoGrid(): iterable
    {
        yield 'a shortfall' => [RulesShortfall::ofThisReading('pdftocairo timed out')];
        yield 'a drawing at another scale' => [[0 => self::sidewaysSheet(TextDirection::QuarterTurnLeft)->rules(1.1 * MadeUpSidewaysSheet::SHEET_HEIGHT)]];
    }

    /**
     * The worker of a project may still answer with the plain reason why there are no rules, or with nothing.
     */
    #[DataProvider('answersThatAreNoRules')]
    public function testTakesAnAnswerThatIsNoArrayAsNoRules(DrawnPage $page, ?PageWordBoxes $boxes, ?string $answer): void
    {
        $calls = 0;
        $read = static function (mixed $rules) use (&$calls, $page, $boxes): PdfLayout {
            return new PopplerXmlLayoutReader()->read(
                MadeUpSidewaysSheet::xmlOf([$page]),
                static function () use (&$calls, $rules): mixed {
                    ++$calls;

                    return $rules;
                },
                static fn(): WordBoxScan => new WordBoxScan($boxes === null ? [] : [0 => $boxes], []),
            );
        };
        $layout = $read($answer);

        self::assertSame(1, $calls, 'the page asks for its rules');
        self::assertEquals($read([]), $layout);
        self::assertSame($boxes === null ? [] : [0], array_keys($layout->pageTurns));
        self::assertSame(self::ROWS_OF_THE_PAGE, array_slice(self::textsOfRuns($layout), -count(self::ROWS_OF_THE_PAGE)));
        self::assertSame(0, self::countAmountGrids($layout));
    }

    /**
     * @return iterable<string, array{DrawnPage, PageWordBoxes|null, string|null}>
     */
    public static function answersThatAreNoRules(): iterable
    {
        // The number is the tenth amount of the page: only a page with that many asks for its rules.
        $cells = [self::cell('31', 105.0, 119.0, 10.0), ...self::cells()];
        $uprightPage = new DrawnPage(new PageFragments(MadeUpSidewaysSheet::SHEET_HEIGHT, MadeUpSidewaysSheet::SHEET_WIDTH, $cells), array_map(static fn(TextFragment $cell): string => $cell->text, $cells));
        $sheet = self::sidewaysSheet(TextDirection::QuarterTurnLeft);

        yield 'a reason, no page turned' => [$uprightPage, null, 'no drawing of page 1'];
        yield 'null, no page turned' => [$uprightPage, null, null];
        yield 'a reason, a sideways sheet' => [$sheet->drawnPage(), $sheet->wordBoxes(), 'no drawing of page 1'];
        yield 'null, a sideways sheet' => [$sheet->drawnPage(), $sheet->wordBoxes(), null];
    }

    public function testTurnsTheRulesOfThePageAfterADrawnGridToo(): void
    {
        $sheet = self::sheetWithAGridOfText(['Alpha beta gamma delta epsilon zeta', 'Eta theta iota kappa lambda mu nu', 'Xi omicron pi rho sigma tau upsilon', 'Phi chi psi omega alpha beta gamma']);
        $nextSheet = self::sheetWithAGridOfText([], 'delta epsilon');
        $boxes = [$sheet->wordBoxes(), $nextSheet->wordBoxes()];
        $rules = [$sheet->rules(), $nextSheet->rules()];
        $askedPages = [];
        $layout = new PopplerXmlLayoutReader()->read(
            MadeUpSidewaysSheet::xmlOf([$sheet->drawnPage(), $nextSheet->drawnPage()]),
            static function (array $pageIndexes) use (&$askedPages, $rules): array {
                $askedPages[] = $pageIndexes;

                return array_intersect_key($rules, array_flip($pageIndexes));
            },
            static fn(): WordBoxScan => new WordBoxScan($boxes, []),
        );

        self::assertSame([[0], [1]], $askedPages);
        self::assertSame([true], array_map(static fn(Region $region): bool => $region->continuesGridAbove, $layout->columnRegions[1]));
    }

    #[DataProvider('turnersWithAFault')]
    public function testAFaultInTheTurnCostsOnlyTheTurnOfItsPage(SheetTurner $turner, string $reason): void
    {
        $sheet = self::sidewaysSheet(TextDirection::QuarterTurnLeft);
        $drawnPages = [self::uprightPage('30'), $sheet->drawnPage(), self::uprightPage('32')];
        $layout = $this->read($drawnPages, [1 => $sheet->wordBoxes()], [1 => $sheet->rules()], $turner);

        self::assertSame([1 => $reason], $layout->pagesNotTurned);
        self::assertSame([], $layout->pageTurns);
        self::assertEquals($this->read($drawnPages)->pages, $layout->pages);
        self::assertSame([1], array_keys($layout->rotatedWords));
        self::assertEquals(
            array_map(static fn(string $text): RemovedText => new RemovedText(2, $text, RemovalReason::Rotated), array_merge(...self::ROWS_OF_THE_PAGE)),
            $layout->removedTexts,
        );
    }

    /**
     * @return iterable<string, array{SheetTurner, string}>
     */
    public static function turnersWithAFault(): iterable
    {
        $turn = new PageTurn(TextDirection::QuarterTurnLeft, MadeUpSidewaysSheet::SHEET_WIDTH, MadeUpSidewaysSheet::SHEET_HEIGHT);
        $noFragments = ['no fragment', 'no fragment'];
        $page = static fn(array $fragments): DrawnPage => new DrawnPage(new PageFragments($turn->pageWidth(), $turn->pageHeight(), $fragments), ['', '']);

        yield 'in the turner' => [self::turnerThatThrows(), 'unexpected RuntimeException'];
        yield 'in reading the turned text' => [self::turnerThatAnswers(new TurnedPage($page($noFragments), $turn, [], [])), 'unexpected TypeError'];
        yield 'in putting the upright text in' => [self::turnerThatAnswers(new TurnedPage($page([]), $turn, [], $noFragments)), 'unexpected TypeError'];
    }

    /**
     * The three ways a rotated line can stay out of a document: a label beside upright text, which no stage reads here, a
     * line of the other direction on a turned page, and every line of a sheet that could not be turned.
     */
    public function testEveryRotatedLineThatNoStageReadsIsListedOnce(): void
    {
        $pageWithALabel = new MadeUpSidewaysSheet(
            TextDirection::QuarterTurnLeft,
            [self::cell('Alpha Beta', 100.0, 220.0, 42.0)],
            uprightTexts: [self::cell('Epsilon zeta eta theta iota', 300.0, 500.0, 200.0)],
        );
        $sheet = self::sidewaysSheet(TextDirection::QuarterTurnLeft);
        $lineOfTheOtherWay = new MadeUpSidewaysSheet(TextDirection::QuarterTurnRight, [self::cell('Sigma tau', 600.0, 660.0, 100.0)]);
        $sheetWithALineOfTheOtherWay = self::withFragments($sheet->drawnPage(), $lineOfTheOtherWay->drawnPage()->page->fragments);
        $boxesWithALineOfTheOtherWay = new PageWordBoxes([...$sheet->wordBoxes()->lines, ...$lineOfTheOtherWay->wordBoxes()->lines]);
        $layout = $this->read(
            [$pageWithALabel->drawnPage(), $sheetWithALineOfTheOtherWay, $sheet->drawnPage()],
            [$pageWithALabel->wordBoxes(), $boxesWithALineOfTheOtherWay, $sheet->wordBoxes()],
            turner: self::turnerThatThrowsWithoutTheWord('Sigma'),
        );

        $result = new DocumentStructurer([])->structureWithRemovedTexts($layout);

        self::assertSame([[1], [2]], [array_keys($layout->pageTurns), array_keys($layout->pagesNotTurned)]);
        self::assertEquals(
            [
                new RemovedText(2, 'Sigma tau', RemovalReason::Rotated),
                ...array_map(static fn(string $text): RemovedText => new RemovedText(3, $text, RemovalReason::Rotated), array_merge(...self::ROWS_OF_THE_PAGE)),
                new RemovedText(1, 'Alpha Beta', RemovalReason::Rotated),
            ],
            $result->removedTexts,
        );
    }

    public function testARunningHeaderOfSidewaysSheetsIsTurnedWithTheirText(): void
    {
        $sheet = self::sheetWithARunningHeader();
        $layout = $this->read(array_fill(0, 3, $sheet->drawnPage()), array_fill(0, 3, $sheet->wordBoxes()));

        self::assertSame([0, 1, 2], array_keys($layout->pageTurns));
        self::assertSame(array_fill(0, 3, 'Omega'), array_map(static fn(LayoutPage $page): string => $page->lines[0]->text, $layout->pages));
        self::assertSame([], $layout->removedTexts);
        self::assertSame([], $layout->rotatedWords);
    }

    public function testTheSameHeaderIsMarginFurnitureOnSheetsThatStandAsTheyAre(): void
    {
        $sheet = self::sheetWithARunningHeader();
        $layout = $this->read(array_fill(0, 3, $sheet->drawnPage()), array_fill(0, 3, $sheet->wordBoxes()), turner: self::turnerThatAnswers(null));

        self::assertCount(3, self::reasonsFor('Omega', $layout));
        self::assertSame([RemovalReason::MarginFurniture], array_values(array_unique(self::reasonsFor('Omega', $layout), SORT_REGULAR)));
    }

    public function testTakesNoFurnitureOutOfASheetThatCouldNotBeTurned(): void
    {
        $sheet = self::sheetWithARunningHeader();
        $layout = $this->read(array_fill(0, 3, $sheet->drawnPage()), array_fill(0, 3, $sheet->wordBoxes()), turner: self::turnerThatThrows());

        self::assertSame([0, 1, 2], array_keys($layout->pagesNotTurned));
        self::assertSame(array_fill(0, 3, RemovalReason::Rotated), self::reasonsFor('Omega', $layout));
        self::assertSame('Omega', $layout->rotatedWords[0][0]->text);
    }

    public function testAWatermarkOfASidewaysSheetStaysOutOfTheTurnedPage(): void
    {
        $watermark = new TextFragment('ENTWURF', false, false, 400.0, 200.0, 600.0, 80.0, 90.0, false);
        $sheet = new MadeUpSidewaysSheet(TextDirection::QuarterTurnLeft, self::cells(), self::ruledLines(), [$watermark, self::numberInTheCorner(TextDirection::QuarterTurnLeft, '31')]);
        $uprightPage = new DrawnPage(new PageFragments(MadeUpSidewaysSheet::SHEET_WIDTH, MadeUpSidewaysSheet::SHEET_HEIGHT, [$watermark, self::cell('Epsilon zeta eta theta iota', 300.0, 500.0, 430.0)]), ['ENTWURF', 'Epsilon zeta eta theta iota']);
        $xml = str_replace('size="90"', 'size="90" color="#d5d5d5"', MadeUpSidewaysSheet::xmlOf([$uprightPage, $sheet->drawnPage()]));

        $layout = new PopplerXmlLayoutReader()->read($xml, null, static fn(): WordBoxScan => new WordBoxScan([1 => $sheet->wordBoxes()], []));

        self::assertSame([1], array_keys($layout->pageTurns));
        self::assertEquals([new RemovedText(1, 'ENTWURF', RemovalReason::Watermark), new RemovedText(2, 'ENTWURF', RemovalReason::Watermark)], $layout->removedTexts);
        self::assertStringNotContainsString('ENTWURF', implode(' ', array_map(static fn(LayoutLine $line): string => $line->text, $layout->pages[1]->lines)));
    }

    public function testADocumentWithoutRotatedTextNeverReachesTheTurner(): void
    {
        $drawnPages = [self::uprightPage('30'), self::uprightPage('31')];

        self::assertEquals($this->read($drawnPages), $this->read($drawnPages, turner: self::turnerThatThrows()));
    }

    /**
     * @param list<DrawnPage>                      $drawnPages
     * @param array<int, PageWordBoxes>            $boxes
     * @param array<int, PageRules>|RulesShortfall $rules      in positions of the sheets; the pages without rules have none
     */
    private function read(array $drawnPages, array $boxes = [], array|RulesShortfall $rules = [], ?SheetTurner $turner = null): PdfLayout
    {
        $reader = $turner === null ? new PopplerXmlLayoutReader() : new PopplerXmlLayoutReader(sheetTurner: $turner);

        return $reader->read(
            MadeUpSidewaysSheet::xmlOf($drawnPages),
            static fn(array $pageIndexes): array|RulesShortfall => is_array($rules) ? array_intersect_key($rules, array_flip($pageIndexes)) : $rules,
            static fn(): WordBoxScan => new WordBoxScan($boxes, []),
        );
    }

    private function structureBetweenUprightPages(TextDirection $direction): DocumentWithRemovedTexts
    {
        $sheet = self::sidewaysSheet($direction);
        $drawnPages = [self::uprightPage('30', $direction), $sheet->drawnPage(), self::uprightPage('32', $direction)];
        $layout = $this->read($drawnPages, [1 => $sheet->wordBoxes()], [1 => $sheet->rules()]);

        return DocumentStructurer::forProfile(Profile::standard())->structureWithRemovedTexts($layout);
    }

    private static function turnerThatThrows(): SheetTurner
    {
        return new class implements SheetTurner {
            public function turn(DrawnPage $sheet, array $readableUprightFragments, array $rotatedWords): ?TurnedPage
            {
                throw new \RuntimeException('made-up fault');
            }
        };
    }

    /**
     * Turns as the reader does, but fails for a sideways sheet that lacks the word.
     */
    private static function turnerThatThrowsWithoutTheWord(string $word): SheetTurner
    {
        return new readonly class ($word) implements SheetTurner {
            public function __construct(private string $word) {}

            public function turn(DrawnPage $sheet, array $readableUprightFragments, array $rotatedWords): ?TurnedPage
            {
                $turnedPage = new SidewaysPageTurner()->turn($sheet, $readableUprightFragments, $rotatedWords);

                if ($turnedPage !== null && !in_array($this->word, array_column($rotatedWords, 'text'), true)) {
                    throw new \RuntimeException('made-up fault');
                }

                return $turnedPage;
            }
        };
    }

    private static function turnerThatAnswers(?TurnedPage $answer): SheetTurner
    {
        return new readonly class ($answer) implements SheetTurner {
            public function __construct(private ?TurnedPage $answer) {}

            public function turn(DrawnPage $sheet, array $readableUprightFragments, array $rotatedWords): ?TurnedPage
            {
                return $this->answer;
            }
        };
    }

    /**
     * A sheet wider than high, so that the turned page is narrower than the sheet.
     *
     * @param list<TextFragment> $uprightTexts
     */
    private static function wideSheet(array $uprightTexts): MadeUpSidewaysSheet
    {
        return new MadeUpSidewaysSheet(TextDirection::QuarterTurnLeft, self::cells(), self::ruledLines(), $uprightTexts, MadeUpSidewaysSheet::SHEET_HEIGHT, MadeUpSidewaysSheet::SHEET_WIDTH);
    }

    private static function sidewaysSheet(TextDirection $direction): MadeUpSidewaysSheet
    {
        return new MadeUpSidewaysSheet($direction, self::cells(), self::ruledLines(), [self::numberInTheCorner($direction, '31')]);
    }

    /**
     * The header stands in the outer margin of the sheet, above the text of the page.
     */
    private static function sheetWithARunningHeader(): MadeUpSidewaysSheet
    {
        return new MadeUpSidewaysSheet(TextDirection::QuarterTurnLeft, [self::cell('Omega', 600.0, 640.0, 10.0), ...self::cells()]);
    }

    /**
     * @return list<RemovalReason>
     */
    private static function reasonsFor(string $text, PdfLayout $layout): array
    {
        return array_values(array_map(
            static fn(RemovedText $removed): RemovalReason => $removed->reason,
            array_filter($layout->removedTexts, static fn(RemovedText $removed): bool => $removed->text === $text),
        ));
    }

    /**
     * A drawn grid of two columns with a text in both cells of every row, or with one text in the left column.
     *
     * @param list<string> $textsOfRows
     */
    private static function sheetWithAGridOfText(array $textsOfRows, string $onlyText = ''): MadeUpSidewaysSheet
    {
        $cells = $onlyText === '' ? [] : [self::cell($onlyText, 105.0, 105.0 + 7.0 * mb_strlen($onlyText), 110.0)];

        foreach ($textsOfRows as $row => $text) {
            $width = 7.0 * mb_strlen($text);
            array_push($cells, self::cell($text, 105.0, 105.0 + $width, 110.0 + 40.0 * $row), self::cell($text, 505.0, 505.0 + $width, 110.0 + 40.0 * $row));
        }

        $bottom = 100.0 + 40.0 * max(1, count($textsOfRows));
        $heights = range(100.0, $bottom, 40.0);

        return new MadeUpSidewaysSheet(TextDirection::QuarterTurnLeft, $cells, [
            ...array_map(static fn(float $height): RuledLine => new RuledLine(true, $height, 100.0, 900.0), $heights),
            ...array_map(static fn(float $x): RuledLine => new RuledLine(false, $x, 100.0, $bottom), [100.0, 500.0, 900.0]),
        ]);
    }

    /**
     * @return list<TextFragment> the rows of the page: the bold line, then the table with right-aligned amounts
     */
    private static function cells(): array
    {
        $cells = [new TextFragment(self::ROWS_OF_THE_PAGE[0][0], false, false, 42.0, 100.0, 220.0, 20.0, 16.0, true)];

        foreach (array_slice(self::ROWS_OF_THE_PAGE, 1) as $row => $texts) {
            $top = 128.0 + 30.0 * $row;
            $cells[] = self::cell($texts[0], 105.0, 105.0 + 7.0 * mb_strlen($texts[0]), $top);

            foreach (array_slice($texts, 1) as $column => $text) {
                $right = 550.0 + 160.0 * $column;
                $cells[] = self::cell($text, $right - 7.0 * mb_strlen($text), $right, $top);
            }
        }

        return $cells;
    }

    /**
     * @return list<RuledLine> a rule above and below every row and left and right of every column
     */
    private static function ruledLines(): array
    {
        return [
            ...array_map(static fn(float $height): RuledLine => new RuledLine(true, $height, 100.0, 880.0), [120.0, 150.0, 180.0, 210.0, 240.0]),
            ...array_map(static fn(float $x): RuledLine => new RuledLine(false, $x, 120.0, 240.0), [100.0, 400.0, 560.0, 720.0, 880.0]),
        ];
    }

    /**
     * An upright page of the size of the sheet, with its number in the same corner.
     */
    private static function uprightPage(string $number, TextDirection $direction = TextDirection::QuarterTurnLeft): DrawnPage
    {
        // A style is one of headings only when it stands more than once in the document.
        $fragments = [self::numberInTheCorner($direction, $number), new TextFragment("Omicron $number", false, false, 80.0, 100.0, 210.0, 20.0, 16.0, true)];

        for ($line = 0; $line < 40; ++$line) {
            $fragments[] = self::cell("Epsilon zeta eta theta iota kappa lambda mu nu xi omicron pi rho sigma tau $number$line", 100.0, 790.0 - $line % 3, 120.0 + 20.0 * $line);
        }

        return new DrawnPage(new PageFragments(MadeUpSidewaysSheet::SHEET_WIDTH, MadeUpSidewaysSheet::SHEET_HEIGHT, $fragments), array_map(static fn(TextFragment $fragment): string => $fragment->text, $fragments));
    }

    /**
     * In the header at the corner that lies beside the bold line of the turned page.
     */
    private static function numberInTheCorner(TextDirection $direction, string $number): TextFragment
    {
        $left = $direction === TextDirection::QuarterTurnLeft ? 43.0 : 833.0;

        return self::cell($number, $left, $left + 16.0, 20.0);
    }

    private static function cell(string $text, float $left, float $right, float $top, float $height = 15.0): TextFragment
    {
        return new TextFragment($text, false, false, $top, $left, $right, $height, 11.0, false);
    }

    /**
     * A fragment as pdftohtml delivers rotated text, for which pdftotext has no word.
     */
    private static function rotatedFragment(string $text, float $left, float $top): TextFragment
    {
        return self::cell($text, $left, $left, $top);
    }

    /**
     * @param list<TextFragment> $fragments
     */
    private static function withFragments(DrawnPage $drawnPage, array $fragments): DrawnPage
    {
        $page = $drawnPage->page;

        return new DrawnPage(
            new PageFragments($page->width, $page->height, [...$page->fragments, ...$fragments]),
            [...$drawnPage->rawTexts, ...array_map(static fn(TextFragment $fragment): string => $fragment->text, $fragments)],
        );
    }

    private static function countAmountGrids(PdfLayout $layout): int
    {
        return count(array_filter(array_merge(...$layout->columnRegions), static fn(Region $region): bool => $region->kind === RegionKind::AmountGrid));
    }

    /**
     * @return list<list<string>> the texts of the runs of every line of the first page
     */
    private static function textsOfRuns(PdfLayout $layout): array
    {
        return array_map(
            static fn(LayoutLine $line): array => array_map(static fn(LayoutRun $run): string => $run->text, $line->runs),
            $layout->pages[0]->lines,
        );
    }

    /**
     * @return list<string>
     */
    private static function textsOfCells(TableRow $row): array
    {
        return array_map(static fn(TableCell $cell): string => $cell->text, $row->cells);
    }
}
