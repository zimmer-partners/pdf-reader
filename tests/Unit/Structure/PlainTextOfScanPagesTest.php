<?php

declare(strict_types=1);

namespace PdfReader\Tests\Unit\Structure;

use PdfReader\Completeness\RemovalReason;
use PdfReader\Completeness\RemovedText;
use PdfReader\Document\Document;
use PdfReader\Document\TextBlock;
use PdfReader\Layout\LayoutLine;
use PdfReader\Layout\LayoutPage;
use PdfReader\Layout\PdfLayout;
use PdfReader\Profile\Conventions;
use PdfReader\Structure\DocumentWithRemovedTexts;
use PdfReader\Structure\PlainTextOfScanPages;
use PHPUnit\Framework\TestCase;

final class PlainTextOfScanPagesTest extends TestCase
{
    private const PAGE_BREAK = "\f";

    private const LAYOUT_TEXT = 'Der Bericht steht auf dieser Seite und hat genug Zeichen.';

    public function testPutsTheScanBlocksInAndAppendsTheEntriesOfTheirReflowToTheGivenOnes(): void
    {
        $reading = PlainTextOfScanPages::forConventions(new Conventions());
        $layout = new PdfLayout([
            new LayoutPage(842.0, [new LayoutLine(self::LAYOUT_TEXT, 10.0, false, 100.0, 50.0, 500.0, 12.0)], 595.0),
            new LayoutPage(842.0, [], 595.0),
        ]);
        [, $scanPages] = $reading->withoutTheScanPages($layout, self::LAYOUT_TEXT . self::PAGE_BREAK . "Ein Satz der Abschrift, der hier endet.\n3");
        $givenEntry = new RemovedText(1, 'Kopf', RemovalReason::RunningHeaderOrFooter);
        $document = new Document(null, [TextBlock::paragraph(self::LAYOUT_TEXT)->onPage(1, '1')]);

        $result = $reading->withTheScanPages(new DocumentWithRemovedTexts($document, [$givenEntry]), $scanPages);

        self::assertSame([1, 2], array_map(static fn(TextBlock $block): ?int => $block->pdfPage, $result->document->blocks));
        self::assertEquals([$givenEntry, new RemovedText(2, '3', RemovalReason::PageNumber)], $result->removedTexts);
    }
}
