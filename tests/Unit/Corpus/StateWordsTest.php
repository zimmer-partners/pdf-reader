<?php

declare(strict_types=1);

namespace PdfReader\Tests\Unit\Corpus;

use PdfReader\Completeness\RemovalReason;
use PdfReader\Completeness\RemovedText;
use PdfReader\Completeness\WordBag;
use PdfReader\Corpus\StateWords;
use PdfReader\Document\Document;
use PdfReader\Document\InlineSpan;
use PdfReader\Document\InlineSpanKind;
use PdfReader\Document\TableCell;
use PdfReader\Document\TableRow;
use PdfReader\Document\TextBlock;
use PdfReader\Document\TocEntry;
use PdfReader\Layout\LayoutLine;
use PdfReader\Layout\LayoutPage;
use PdfReader\Layout\PdfLayout;
use PdfReader\Structure\FlowItem;
use PdfReader\Structure\StructureDraft;
use PHPUnit\Framework\TestCase;

final class StateWordsTest extends TestCase
{
    public function testAFootnoteSpanIsWrittenAsItsNumberWithoutASpace(): void
    {
        $block = TextBlock::paragraph('Laut Statistik ist', [new InlineSpan(14, 14, InlineSpanKind::Footnote, '3')]);

        self::assertSame('Laut Statistik3 ist', StateWords::textOfBlock($block));
    }

    public function testAPlaceholderOfAnOlderStateIsWrittenAsItsNumber(): void
    {
        $block = TextBlock::paragraph("Laut Statistik\u{E000}3\u{E001} ist");

        self::assertSame('Laut Statistik3 ist', StateWords::textOfBlock($block));
    }

    public function testATextThatThePlaceholderPatternCannotReadIsAnErrorNotAnEmptyText(): void
    {
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('Malformed UTF-8');

        StateWords::textOfBlock((object) ['kind' => 'paragraph', 'text' => "Laut Statistik \xFF ist"]);
    }

    public function testATableGivesTheTextsOfItsCellsWithTheirMarkers(): void
    {
        $block = TextBlock::table([
            new TableRow([new TableCell('Budget'), new TableCell('2027')], true),
            new TableRow([new TableCell('Total', spans: [new InlineSpan(5, 5, InlineSpanKind::Footnote, '2')]), new TableCell('1 200')]),
        ]);

        self::assertSame('Budget 2027 Total2 1 200', StateWords::textOfBlock($block));
    }

    public function testAListItemCountsItsMarker(): void
    {
        $words = $this->wordsOfDocument([TextBlock::listItem('1.', 1, 'Erste Massnahme')]);

        self::assertSame(1, $words->countOf('1'));
        self::assertSame(3, $words->total());
    }

    public function testAFootnoteCountsItsPrintedNumber(): void
    {
        self::assertSame('4 Siehe Bericht', StateWords::textOfBlock(TextBlock::footnote(12, '4', 'Siehe Bericht')));
    }

    public function testAHintHasNoWords(): void
    {
        self::assertSame('', StateWords::textOfBlock(TextBlock::figureHint(3, 2)));
        self::assertSame('', StateWords::textOfBlock(TextBlock::graphicHint(3, 1)));
    }

    public function testATableOfContentsCountsItsTitleAndTheTitlesOfItsEntries(): void
    {
        $block = TextBlock::tableOfContents('Inhalt', [new TocEntry('Einleitung', 1, null), new TocEntry('Finanzen', 2, 'fin')]);

        self::assertSame('Inhalt Einleitung Finanzen', StateWords::textOfBlock($block));
    }

    /**
     * @return array<string, array{TextBlock}>
     */
    public static function provideBlocksOfEveryKind(): array
    {
        $table = TextBlock::table([new TableRow([new TableCell('Budget'), new TableCell('2027')], true), new TableRow([new TableCell('Total'), new TableCell('1 200')])]);

        return [
            'a paragraph with a footnote span' => [TextBlock::paragraph('Laut Statistik ist', [new InlineSpan(14, 14, InlineSpanKind::Footnote, '3')])],
            'a table' => [$table],
            'a table of contents' => [TextBlock::tableOfContents('Inhalt', [new TocEntry('Einleitung', 1, null)])],
            'a list item' => [TextBlock::listItem('1.', 1, 'Erste Massnahme')],
            'a footnote' => [TextBlock::footnote(12, '4', 'Siehe Bericht')],
            'a figure hint' => [TextBlock::figureHint(3, 2)],
        ];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('provideBlocksOfEveryKind')]
    public function testTheReadableTextOfABlockIsTheOneTheConverterCounts(TextBlock $block): void
    {
        self::assertSame($block->readableText(), StateWords::readableTextOfBlock($block));
    }

