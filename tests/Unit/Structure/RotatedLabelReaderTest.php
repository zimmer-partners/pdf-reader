<?php

declare(strict_types=1);

namespace PdfReader\Tests\Unit\Structure;

use PdfReader\Completeness\RemovalReason;
use PdfReader\Completeness\RemovedText;
use PdfReader\Document\BlockKind;
use PdfReader\Document\TableCell;
use PdfReader\Document\TableRow;
use PdfReader\Document\TextBlock;
use PdfReader\Layout\PageNumberingScheme;
use PdfReader\Layout\PageNumbers;
use PdfReader\Layout\RotatedWord;
use PdfReader\Layout\TextDirection;
use PdfReader\Profile\Profile;
use PdfReader\Structure\AmountGridTableDetector;
use PdfReader\Structure\ExplainingListDetector;
use PdfReader\Structure\FlowBounds;
use PdfReader\Structure\FlowItem;
use PdfReader\Structure\GroupedAmountListDetector;
use PdfReader\Structure\LineJoiner;
use PdfReader\Structure\ListDetector;
use PdfReader\Structure\ParagraphBuilder;
use PdfReader\Structure\QuoteDetector;
use PdfReader\Structure\RotatedLabelReader;
use PdfReader\Structure\StructureDraft;
use PdfReader\Structure\StructureStage;
use PdfReader\Structure\TableDetector;
use PdfReader\Structure\TextCellTableDetector;
use PdfReader\Structure\VectorFigureStage;
use PdfReader\Tests\Support\LayoutBuilder;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Random\Engine\Mt19937;
use Random\Randomizer;

/**
 * Made-up pages. The body text runs from 94 to 694, its lines are 15 high and 19 apart; the labels stand in the margin at
 * 40 to 50 unless a test moves them.
 */
final class RotatedLabelReaderTest extends TestCase
{
    /** As in StandardProfileOrderTest. */
    private const NUMBER_OF_SHUFFLES = 500;

    /** Every stage that takes tables or graphics out of the lines, and the one that marks the quotes. */
    private const STAGES_BEFORE = [
        QuoteDetector::class,
        AmountGridTableDetector::class,
        TextCellTableDetector::class,
        GroupedAmountListDetector::class,
        TableDetector::class,
        ExplainingListDetector::class,
        VectorFigureStage::class,
    ];

    public function testANoteBesideTheThirdLineOfAParagraphStandsBeforeTheParagraph(): void
    {
        $items = self::twoParagraphs();

        $result = self::read($items, [[self::word('Überblick', top: 310.0)]]);

        self::assertSame(['A1', 'A2.', 'note 1: Überblick', 'B1', 'B2', 'B3', 'B4.'], self::describe($result));
        self::assertSame($items, array_values(array_filter($result->items, static fn(FlowItem $item): bool => $item->line !== null)), 'no line changes');
    }

    public function testANoteThatBeginsBetweenTwoLinesDoesNotTearTheirParagraph(): void
    {
        $result = self::read(self::twoParagraphs(), [[self::word('Überblick', top: 305.5)]]);

        self::assertSame(['A1', 'A2.', 'note 1: Überblick', 'B1', 'B2', 'B3', 'B4.'], self::describe($result));
    }

    public function testANoteThatBeginsBetweenTwoParagraphsStandsBetweenThem(): void
    {
        $result = self::read(self::twoParagraphs(), [[self::word('Überblick', top: 250.0)]]);

        self::assertSame(['A1', 'A2.', 'note 1: Überblick', 'B1', 'B2', 'B3', 'B4.'], self::describe($result));
    }

    public function testANoteAboveAllItemsOfItsPageStandsBeforeTheFirstOfThem(): void
    {
        $result = self::read(self::twoParagraphs(), [[self::word('Überblick', top: 100.0)]]);

        self::assertSame(['note 1: Überblick', 'A1', 'A2.', 'B1', 'B2', 'B3', 'B4.'], self::describe($result));
    }

    public function testParagraphBuilderKeepsTheParagraphBesideANoteWhole(): void
    {
        $result = (new ParagraphBuilder(new LineJoiner()))->apply(self::read(self::twoParagraphs(), [[self::word('Überblick', top: 310.0)]]));

        self::assertSame(['A1 A2.', 'note 1: Überblick', 'B1 B2 B3 B4.'], self::describe($result));
    }

