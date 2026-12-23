<?php

declare(strict_types=1);

namespace PdfReader\Tests\Unit\Completeness;

use PdfReader\Completeness\DocumentWords;
use PdfReader\Completeness\WordBag;
use PdfReader\Document\Document;
use PdfReader\Document\InlineSpan;
use PdfReader\Document\InlineSpanKind;
use PdfReader\Document\TableCell;
use PdfReader\Document\TableRow;
use PdfReader\Document\TextBlock;
use PdfReader\Document\TocEntry;
use PHPUnit\Framework\TestCase;

final class DocumentWordsTest extends TestCase
{
    public function testCountingADocumentLeavesNoMemoryBehindOnItsBlocks(): void
    {
        $document = $this->documentOfManyBlocks();
        // The first count of a process also loads classes and can grow a table of PHP itself (1.3 MB); no block keeps that.
        DocumentWords::ofDocument($this->documentOfManyBlocks());
        $before = memory_get_usage();

        DocumentWords::ofDocument($document);

        // get_object_vars() leaves a table of properties on every object it reads, which costs a large document tens of
        // megabytes for as long as the document lives (bl-afp: 27 MB).
        self::assertLessThan(1024 * 1024, memory_get_usage() - $before, 'the blocks kept 19 MB with get_object_vars()');
    }

    public function testAFootnoteSpanIsWrittenAsItsNumberWithoutASpace(): void
    {
        $block = TextBlock::paragraph('Laut Statistik ist', [new InlineSpan(14, 14, InlineSpanKind::Footnote, '3')]);

        self::assertSame('Laut Statistik3 ist', DocumentWords::textOfBlock($block));
    }

    public function testAPlaceholderOfAnOlderStateIsWrittenAsItsNumber(): void
    {
        $block = TextBlock::paragraph("Laut Statistik\u{E000}3\u{E001} ist");

        self::assertSame('Laut Statistik3 ist', DocumentWords::textOfBlock($block));
    }

    public function testATextThatThePlaceholderPatternCannotReadIsAnErrorNotAnEmptyText(): void
    {
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('Malformed UTF-8');

        DocumentWords::textOfBlock((object) ['kind' => 'paragraph', 'text' => "Laut Statistik \xFF ist"]);
    }

    public function testATableGivesTheTextsOfItsCellsWithTheirMarkers(): void
    {
        $block = TextBlock::table([
            new TableRow([new TableCell('Budget'), new TableCell('2027')], true),
            new TableRow([new TableCell('Total', spans: [new InlineSpan(5, 5, InlineSpanKind::Footnote, '2')]), new TableCell('1 200')]),
        ]);

        self::assertSame('Budget 2027 Total2 1 200', DocumentWords::textOfBlock($block));
    }

    public function testAListItemCountsItsMarker(): void
    {
        $words = $this->wordsOfDocument([TextBlock::listItem('1.', 1, 'Erste Massnahme')]);

        self::assertSame(1, $words->countOf('1'));
        self::assertSame(3, $words->total());
    }

    public function testAFootnoteCountsItsPrintedNumber(): void
    {
        self::assertSame('4 Siehe Bericht', DocumentWords::textOfBlock(TextBlock::footnote(12, '4', 'Siehe Bericht')));
    }

    public function testAHintHasNoWords(): void
    {
        self::assertSame('', DocumentWords::textOfBlock(TextBlock::figureHint(3, 2)));
        self::assertSame('', DocumentWords::textOfBlock(TextBlock::graphicHint(3, 1)));
    }

    public function testATableOfContentsCountsItsTitleAndTheTitlesOfItsEntries(): void
    {
        $block = TextBlock::tableOfContents('Inhalt', [new TocEntry('Einleitung', 1, null), new TocEntry('Finanzen', 2, 'fin')]);

        self::assertSame('Inhalt Einleitung Finanzen', DocumentWords::textOfBlock($block));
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
        self::assertSame($block->readableText(), DocumentWords::readableTextOfBlock($block));
    }