    public function testThePlainTextHasOnePagePerFormFeedAndNoEmptyLastPage(): void
    {
        $words = StateWords::ofPlainText("a b\fc\f");

        self::assertSame(3, $words->total());
        self::assertSame([1 => 1], $words->pagesOf('a'));
        self::assertSame([2 => 1], $words->pagesOf('c'));
    }

    public function testAnEmptyPageInTheMiddleKeepsTheNumbersOfThePagesAfterIt(): void
    {
        self::assertSame([3 => 1], StateWords::ofPlainText("a\f\fc\f")->pagesOf('c'));
    }

    public function testTheLinesOfALayoutAreOnTheirPages(): void
    {
        $layout = new PdfLayout([
            new LayoutPage(800.0, [$this->line('Erste Seite'), $this->line("Fussnote\u{E000}1\u{E001}")]),
            new LayoutPage(800.0, [$this->line('Zweite Seite')]),
        ]);

        $words = StateWords::ofLayout($layout);

        self::assertSame(5, $words->total());
        self::assertSame([1 => 1, 2 => 1], $words->pagesOf('Seite'));
        self::assertSame([1 => 1], $words->pagesOf('Fussnote1'));
    }

    public function testADraftCountsItsLinesItsBlocksAndItsTitle(): void
    {
        $block = TextBlock::paragraph('Absatz');
        $draft = new StructureDraft(
            [
                FlowItem::ofLine($this->line('Zeile eins'), 0, 800.0),
                FlowItem::ofBlock($block, 1, 800.0),
            ],
            [],
            'Titel',
        );

        $words = StateWords::ofDraft($draft);

        self::assertSame(4, $words->total());
        self::assertSame([1 => 1], $words->pagesOf('Zeile'));
        self::assertSame([2 => 1], $words->pagesOf('Absatz'));
        self::assertSame([1 => 1], $words->pagesOf('Titel'));
    }

    public function testABlockOfADraftIsOnItsPdfPageWhenItHasOne(): void
    {
        $draft = new StructureDraft([FlowItem::ofBlock(TextBlock::figureHint(5, 1), 2), FlowItem::ofBlock(TextBlock::paragraph('Text')->onPage(4, null), 2)], []);

        self::assertSame([4 => 1], StateWords::ofDraft($draft)->pagesOf('Text'));
    }

    public function testADocumentPutsItsBlocksOnTheirPdfPagesAndItsTitleOnPage1(): void
    {
        $document = new Document('Bericht', [
            TextBlock::paragraph('Anfang')->onPage(2, '1'),
            TextBlock::paragraph('Ohne Seite'),
        ]);

        $words = StateWords::ofDocument($document);

        self::assertSame([1 => 1], $words->pagesOf('Bericht'));
        self::assertSame([2 => 1], $words->pagesOf('Anfang'));
        self::assertSame([0 => 1], $words->pagesOf('Ohne'));
    }

    public function testAFootnoteSpanOfADocumentIsWrittenAsThePrintedMarkerOfItsNote(): void
    {
        $words = $this->wordsOfDocument([
            TextBlock::paragraph('Laut Statistik ist', [new InlineSpan(14, 14, InlineSpanKind::Footnote, '20')]),
            TextBlock::footnote(20, '23', 'Siehe Bericht'),
        ]);

        self::assertSame(1, $words->countOf('Statistik23'));
        self::assertSame(0, $words->countOf('Statistik20'));
    }

    public function testAPlaceholderOfADraftIsWrittenAsThePrintedMarkerOfItsNote(): void
    {
        $draft = new StructureDraft(
            [
                FlowItem::ofLine($this->line("Laut Statistik\u{E000}20\u{E001} ist"), 0, 800.0),
                FlowItem::ofBlock(TextBlock::paragraph("Total\u{E000}20\u{E001}"), 0, 800.0),
                FlowItem::ofBlock(TextBlock::footnote(20, '23', 'Siehe Bericht'), 0, 800.0),
            ],
            [],
        );

        $words = StateWords::ofDraft($draft);

        self::assertSame([1, 1], [$words->countOf('Statistik23'), $words->countOf('Total23')]);
    }

    public function testWithoutAFootnoteBlockAMarkerKeepsItsNumber(): void
    {
        $draft = new StructureDraft([FlowItem::ofLine($this->line("Laut Statistik\u{E000}20\u{E001} ist"), 0, 800.0)], []);

        self::assertSame(1, StateWords::ofDraft($draft)->countOf('Statistik20'));
    }