    public function testANoteAtTheHeightOfATableStandsBeforeTheTable(): void
    {
        $table = self::block(TextBlock::table([new TableRow([new TableCell('Phase'), new TableCell('Termin')])]), new FlowBounds(300.0, 94.0, 400.0, 694.0));
        $items = [self::line('Davor.', 200.0), $table, self::line('Danach.', 450.0)];

        $result = self::read($items, [[self::word('Termine', top: 380.0, bottom: 440.0)]]);

        self::assertSame(['Davor.', 'note 1: Termine', 'table', 'Danach.'], self::describe($result));
        self::assertSame($table, $result->items[2], 'the table is the one of the draft');
    }

    public function testANoteAtTheHeightOfAHeadingStandsBeforeTheHeading(): void
    {
        $heading = self::block(TextBlock::heading('Ausgangslage', 1, null), new FlowBounds(300.0, 94.0, 320.0, 400.0));

        $result = self::read([self::line('Davor.', 200.0), $heading, self::line('Danach.', 340.0)], [[self::word('Überblick', top: 305.0)]]);

        self::assertSame(['Davor.', 'note 1: Überblick', 'Ausgangslage', 'Danach.'], self::describe($result));
    }

    public function testAmongTheItemsAtItsHeightTheNearestOneCounts(): void
    {
        $items = [
            self::line('Spalte links', 200.0, 94.0, 380.0),
            self::line('endet hier.', 219.0, 94.0, 180.0),
            self::line('Spalte rechts', 200.0, 410.0, 694.0),
        ];

        self::assertSame(['Spalte links', 'endet hier.', 'note 1: Rand', 'Spalte rechts'], self::describe(self::read($items, [[self::word('Rand', left: 710.0, top: 205.0)]])));
        self::assertSame(['note 1: Rand', 'Spalte links', 'endet hier.', 'Spalte rechts'], self::describe(self::read($items, [[self::word('Rand', left: 40.0, top: 205.0)]])));
    }

    /**
     * The label begins at 300, at the height of the line of the right column. The line beside it starts a paragraph of its
     * own.
     *
     * @param list<string> $expected
     */
    #[DataProvider('provideTopsOfTheLineBeside')]
    public function testAnItemThatBeginsRightBelowTheUpperEdgeOfTheLabelStandsAtItsHeight(float $letterHeight, float $topOfTheLineBeside, array $expected): void
    {
        $items = [self::line('Rechts.', 295.0, 410.0, 694.0), self::line('– Achse', $topOfTheLineBeside, 94.0, 380.0)];

        self::assertSame($expected, self::describe(self::read($items, [[self::word('Anteil', top: 300.0, letterHeight: $letterHeight)]])));
    }

    /**
     * @return iterable<string, array{float, float, list<string>}> the letter height of the label, the top of the line beside it and the flow
     */
    public static function provideTopsOfTheLineBeside(): iterable
    {
        $atItsHeight = ['Rechts.', 'note 1: Anteil', '– Achse'];
        $tooFarBelow = ['note 1: Anteil', 'Rechts.', '– Achse'];

        yield 'one pixel below' => [10.0, 301.0, $atItsHeight];
        yield 'one and a half letter heights below' => [10.0, 315.0, $atItsHeight];
        yield 'further below' => [10.0, 316.0, $tooFarBelow];
        yield 'one and a half letter heights below a label in small letters' => [6.0, 309.0, $atItsHeight];
        yield 'further below a label in small letters' => [6.0, 310.0, $tooFarBelow];
    }

    public function testTheItemsOfOtherPagesAreNoPlaceForANote(): void
    {
        $items = [self::line('Vorn.', 200.0), self::line('Hinten.', 200.0, page: 1)];

        self::assertSame(['Vorn.', 'note 2: Rand', 'Hinten.'], self::describe(self::read($items, [1 => [self::word('Rand', top: 205.0)]])));
    }

    public function testNotesAtOneParagraphStandFromTopToBottom(): void
    {
        $words = [self::word('unten', 0, top: 330.0, bottom: 380.0), self::word('oben', 1, top: 275.0, bottom: 320.0)];

        self::assertSame(['note 1: oben', 'note 1: unten'], array_slice(self::describe(self::read(self::twoParagraphs(), [$words])), 2, 2));
    }

    public function testNotesOfOneRowStandFromLeftToRight(): void
    {
        // The upper edge of text turned left is its end: the longer label on the right begins higher.
        $sameLowerEdge = [self::word('rechts und lang', 0, left: 710.0, top: 275.0, bottom: 380.0), self::word('links', 1, top: 330.0, bottom: 382.0)];
        $sameUpperEdge = [self::word('rechts', 0, left: 710.0, top: 330.0, bottom: 380.0), self::word('links und lang', 1, top: 332.0, bottom: 480.0)];

        self::assertSame(['note 1: links', 'note 1: rechts und lang'], array_slice(self::describe(self::read(self::twoParagraphs(), [$sameLowerEdge])), 2, 2));
        self::assertSame(['note 1: links und lang', 'note 1: rechts'], array_slice(self::describe(self::read(self::twoParagraphs(), [$sameUpperEdge])), 2, 2));
    }

