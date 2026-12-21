<?php

declare(strict_types=1);

namespace PdfReader\Tests\Unit\Corpus;

use PdfReader\Completeness\DocumentWords;
use PdfReader\Completeness\RemovalReason;
use PdfReader\Completeness\RemovedText;
use PdfReader\Completeness\WordBag;
use PdfReader\Corpus\StateWords;
use PdfReader\Corpus\StepFold;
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
    public function testTheDocumentAndItsBlocksAreCountedByDocumentWords(): void
    {
        $document = new Document('Bericht', [
            TextBlock::paragraph('Laut Statistik ist', [new InlineSpan(14, 14, InlineSpanKind::Footnote, '20')])->onPage(2, '1'),
            TextBlock::footnote(20, '23', 'Siehe Bericht')->onPage(2, '1'),
            TextBlock::table([new TableRow([new TableCell('Budget'), new TableCell('2027')], true)]),
        ]);

        self::assertEquals(DocumentWords::ofDocument($document), StateWords::ofDocument($document));

        foreach ($document->blocks as $block) {
            self::assertSame(DocumentWords::textOfBlock($block), StateWords::textOfBlock($block));
            self::assertSame(DocumentWords::readableTextOfBlock($block), StateWords::readableTextOfBlock($block));
            self::assertSame(DocumentWords::kindOfBlock($block), StateWords::kindOfBlock($block));
            self::assertSame(DocumentWords::pageOfBlock($block), StateWords::pageOfBlock($block));
        }
    }

    public function testThePlainTextIsCountedByDocumentWords(): void
    {
        self::assertEquals(DocumentWords::ofPlainText("a b\fc\f"), StateWords::ofPlainText("a b\fc\f"));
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

    public function testABlockOfADraftOverTwoPageBreaksGivesTheWordsOfALongBlockAsADocumentDoes(): void
    {
        $draft = new StructureDraft([
            FlowItem::ofBlock(TextBlock::paragraph('Der Rat tagt heute'), 1, 800.0),
            FlowItem::ofLine($this->line('Fortsetzung'), 3, 800.0),
            FlowItem::ofBlock(TextBlock::footnote(1, '1', 'Notiz'), 5, 800.0),
        ], []);

        self::assertSame([2 => [4 => ['Der' => 1, 'Rat' => 1, 'tagt' => 1, 'heute' => 1]]], StateWords::ofDraft($draft)->wordsOfLongBlocks());
    }

    public function testALineOfADraftRunsOnToNoPageButEndsTheBlockBeforeIt(): void
    {
        $draft = new StructureDraft([
            FlowItem::ofBlock(TextBlock::paragraph('Der Rat'), 1, 800.0),
            FlowItem::ofLine($this->line('Zeile vor der Lücke'), 2, 800.0),
            FlowItem::ofBlock(TextBlock::paragraph('Nach den Bildern'), 7, 800.0),
        ], []);

        self::assertSame([], StateWords::ofDraft($draft)->wordsOfLongBlocks());
    }

    public function testAParagraphOfADraftOverTwoPageBreaksLosesNoWordAgainstItsLines(): void
    {
        $lines = new StructureDraft([
            FlowItem::ofLine($this->line('Der Rat'), 1, 800.0),
            FlowItem::ofLine($this->line('tagt'), 2, 800.0),
            FlowItem::ofLine($this->line('heute'), 3, 800.0),
            FlowItem::ofLine($this->line('Ende'), 4, 800.0),
        ], []);
        $paragraph = new StructureDraft([
            FlowItem::ofBlock(TextBlock::paragraph('Der Rat tagt heute'), 1, 800.0),
            FlowItem::ofLine($this->line('Ende'), 4, 800.0),
        ], []);
        $steps = new StepFold(StateWords::ofDraft($lines));

        $steps->add(['name' => 'ParagraphBuilder', 'words' => StateWords::ofDraft($paragraph)]);

        self::assertSame([['name' => 'ParagraphBuilder', 'lost' => 0, 'surplus' => 0]], $steps->rows());
    }

    public function testABlockOfADraftIsOnItsPdfPageWhenItHasOne(): void
    {
        $draft = new StructureDraft([FlowItem::ofBlock(TextBlock::figureHint(5, 1), 2), FlowItem::ofBlock(TextBlock::paragraph('Text')->onPage(4, null), 2)], []);

        self::assertSame([4 => 1], StateWords::ofDraft($draft)->pagesOf('Text'));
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