    public function testAMarkerOfANumberThatTwoNotesShareKeepsItsNumber(): void
    {
        $words = $this->wordsOfDocument([
            TextBlock::paragraph('Laut Statistik ist', [new InlineSpan(14, 14, InlineSpanKind::Footnote, '20')]),
            TextBlock::footnote(20, '23', 'Siehe Bericht'),
            TextBlock::footnote(20, '24', 'Siehe Anhang'),
        ]);

        self::assertSame(1, $words->countOf('Statistik20'));
    }

    public function testAnOldStateWithoutAListOfRemovedTextHasNone(): void
    {
        self::assertNull(StateWords::removedTextsOf(new \stdClass()));
    }

    public function testTheRemovedTextsAreReadFromTheirProperties(): void
    {
        $holder = (object) ['removedTexts' => [
            (object) ['pdfPage' => 3, 'text' => 'Seite 3', 'reason' => $this->reason('page-number', false)],
            (object) ['pdfPage' => 4, 'text' => 'Achse', 'reason' => $this->reason('text-of-a-graphic', true)],
        ]];

        self::assertSame([
            ['page' => 3, 'text' => 'Seite 3', 'reason' => 'page-number', 'isLoss' => false],
            ['page' => 4, 'text' => 'Achse', 'reason' => 'text-of-a-graphic', 'isLoss' => true],
        ], StateWords::removedTextsOf($holder));
    }

    public function testAnEntryWithFieldsOfOtherTypesIsSkipped(): void
    {
        $holder = (object) ['removedTexts' => [
            (object) ['pdfPage' => '3', 'text' => 'Seite 3', 'reason' => $this->reason('page-number', false)],
            (object) ['pdfPage' => 3, 'text' => null, 'reason' => $this->reason('page-number', false)],
            (object) ['pdfPage' => 3, 'text' => 'Seite 3', 'reason' => 'page-number'],
            (object) ['pdfPage' => 3, 'text' => 'Seite 3', 'reason' => (object) ['value' => 'page-number']],
            'not an object',
            (object) ['pdfPage' => 5, 'text' => 'Kopf', 'reason' => $this->reason('running-header-or-footer', false)],
        ]];

        self::assertSame(
            [['page' => 5, 'text' => 'Kopf', 'reason' => 'running-header-or-footer', 'isLoss' => false]],
            StateWords::removedTextsOf($holder),
        );
    }

    public function testTheRemovedTextsOfTheLibraryReadAsTheAnonymousOnes(): void
    {
        $holder = (object) ['removedTexts' => [
            new RemovedText(2, 'Achse', RemovalReason::TextOfAGraphic),
            new RemovedText(7, '7', RemovalReason::PageNumber),
        ]];

        self::assertSame([
            ['page' => 2, 'text' => 'Achse', 'reason' => 'text-of-a-graphic', 'isLoss' => true],
            ['page' => 7, 'text' => '7', 'reason' => 'page-number', 'isLoss' => false],
        ], StateWords::removedTextsOf($holder));
    }

    public function testTheWordsOfRemovedTextsAreOnTheirPagesWithMarkersAsNumbers(): void
    {
        $words = StateWords::ofRemovedTexts([
            ['page' => 2, 'text' => 'Seite 2', 'reason' => 'page-number', 'isLoss' => false],
            ['page' => 2, 'text' => "Kopf\u{E000}3\u{E001} Bericht", 'reason' => 'running-header-or-footer', 'isLoss' => false],
            ['page' => 5, 'text' => 'Seite 5', 'reason' => 'page-number', 'isLoss' => false],
        ]);

        self::assertSame(6, $words->total());
        self::assertSame([2 => 1, 5 => 1], $words->pagesOf('Seite'));
        self::assertSame([2 => 1], $words->pagesOf('Kopf3'));
        self::assertSame([2 => 1], $words->pagesOf('Bericht'));
    }

    /**
     * @param list<TextBlock> $blocks
     */
    private function wordsOfDocument(array $blocks): WordBag
    {
        return StateWords::ofDocument(new Document(null, $blocks));
    }

    private function line(string $text): LayoutLine
    {
        return new LayoutLine($text, 10.0, false, 100.0, 50.0, 400.0, 12.0);
    }

    /** A reason as the reader of a state would see it: a string value and isLoss(). */
    private function reason(string $value, bool $isLoss): object
    {
        return new readonly class ($value, $isLoss) {
            public function __construct(public string $value, private bool $loss) {}

            public function isLoss(): bool
            {
                return $this->loss;
            }
        };
    }
}