    public function testANoteBelowAllItemsOfItsPageStandsAfterTheLastOfThem(): void
    {
        $items = [self::line('Seite 1.', 200.0), self::line('Seite 2.', 200.0, page: 1), self::block(TextBlock::footnote(1, '1', 'Quelle'))];

        self::assertSame(['Seite 1.', 'note 1: Foto', 'Seite 2.', 'Quelle'], self::describe(self::read($items, [[self::word('Foto', top: 600.0, bottom: 700.0)]])));
        self::assertSame(['Seite 1.', 'Seite 2.', 'note 2: Foto', 'Quelle'], self::describe(self::read($items, [1 => [self::word('Foto', top: 600.0, bottom: 700.0)]])));
    }

    public function testANoteAtTheFootOfAPageDoesNotTearAParagraphThatGoesOnOverThePageBreak(): void
    {
        $items = [self::line('Der Satz beginnt auf', 1000.0), self::line('Seite 1 und geht auf', 1019.0), self::line('Seite 2 weiter.', 200.0, page: 1)];

        $result = self::read($items, [[self::word('Foto', top: 1050.0, bottom: 1100.0)]]);

        self::assertSame(['note 1: Foto', 'Der Satz beginnt auf', 'Seite 1 und geht auf', 'Seite 2 weiter.'], self::describe($result));
    }

    public function testANoteOfAPageWithoutItemsStandsBeforeTheFirstItemOfALaterPage(): void
    {
        $items = [self::line('Seite 1.', 200.0), self::line('Seite 4.', 200.0, page: 3)];

        $result = self::read($items, [2 => [self::word('Foto 3')], 1 => [self::word('Foto 2', left: 710.0)]]);

        self::assertSame(['Seite 1.', 'note 2: Foto 2', 'note 3: Foto 3', 'Seite 4.'], self::describe($result));
    }

    public function testANoteOfAPageWithoutItemsInsideAParagraphStandsBeforeItOnThePageWhereItBegins(): void
    {
        $items = [self::line('Der Satz geht auf', 1000.0), self::line('Seite 3 weiter.', 200.0, page: 2)];

        self::assertSame(['note 1: Foto', 'Der Satz geht auf', 'Seite 3 weiter.'], self::describe(self::read($items, [1 => [self::word('Foto')]])));
    }

    public function testANoteAfterTheLastPageWithItemsStandsAtTheEndOfTheTextBeforeTheFootnotes(): void
    {
        $text = self::line('Seite 1.', 200.0);

        self::assertSame(['Seite 1.', 'note 3: Foto'], self::describe(self::read([$text], [2 => [self::word('Foto')]])));
        self::assertSame(['Seite 1.', 'note 3: Foto', 'Quelle'], self::describe(self::read([$text, self::block(TextBlock::footnote(1, '1', 'Quelle'))], [2 => [self::word('Foto')]])));
    }

    public function testANoteOfADraftWithoutItemsIsTheWholeText(): void
    {
        self::assertSame(['note 1: Foto'], self::describe(self::read([], [[self::word('Foto')]])));
    }

    public function testANoteKnowsThePrintedPageItStandsOn(): void
    {
        $scheme = new PageNumberingScheme([], [new PageNumbers([], [11], 0), new PageNumbers([], [12], 0)]);
        $line = FlowItem::ofLine(LayoutBuilder::line('Seite 1.', 200.0), 0, LayoutBuilder::PAGE_HEIGHT, 11);
        $draft = new StructureDraft([$line], [], pageNumberingScheme: $scheme, rotatedWords: [[self::word('Rand', top: 205.0)], [self::word('Foto')]]);

        $result = self::reader()->apply($draft);

        self::assertSame(['note 1: Rand', 'Seite 1.', 'note 2: Foto'], self::describe($result));
        self::assertSame([11, 11, 12], array_map(static fn(FlowItem $item): ?int => $item->printedPage, $result->items));
    }

