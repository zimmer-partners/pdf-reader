<?php

declare(strict_types=1);

namespace PdfReader\Tests\Unit\Structure;

use PdfReader\Completeness\RemovalReason;
use PdfReader\Completeness\RemovedText;
use PdfReader\Completeness\ScanPages;
use PdfReader\Document\Document;
use PdfReader\Document\InlineSpan;
use PdfReader\Document\InlineSpanKind;
use PdfReader\Document\TextBlock;
use PdfReader\Layout\LayoutLine;
use PdfReader\Layout\LayoutPage;
use PdfReader\Layout\PdfLayout;
use PdfReader\Structure\InlineSpanBuilder;
use PdfReader\Structure\ScanPageInsertion;
use PdfReader\Structure\TextReflower;
use PHPUnit\Framework\TestCase;

final class ScanPageInsertionTest extends TestCase
{
    private const PAGE_BREAK = "\f";

    private const LAYOUT_TEXT = 'Der Bericht steht auf dieser Seite und hat genug Zeichen.';

    public function testPutsTheBlocksOfARunBetweenThePagesAroundIt(): void
    {
        $document = new Document('Bericht', [self::paragraphOn(1), self::paragraphOn(5)]);
        $scanPages = self::scanPagesOf(5, [2 => 'Erster Satz der Abschrift auf Seite zwei, der hier endet.', 3 => 'Ein Satz der dritten Seite, der auch endet.']);

        $blocks = self::insertion()->insertInto($document, $scanPages)->document->blocks;

        self::assertSame([1, 2, 3, 5], self::pdfPagesOf($blocks));
        self::assertSame('Erster Satz der Abschrift auf Seite zwei, der hier endet.', $blocks[1]->text);
    }

    public function testKeepsTheTitleOfTheDocument(): void
    {
        $document = new Document('Bericht', [self::paragraphOn(1)]);

        self::assertSame('Bericht', self::insertion()->insertInto($document, self::scanPagesOf(2, [2 => 'Ein Satz der Abschrift, der hier endet.']))->document->title);
    }

    public function testPutsARunAfterTheLastPageBeforeTheFootnotes(): void
    {
        $document = new Document(null, [self::paragraphOn(1), TextBlock::footnote(1, '1', 'Eine Fussnote.')->onPage(1, null)]);

        $blocks = self::insertion()->insertInto($document, self::scanPagesOf(2, [2 => 'Ein Satz der Abschrift, der hier endet.']))->document->blocks;

        self::assertSame([1, 2, 1], self::pdfPagesOf($blocks));
        self::assertSame('Eine Fussnote.', $blocks[2]->text);
    }

    public function testPutsARunOnTheFirstPageFirst(): void
    {
        $document = new Document(null, [self::paragraphOn(2)]);

        $blocks = self::insertion()->insertInto($document, self::scanPagesOf(2, [1 => 'Ein Satz der Abschrift, der hier endet.']))->document->blocks;

        self::assertSame([1, 2], self::pdfPagesOf($blocks));
    }

    public function testPutsEveryRunAtItsPlace(): void
    {
        $document = new Document(null, [self::paragraphOn(1), self::paragraphOn(5), self::paragraphOn(9)]);
        $scanPages = self::scanPagesOf(9, [2 => 'Ein Satz der zweiten Seite, der hier endet.', 7 => 'Ein Satz der siebten Seite, der hier endet.']);

        self::assertSame([1, 2, 5, 7, 9], self::pdfPagesOf(self::insertion()->insertInto($document, $scanPages)->document->blocks));
    }

    public function testPassesOverBlocksWithoutPageInTheSearchForThePlace(): void
    {
        $document = new Document(null, [self::paragraphOn(1), TextBlock::paragraph('Ohne Seite.'), self::paragraphOn(5)]);

        $blocks = self::insertion()->insertInto($document, self::scanPagesOf(5, [2 => 'Ein Satz der Abschrift, der hier endet.']))->document->blocks;

        self::assertSame([1, null, 2, 5], self::pdfPagesOf($blocks));
    }

    public function testBuildsTheLinksOfTheScanTextAsOnThePlainPath(): void
    {
        $document = new Document(null, [self::paragraphOn(1)]);
        $scanPages = self::scanPagesOf(2, [2 => 'Der ganze Bericht steht unter https://www.example.ch/bericht zum Lesen.']);

        $blocks = self::insertion()->insertInto($document, $scanPages)->document->blocks;

        self::assertSame([InlineSpanKind::Url], array_map(static fn(InlineSpan $span): InlineSpanKind => $span->kind, $blocks[1]->spans));
    }

    public function testGivesTheSameDocumentWithoutScanPages(): void
    {
        $document = new Document(null, [self::paragraphOn(1)]);

        $result = self::insertion()->insertInto($document, ScanPages::none());

        self::assertSame($document, $result->document);
        self::assertSame([], $result->removedTexts);
    }

    public function testListsThePageNumbersRemovedFromTheScanText(): void
    {
        $document = new Document(null, [self::paragraphOn(1)]);
        $scanPages = self::scanPagesOf(2, [2 => "Ein Satz der Abschrift, der hier endet.\n3"]);

        self::assertEquals(
            [RemovedText::tryToList(2, '3', RemovalReason::PageNumber)],
            self::insertion()->insertInto($document, $scanPages)->removedTexts,
        );
    }

    private static function insertion(): ScanPageInsertion
    {
        return new ScanPageInsertion(new TextReflower(), new InlineSpanBuilder());
    }

    private static function paragraphOn(int $pdfPage): TextBlock
    {
        return TextBlock::paragraph(sprintf('Ein Absatz der Seite %d.', $pdfPage))->onPage($pdfPage, (string) $pdfPage);
    }

    /**
     * The scan pages of a layout of the given number of pages, whose scan pages have no lines and whose other pages
     * hold the same text as pdftotext.
     *
     * @param array<int, string> $scanTextsByPdfPage
     */
    private static function scanPagesOf(int $pageCount, array $scanTextsByPdfPage): ScanPages
    {
        $pages = [];
        $plainTexts = [];
        foreach (range(1, $pageCount) as $pdfPage) {
            $isScan = isset($scanTextsByPdfPage[$pdfPage]);
            $pages[] = new LayoutPage(842.0, $isScan ? [] : [new LayoutLine(self::LAYOUT_TEXT, 10.0, false, 100.0, 50.0, 500.0, 12.0)], 595.0);
            $plainTexts[] = $scanTextsByPdfPage[$pdfPage] ?? self::LAYOUT_TEXT;
        }

        $scanPages = ScanPages::find(new PdfLayout($pages), implode(self::PAGE_BREAK, $plainTexts));
        self::assertSame(array_keys($scanTextsByPdfPage), $scanPages->pdfPages());

        return $scanPages;
    }

    /**
     * @param list<TextBlock> $blocks
     *
     * @return list<?int>
     */
    private static function pdfPagesOf(array $blocks): array
    {
        return array_map(static fn(TextBlock $block): ?int => $block->pdfPage, $blocks);
    }
}
