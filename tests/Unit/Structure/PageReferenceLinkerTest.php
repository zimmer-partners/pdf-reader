<?php

declare(strict_types=1);

namespace PdfReader\Tests\Unit\Structure;

use PdfReader\Document\Document;
use PdfReader\Document\InlineSpan;
use PdfReader\Document\InlineSpanKind;
use PdfReader\Document\TableCell;
use PdfReader\Document\TableRow;
use PdfReader\Document\TextBlock;
use PdfReader\Structure\PageReferenceLinker;
use PHPUnit\Framework\TestCase;

final class PageReferenceLinkerTest extends TestCase
{
    public function testAReferenceToAPrintedPageOfTheDocumentBecomesAPageSpan(): void
    {
        $document = $this->document(TextBlock::paragraph('Siehe Seite 16 und S. 54 ff. sowie Seite 2.')->onPage(1, '1'));

        $spans = (new PageReferenceLinker())->document($document)->blocks[0]->spans;

        self::assertEquals([new InlineSpan(6, 14, InlineSpanKind::Page, '16'), new InlineSpan(35, 42, InlineSpanKind::Page, '2')], $spans);
    }

    public function testAFurtherFormOfTheReferenceIsCoveredByTheWholeMatch(): void
    {
        $document = $this->document(TextBlock::paragraph('Vgl. S. 16 ff. dazu')->onPage(1, '1'));

        $spans = (new PageReferenceLinker())->document($document)->blocks[0]->spans;

        self::assertEquals([new InlineSpan(5, 14, InlineSpanKind::Page, '16')], $spans);
    }

    public function testASpanThatIsThereAlreadyWinsAndAMarkerInsideLeavesTheMatchAlone(): void
    {
        $url = TextBlock::paragraph('www.x.ch/Seite 2 hier', [new InlineSpan(0, 16, InlineSpanKind::Url, 'https://www.x.ch/Seite 2')])->onPage(1, '1');
        $marker = TextBlock::paragraph('Seite 2', [new InlineSpan(5, 5, InlineSpanKind::Footnote, '1')])->onPage(1, '1');
        $result = (new PageReferenceLinker())->document($this->document($url, $marker));

        self::assertCount(1, $result->blocks[0]->spans);
        self::assertSame(InlineSpanKind::Url, $result->blocks[0]->spans[0]->kind);
        self::assertCount(1, $result->blocks[1]->spans);
        self::assertSame(InlineSpanKind::Footnote, $result->blocks[1]->spans[0]->kind);
    }

    public function testACellGetsTheSpanAndAHeadingStaysPlain(): void
    {
        $cell = new TableCell('Seite 2');
        $table = TextBlock::table([new TableRow([$cell], false)])->onPage(1, '1');
        $result = (new PageReferenceLinker())->document($this->document($table, TextBlock::heading('Seite 2', 1, null)->onPage(1, '2')));

        self::assertEquals([new InlineSpan(0, 7, InlineSpanKind::Page, '2')], $result->blocks[0]->rows[0]->cells[0]->spans);
        self::assertSame([], $result->blocks[1]->spans);
    }

    public function testADocumentWithoutPrintedPagesIsNotChanged(): void
    {
        $document = new Document(null, [TextBlock::paragraph('Siehe Seite 1.')]);

        self::assertSame($document, (new PageReferenceLinker())->document($document));
    }

    private function document(TextBlock ...$blocks): Document
    {
        // The pages the references name: 1, 2 and 16 are printed by the blocks that follow.
        $pages = [TextBlock::paragraph('x')->onPage(2, '2'), TextBlock::paragraph('y')->onPage(3, '16')];

        return new Document(null, [...$blocks, ...$pages]);
    }
}