    public function testThePlainTextHasOnePagePerFormFeedAndNoEmptyLastPage(): void
    {
        $words = DocumentWords::ofPlainText("a b\fc\f");

        self::assertSame(3, $words->total());
        self::assertSame([1 => 1], $words->pagesOf('a'));
        self::assertSame([2 => 1], $words->pagesOf('c'));
    }

    public function testAnEmptyPageInTheMiddleKeepsTheNumbersOfThePagesAfterIt(): void
    {
        self::assertSame([3 => 1], DocumentWords::ofPlainText("a\f\fc\f")->pagesOf('c'));
    }

    public function testADocumentPutsItsBlocksOnTheirPdfPagesAndItsTitleOnPage1(): void
    {
        $document = new Document('Bericht', [
            TextBlock::paragraph('Anfang')->onPage(2, '1'),
            TextBlock::paragraph('Ohne Seite'),
        ]);

        $words = DocumentWords::ofDocument($document);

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

    public function testAMarkerOfANumberThatTwoNotesShareKeepsItsNumber(): void
    {
        $words = $this->wordsOfDocument([
            TextBlock::paragraph('Laut Statistik ist', [new InlineSpan(14, 14, InlineSpanKind::Footnote, '20')]),
            TextBlock::footnote(20, '23', 'Siehe Bericht'),
            TextBlock::footnote(20, '24', 'Siehe Anhang'),
        ]);

        self::assertSame(1, $words->countOf('Statistik20'));
    }

    public function testABlockHoldsItsWordsUpToThePageOfTheNextBlockThatIsNoNoteAndNoHint(): void
    {
        $words = $this->wordsOfDocument([
            TextBlock::paragraph('Ein langer Absatz')->onPage(3, null),
            TextBlock::footnote(1, '1', 'Eine Note')->onPage(4, null),
            TextBlock::figureHint(2, 1),
            TextBlock::paragraph('Danach')->onPage(6, null),
        ]);

        self::assertSame([3 => [6 => ['Ein' => 1, 'langer' => 1, 'Absatz' => 1]]], $words->wordsOfLongBlocks());
    }

    public function testABlockFollowedOnItsOwnOrTheNextPageIsNoLongBlock(): void
    {
        $words = $this->wordsOfDocument([
            TextBlock::paragraph('Erster')->onPage(3, null),
            TextBlock::paragraph('Zweiter')->onPage(3, null),
            TextBlock::paragraph('Dritter')->onPage(4, null),
            TextBlock::paragraph('Ohne Seite'),
            TextBlock::paragraph('Vierter')->onPage(4, null),
        ]);

        self::assertSame([], $words->wordsOfLongBlocks());
    }

    public function testTheLastBlockAndABlockBeforeAnEarlierPageAreNoLongBlocks(): void
    {
        // The last block has no next block that says where it ends; a next block on an earlier page is out of order.
        $words = $this->wordsOfDocument([
            TextBlock::paragraph('Später')->onPage(5, null),
            TextBlock::paragraph('Früher')->onPage(2, null),
        ]);

        self::assertSame([], $words->wordsOfLongBlocks());
    }

    /**
     * @param list<TextBlock> $blocks
     */
    private function wordsOfDocument(array $blocks): WordBag
    {
        return DocumentWords::ofDocument(new Document(null, $blocks));
    }

    private function documentOfManyBlocks(): Document
    {
        $blocks = [];

        foreach (range(1, 5000) as $index) {
            $blocks[] = TextBlock::paragraph('Ein Absatz der Seite ' . $index . '.')->onPage($index, null);
            $blocks[] = TextBlock::table([new TableRow([new TableCell('Konto'), new TableCell((string) $index)])])->onPage($index, null);
        }

        return new Document('Bericht', $blocks);
    }
}