    public function testListsALabelItLeavesOutOncePerLineAndNoneThatItReads(): void
    {
        $before = [new RemovedText(3, 'Randregister', RemovalReason::MarginFurniture), new RemovedText(1, '7', RemovalReason::PageNumber)];
        $draft = new StructureDraft(self::twoParagraphs(), [], removedTexts: $before, rotatedWords: [
            1 => [self::word('2026', 0)],
            0 => [
                self::word('Kosten', 0, left: 300.0, top: 240.0),
                self::word('pro', 0, left: 300.0, top: 200.0, bottom: 235.0),
                self::word('Einwohnerin', 1, left: 312.0),
                self::word('und Jahr', 2, left: 324.0),
                self::word('Überblick', 3, top: 600.0, bottom: 700.0),
            ],
        ]);

        $result = self::reader()->apply($draft);

        self::assertSame($before, array_slice($result->removedTexts, 0, 2), 'the entries of the draft stay the first ones');
        self::assertEquals([
            new RemovedText(1, 'Kosten pro', RemovalReason::Rotated),
            new RemovedText(1, 'Einwohnerin', RemovalReason::Rotated),
            new RemovedText(1, 'und Jahr', RemovalReason::Rotated),
            new RemovedText(2, '2026', RemovalReason::Rotated),
        ], array_slice($result->removedTexts, 2));
        self::assertSame('note 1: Überblick', self::describe($result)[6]);
        self::assertSame([], $result->rotatedWords);
    }

    public function testADraftWhoseLabelsAllStayOutKeepsItsItems(): void
    {
        $items = self::twoParagraphs();

        self::assertSame($items, self::read($items, [[self::word('2026')]])->items);
    }

    public function testADraftWithoutRotatedWordsStaysAsItIs(): void
    {
        $draft = new StructureDraft(self::twoParagraphs(), []);

        self::assertSame($draft, self::reader()->apply($draft));
    }

    public function testStandsAfterEveryTableStageAndTheQuotesAndBeforeListsAndParagraphsWhateverTheGivenOrder(): void
    {
        $stages = Profile::standard()->stages;
        $randomizer = new Randomizer(new Mt19937(20261218));

        for ($shuffle = 0; $shuffle < self::NUMBER_OF_SHUFFLES; ++$shuffle) {
            $sorted = Profile::fromUnorderedStages('test', '1', $randomizer->shuffleArray($stages))->stages;
            $positions = array_flip(array_map(static fn(StructureStage $stage): string => $stage::class, $sorted));

            foreach (self::STAGES_BEFORE as $stage) {
                self::assertLessThan($positions[RotatedLabelReader::class], $positions[$stage], sprintf('%s must run before the labels are read (shuffle %d)', $stage, $shuffle));
            }

            foreach ([ListDetector::class, ParagraphBuilder::class] as $stage) {
                self::assertGreaterThan($positions[RotatedLabelReader::class], $positions[$stage], sprintf('%s must run after the labels are read (shuffle %d)', $stage, $shuffle));
            }
        }
    }

    /**
     * @param list<FlowItem>                          $items
     * @param array<int, non-empty-list<RotatedWord>> $rotatedWords by page index
     */
    private static function read(array $items, array $rotatedWords): StructureDraft
    {
        return self::reader()->apply(new StructureDraft($items, [], rotatedWords: $rotatedWords));
    }

    private static function reader(): RotatedLabelReader
    {
        return new RotatedLabelReader(new LineJoiner());
    }

    /**
     * @return list<FlowItem> two paragraphs: lines at 200 and 219, a blank line, lines at 270, 289, 308 and 327
     */
    private static function twoParagraphs(): array
    {
        return [
            self::line('A1', 200.0),
            self::line('A2.', 219.0),
            self::line('B1', 270.0),
            self::line('B2', 289.0),
            self::line('B3', 308.0),
            self::line('B4.', 327.0),
        ];
    }

    private static function line(string $text, float $top, float $left = 94.0, float $right = 694.0, int $page = 0): FlowItem
    {
        return FlowItem::ofLine(LayoutBuilder::line($text, $top, left: $left, right: $right), $page, LayoutBuilder::PAGE_HEIGHT);
    }

    private static function block(TextBlock $block, ?FlowBounds $bounds = null): FlowItem
    {
        return FlowItem::ofBlock($block, 0, LayoutBuilder::PAGE_HEIGHT, $bounds);
    }

    /**
     * @return list<string> "note <page>: <text>" for each margin note, "table" for a table, the text of all other items
     */
    private static function describe(StructureDraft $draft): array
    {
        return array_map(static fn(FlowItem $item): string => match (true) {
            $item->block?->customKind === TextBlock::MARGIN_NOTE => sprintf('note %d: %s', $item->pageIndex + 1, $item->block->text),
            $item->block?->kind === BlockKind::Table => 'table',
            default => $item->line->text ?? $item->block->text ?? '',
        }, $draft->items);
    }

    private static function word(string $text, int $lineIndex = 0, float $left = 40.0, float $top = 250.0, float $bottom = 350.0, float $letterHeight = 10.0): RotatedWord
    {
        return new RotatedWord($text, $left, $top, $left + $letterHeight, $bottom, TextDirection::QuarterTurnLeft, $lineIndex, null);
    }
}
